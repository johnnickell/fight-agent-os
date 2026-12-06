<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Installation;

use App\Adapter\Installation\ApprovedRootAccess;
use App\Adapter\Installation\ApprovedRootCheckoutObserver;
use App\Adapter\Installation\ApprovedRootFilesystem;
use App\Adapter\Installation\CheckoutRoot;
use App\Adapter\Installation\ReadOnlyGitConfig;
use App\Domain\Workspace\Host\HostId;
use Fight\Common\Domain\Value\Identifier\Uuid;
use FilesystemIterator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use UnexpectedValueException;

/**
 * Exercises owned observation rules against synthetic metadata, not Git repositories
 */
final class ApprovedRootCheckoutObserverTest extends TestCase
{
    private const string HOST_ROOT = '/private/examples';
    private const string COMMON = 'original/.git';
    private const string LINK = self::COMMON.'/worktrees/linked';

    private string $scratch;
    private string $target;
    private ReadOnlyGitConfig $config;
    private string $activation;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        // The application container mounts /tmp noexec; the decoder fixture needs an executable filesystem.
        $this->scratch = dirname(__DIR__, 4).'/var/checkout-observer-'.bin2hex(random_bytes(12));
        $this->target = $this->scratch.'/sample-'.str_repeat('a', 64);
        self::assertTrue(mkdir($this->target, 0700, true));
        $this->config = new ReadOnlyGitConfig($this->scratch.'/decoder');
        $this->activation = Uuid::comb()->toString();
    }

    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->scratch, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($entries as $entry) {
            $path = $entry->getPathname();
            if ($entry->isDir() && !$entry->isLink()) {
                rmdir($path);
            } else {
                unlink($path);
            }
        }
        rmdir($this->scratch);
    }

    /**
     * Declines before observing a filesystem unless the decoder and exact root are available
     */
    public function testUnavailableCapabilities(): void
    {
        self::assertFalse($this->config->available());
        $observer = $this->observer('');
        self::assertNull($observer->observe(HostId::generate(), 'root:sample', 'original'));
        $this->decoder('exit 0');
        self::assertTrue($this->config->available());
        self::assertNull($observer->observe(HostId::generate(), 'root:sample', 'original'));
    }

    /**
     * Maps host pointers through the bind, counts unavailable trees and exposes only safe evidence
     */
    public function testObservesCommonAndLinkedMetadata(): void
    {
        $this->decoder(<<<'SH'
            [ "$PWD" = / ] || exit 1
            [ "$*" = '--git-dir=/dev/null --no-pager config --no-includes --file - --null --list' ] || exit 1
            IFS= read -r message || exit 2
            case "$message" in
                common) printf '%b' 'remote.origin.url\nhttps://github.com/example/sample.git\000' \
                    'extensions.worktreeconfig\ntrue\000fightagentos.checkoutlink\nprivate-value\000' ;;
                worktree) printf 'core.bare\nfalse\000' ;;
                *) exit 3 ;;
            esac
            SH);
        $this->ordinary();
        $this->linked();
        $this->registration('external', '/private/elsewhere');
        $this->registration('missing', self::HOST_ROOT.'/missing');
        $this->put(self::COMMON.'/config.worktree', "worktree\n");
        $this->put(self::LINK.'/config.worktree', "worktree\n");
        $observer = $this->observer();
        $host = HostId::generate();

        $original = $observer->observe($host, 'root:sample', 'original');
        $linked = $observer->observe($host, 'root:sample', 'linked');
        self::assertNotNull($original);
        self::assertNotNull($linked);
        self::assertSame('branch', $original->headKind);
        self::assertSame('detached', $linked->headKind);
        self::assertSame('linked', $linked->worktree);
        self::assertSame(self::COMMON, $linked->commonDirectory);
        self::assertSame($original->commonDirectory, $linked->commonDirectory);
        self::assertSame(1, $linked->availableLinkedWorktrees);
        self::assertSame(2, $linked->unavailableLinkedWorktrees);
        self::assertTrue($linked->hasMarker);
        self::assertCount(1, $linked->sources);
        self::assertStringNotContainsString('private-value', serialize($linked));
    }

    /**
     * Binds the exact common-config preimage without retaining config contents
     */
    public function testCommonConfigEditOnSameInodeInvalidatesEvidence(): void
    {
        $this->ordinary();
        $this->decoder('exit 0');
        $observer = $this->observer();
        $host = HostId::generate();
        $before = $observer->observe($host, 'root:sample', 'original');
        self::assertNotNull($before);
        self::assertSame($before->canonical(), $observer->observe($host, 'root:sample', 'original')?->canonical());

        // Neither version projects any Git identity fields.
        $config = $this->target.'/'.self::COMMON.'/config';
        $inode = fileinode($config);
        $size = filesize($config);
        $this->put(self::COMMON.'/config', "edited\n");
        clearstatcache(true, $config);
        self::assertSame($inode, fileinode($config));
        self::assertSame($size, filesize($config));
        $after = $this->observer()->observe($host, 'root:sample', 'original');
        self::assertNotNull($after);
        self::assertNotSame($before->canonical(), $after->canonical());
        self::assertStringNotContainsString('edited', $after->canonical());
    }

    /**
     * Distinguishes different branch names without putting them in safe evidence
     */
    public function testHeadChangeWithinTheSameKindInvalidatesEvidence(): void
    {
        $this->ordinary();
        $this->decoder('exit 0');
        $observer = $this->observer();
        $host = HostId::generate();
        $before = $observer->observe($host, 'root:sample', 'original');
        self::assertNotNull($before);

        $this->put(self::COMMON.'/HEAD', "ref: refs/heads/private-other\n");
        $after = $observer->observe($host, 'root:sample', 'original');
        self::assertNotNull($after);
        self::assertSame($before->headKind, $after->headKind);
        self::assertNotSame($before->canonical(), $after->canonical());
        self::assertStringNotContainsString('private-other', $after->canonical());
    }

    /**
     * Refuses malformed or conflicting evidence instead of guessing checkout identity
     *
     * @phpstan-param list<array{string, string}> $files
     */
    #[DataProvider('rejections')]
    public function testRejectsUnsafeEvidence(string $selected, array $files): void
    {
        $this->ordinary();
        $this->linked();
        $this->decoder('exit 0');
        foreach ($files as [$file, $bytes]) {
            $this->put($file, $bytes);
        }
        self::assertNull($this->observer()->observe(HostId::generate(), 'root:sample', $selected));
    }

    /**
     * Supplies unsafe Git metadata directly, without running Git
     *
     * @return iterable<string, array{string, list<array{string, string}>}>
     */
    public static function rejections(): iterable
    {
        yield 'not a Git pointer' => ['linked', [['linked/.git', "invalid\n"]]];
        yield 'truncated worktree pointer' => ['linked', [['linked/.git', 'gitdir: /private/examples/a']]];
        yield 'external admin' => ['linked', [['linked/.git', "gitdir: /private/elsewhere\n"]]];
        yield 'not an admin under worktrees' => [
            'linked', [['linked/.git', 'gitdir: '.self::HOST_ROOT.'/'.self::COMMON."\n"]]
        ];
        yield 'unsupported main layout' => ['original', [[self::COMMON.'/commondir', "../other\n"]]];
        yield 'inconsistent selected common pointer' => ['linked', [[self::LINK.'/commondir', "../other\n"]]];
        yield 'inconsistent linked common pointer' => ['original', [[self::LINK.'/commondir', "../other\n"]]];
        yield 'unqualified admin name' => ['original', [[self::COMMON.'/worktrees/bad name/gitdir', 'unused']]];
        yield 'not a registered worktree pathname' => ['linked', [[self::LINK.'/gitdir', "/private/example\n"]]];
        yield 'wrong selected backlink' => ['linked', [[self::LINK.'/gitdir', "/private/examples/other/.git\n"]]];
        yield 'wrong other backlink' => ['original', [[self::LINK.'/gitdir', "/private/examples/original/.git\n"]]];
        yield 'unexpected worktree config' => ['original', [[self::COMMON.'/config.worktree', "worktree\n"]]];
        yield 'configuration change in progress' => ['original', [[self::COMMON.'/config.lock', '']]];
        yield 'alternates' => ['original', [[self::COMMON.'/objects/info/alternates', 'never-read']]];
        yield 'non-worktree HEAD' => ['original', [[self::COMMON.'/HEAD', "ref: refs/tags/private\n"]]];
    }

    /**
     * Rechecks the approved root immediately before returning evidence
     */
    public function testRejectsChangedRoot(): void
    {
        $this->ordinary();
        $this->decoder('exit 0');
        $line = $this->mount();
        self::assertNull($this->observer($line, '9'.substr($line, 1))->observe(
            HostId::generate(),
            'root:sample',
            'original'
        ));
    }

    /**
     * Refuses a selected linked tree that disappears from the later registration scan
     */
    public function testRejectsSelectedWorktreeThatDisappearsFromScan(): void
    {
        $this->ordinary();
        $this->linked();
        $directory = $this->target.'/'.self::COMMON.'/worktrees';
        $this->decoder('/bin/mv '.escapeshellarg($directory).' '.escapeshellarg($this->scratch.'/moved'));
        self::assertNull($this->observer()->observe(HostId::generate(), 'root:sample', 'linked'));
        self::assertDirectoryExists($this->scratch.'/moved/linked');
    }

    /**
     * Rejects unsafe objects while mapping only exact host path components
     */
    public function testMapsAndReadsOnlyQualifiedObjects(): void
    {
        $root = new CheckoutRoot($this->target, self::HOST_ROOT);
        self::assertSame($this->target, $root->map(self::HOST_ROOT));
        self::assertNull($root->map(self::HOST_ROOT.'-similar'));
        self::assertNull($root->kind($this->target.'/missing'));
        $this->put('contents', 'abc');
        self::assertSame('abc', $root->file($this->target.'/contents', 3)[0]);
        self::assertTrue(link($this->target.'/contents', $this->target.'/hardlink'));
        self::assertTrue(symlink($this->target, $this->target.'/escape'));
        $this->put('unowned-mode', 'bytes');
        self::assertTrue(chmod($this->target.'/unowned-mode', 0666));

        $this->refuses(static fn () => $root->directory($root->target.'/escape'));
        $this->refuses(static fn () => $root->directory($root->target.'/../'));
        $this->refuses(static fn () => $root->file($root->target.'/hardlink'));
        $this->refuses(static fn () => $root->file($root->target.'/unowned-mode'));
        $this->refuses(static fn () => $root->file($root->target.'/bad\\name'));
        $this->refuses(static fn () => $root->kind($root->target.'/bad\\name'));
        $this->refuses(static fn () => $root->map(self::HOST_ROOT.'/../escape'));
        $this->refuses(fn () => new CheckoutRoot('relative', self::HOST_ROOT));
        $this->refuses(fn () => new CheckoutRoot($this->target.'/missing', self::HOST_ROOT));
        self::assertTrue(symlink($this->scratch, $this->scratch.'/alias'));
        $aliasedTarget = $this->scratch.'/alias/'.basename($this->target);
        $this->refuses(static fn () => new CheckoutRoot($aliasedTarget, self::HOST_ROOT));
    }

    /**
     * Refuses a failed open, a different object and a read shorter than the observed size
     */
    public function testMetadataReadMustMatchTheInspectedFile(): void
    {
        $this->put('contents', 'abc');
        $this->put('replacement', 'xyz');
        $path = $this->target.'/contents';
        $missing = new CheckoutRoot($this->target, self::HOST_ROOT, static fn () => false);
        $other = new CheckoutRoot($this->target, self::HOST_ROOT, fn () => fopen($this->target.'/replacement', 'rb'));
        $short = new CheckoutRoot($this->target, self::HOST_ROOT, static function (string $file) {
            $handle = fopen($file, 'rb');
            self::assertIsResource($handle);
            self::assertSame(0, fseek($handle, 1));

            return $handle;
        });
        $this->refuses(static fn () => $missing->file($path));
        $this->refuses(static fn () => $other->file($path));
        $this->refuses(static fn () => $short->file($path));
    }

    /**
     * Retains cardinality and projects only supported local observations
     */
    public function testProjectsSupportedConfigFields(): void
    {
        $this->decoder(<<<'SH'
            printf '%b' 'core.repositoryformatversion\n0\000core.bare\nfalse\000core.hookspath\nprivate-hook\000' \
                'extensions.worktreeconfig\ntrue\000fightagentos.checkoutlink\000' \
                'fightagentos.checkoutlink\nprivate-marker\000remote.Origin.url\nhttps://example.invalid/repo\000' \
                'remote.Origin.pushurl\ngit@example.invalid:repo\000'
            SH);
        self::assertSame([
            'markers'        => 2,
            'worktreeConfig' => true,
            'remotes'        => [
                ['name' => 'Origin', 'kind' => 'url', 'locator' => 'https://example.invalid/repo'],
                ['name' => 'Origin', 'kind' => 'pushurl', 'locator' => 'git@example.invalid:repo']
            ]
        ], $this->config->inspect('synthetic'));
    }

    /**
     * Starts the fixed decoder without inherited Git settings
     */
    public function testDecoderDoesNotInheritGitConfiguration(): void
    {
        $this->decoder('[ "${GIT_CONFIG_GLOBAL+x}" != x ]');
        $previous = getenv('GIT_CONFIG_GLOBAL');
        putenv('GIT_CONFIG_GLOBAL=/unused/ambient-configuration');
        try {
            self::assertSame(['markers' => 0, 'worktreeConfig' => false, 'remotes' => []], $this->config->inspect(''));
        } finally {
            putenv($previous === false ? 'GIT_CONFIG_GLOBAL' : 'GIT_CONFIG_GLOBAL='.$previous);
        }
    }

    /**
     * Refuses malformed, unsupported or excessive output at the decoder boundary
     */
    public function testRefusesUnsafeDecoderOutput(): void
    {
        $this->refuses(fn () => $this->config->inspect(str_repeat('x', 16385)));
        $this->refuses(fn () => $this->config->inspect("bad\0input"));
        $failures = [
            'exit 3',
            'kill -TERM $$',
            'printf "synthetic diagnostic" >&2',
            'printf "%65537s" ""',
            'printf "truncated"',
            'printf "include.path\\000"',
            'printf "includeif.gitdir:/root.path\\000"',
            'printf "url.something.insteadof\\000"',
            'printf "extensions.objectformat\\nsha256\\000"',
            'printf "core.worktree\\000"',
            'printf "core.bare\\ntrue\\000"',
            'printf "core.repositoryformatversion\\n2\\000"',
            'printf "remote.origin.url\\000"',
            'printf "remote.origin.promisor\\000"'
        ];
        foreach ($failures as $output) {
            $this->decoder($output);
            $this->refuses(fn () => $this->config->inspect('synthetic'), $output);
        }
        $this->decoder('printf "remote.origin.url\\nfixture\\000"');
        $this->refuses(fn () => $this->config->inspect('synthetic', true));
    }

    /**
     * Expects an observation refusal without consuming unrelated failures
     */
    private function refuses(callable $observe, string $message = ''): void
    {
        try {
            $observe();
        } catch (UnexpectedValueException) {
            $this->addToAssertionCount(1);

            return;
        }
        self::fail('Expected observation refusal. '.$message);
    }

    /**
     * Supplies a deterministic fake decoder rather than reproducing Git config parsing
     */
    private function decoder(string $body): void
    {
        $path = $this->scratch.'/decoder';
        file_put_contents($path, "#!/bin/sh\n".$body."\n");
        chmod($path, 0700);
    }

    /**
     * Writes only synthetic metadata under the private test directory
     */
    private function put(string $file, string $bytes): void
    {
        $path = $this->target.'/'.$file;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0700, true);
        }
        file_put_contents($path, $bytes);
        chmod($path, 0600);
    }

    /**
     * Supplies the minimal ordinary layout needed for observation
     */
    private function ordinary(): void
    {
        mkdir($this->target.'/'.self::COMMON.'/objects/pack', 0700, true);
        mkdir($this->target.'/'.self::COMMON.'/objects/info', 0700);
        $this->put(self::COMMON.'/config', "common\n");
        $this->put(self::COMMON.'/HEAD', "ref: refs/heads/fixture\n");
    }

    /**
     * Supplies a selected linked worktree with reciprocal host paths
     */
    private function linked(): void
    {
        $this->registration('linked', self::HOST_ROOT.'/linked');
        $this->put(self::LINK.'/HEAD', str_repeat('a', 40)."\n");
        $this->put('linked/.git', 'gitdir: '.self::HOST_ROOT.'/'.self::LINK."\n");
    }

    /**
     * Records a linked worktree without creating the selected working directory
     */
    private function registration(string $name, string $path): void
    {
        $admin = self::COMMON.'/worktrees/'.$name;
        $this->put($admin.'/gitdir', $path."/.git\n");
        $this->put($admin.'/commondir', "../..\n");
    }

    /**
     * Models either a stable bind or a changed second mount observation
     */
    private function observer(?string $mount = null, ?string $laterMount = null): ApprovedRootCheckoutObserver
    {
        $filesystem = $this->createStub(ApprovedRootFilesystem::class);
        $filesystem->method('hasConfigurationDirectory')->willReturn(true);
        $filesystem->method('permissions')->willReturn(['readable' => true, 'writable' => false]);
        $mount ??= $this->mount();
        $boot = "fixture-boot\n";
        $snapshot = json_encode(['x-fight-approved-roots' => [
            'version' => 1, 'roots' => [
                'sample' => [
                    'access'     => 'ro',
                    'path'       => self::HOST_ROOT,
                    'target'     => $this->target,
                    'activation' => $this->activation,
                    'mount'      => hash('sha256', serialize([$boot, '100', rtrim($mount, "\n")]))
                ]
            ]
        ]], JSON_THROW_ON_ERROR);
        $filesystem->method('read')->willReturnCallback(
            static function (string $path) use ($snapshot, $mount, $laterMount, $boot): string {
                static $seenMount = false;
                if ($path !== '/kernel/mountinfo') {
                    return match ($path) {
                        '/settings/roots.json' => $snapshot,
                        '/proc/1/stat' => '1 (php-fpm) S '.str_repeat('0 ', 18)."100 0\n",
                        default => $boot
                    };
                }
                $table = $seenMount ? $laterMount ?? $mount : $mount;
                $seenMount = true;

                return $table;
            }
        );

        return new ApprovedRootCheckoutObserver(
            new ApprovedRootAccess($filesystem, '/settings/roots.json', $this->scratch, '/kernel/mountinfo'),
            $this->config
        );
    }

    /**
     * Supplies the exact mount observation expected by the approval adapter
     */
    private function mount(): string
    {
        return "2 1 0:1 / {$this->target} ro - tmpfs tmpfs rw\n";
    }
}
