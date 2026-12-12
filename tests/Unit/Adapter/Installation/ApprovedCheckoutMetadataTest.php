<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Installation;

use App\Adapter\Installation\ApprovedRootAccess;
use App\Adapter\Installation\ApprovedRootCheckoutObserver;
use App\Adapter\Installation\ApprovedRootFilesystem;
use App\Adapter\Installation\CheckoutMetadata;
use App\Adapter\Installation\CheckoutRoot;
use App\Adapter\Installation\ReadOnlyGitConfig;
use App\Domain\Workspace\Host\HostId;
use Fight\Common\Domain\Value\Identifier\Uuid;
use PHPUnit\Framework\TestCase;
use SplFileInfo;
use Symfony\Component\Process\Exception\RuntimeException;
use Symfony\Component\Process\Process;
use UnexpectedValueException;

/**
 * Checks the read-only observation policy without a real filesystem or decoder process
 */
final class ApprovedCheckoutMetadataTest extends TestCase
{
    private const string HOST = '/private/examples';
    private const string COMMON = '/original/.git';
    private const string LINK = self::COMMON.'/worktrees/linked';
    private const string TARGET = '/bind/sample-'.'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    /** @var array<string, string|null> */
    private array $entries = ['' => null];
    /** @var array<string, int> */
    private array $modes = [];
    /** @var array<string, int> */
    private array $links = [];
    private ?string $opened = null;
    private bool $refuseScan = false;
    private bool $omitLinkedRegistration = false;
    private ?string $differentFile = null;
    private ?string $missingFile = null;
    private ?string $noncanonical = null;
    private bool $shortRead = false;

    /**
     * Projects shared Host locations and bounded HEAD observations
     */
    public function testProjectsCanonicalHostLocationsAndBranches(): void
    {
        $this->ordinary();
        $this->linked();
        $this->registration('outside', '/private/outside');
        $this->registration('missing', self::HOST.'/missing');
        $this->put(self::COMMON.'/config.worktree', 'secondary config');
        $this->put(self::LINK.'/config.worktree', 'secondary config');
        $observer = $this->observer(
            output: "extensions.worktreeconfig\ntrue\0remote.origin.url\nhttps://example.test/repo\0"
        );
        $host = HostId::generate();
        $original = $observer->observe($host, 'root:sample', 'original');
        $linked = $observer->observe($host, 'root:sample', 'linked');
        self::assertNotNull($original?->getContinuity());
        self::assertNotNull($linked?->getContinuity());
        self::assertSame(self::HOST.self::COMMON, $original->getContinuity()->getCommonPath());
        self::assertSame($original->getContinuity()->getCommonPath(), $linked->getContinuity()->getCommonPath());
        self::assertNotNull($original->getContinuity()->getCommonDirectoryIdentity());
        self::assertSame(
            $original->getContinuity()->getCommonDirectoryIdentity(),
            $linked->getContinuity()->getCommonDirectoryIdentity()
        );
        self::assertNotSame(
            $original->getContinuity()->getCommonDirectoryIdentity(),
            $linked->getContinuity()->getDirectoryIdentity()
        );
        self::assertSame(self::HOST.'/original', $original->getContinuity()->getWorktreePath());
        self::assertSame(self::HOST.'/linked', $linked->getContinuity()->getWorktreePath());
        self::assertSame('feature/main', $original->getBranch());
        self::assertSame('detached', $linked->getHeadKind());
        self::assertNull($linked->getBranch());
        self::assertSame(1, $linked->getAvailableLinkedWorktrees());
        self::assertSame(2, $linked->getUnavailableLinkedWorktrees());
        self::assertStringNotContainsString('feature/main', $original->canonical());
    }

    /**
     * Keeps independent directory evidence stable across a change of locator
     */
    public function testDirectoryObservationDoesNotDependOnLocator(): void
    {
        $this->ordinary();
        $observer = $this->observer();
        $host = HostId::generate();
        $before = $observer->observe($host, 'root:sample', 'original')?->getContinuity();
        self::assertNotNull($before);
        self::assertNotNull($before->getDirectoryIdentity());

        $renamed = [];
        foreach ($this->entries as $path => $contents) {
            $renamed[$path === '' ? '' : '/moved'.substr($path, strlen('/original'))] = $contents;
        }
        $this->entries = $renamed;
        $after = $observer->observe($host, 'root:sample', 'moved')?->getContinuity();
        self::assertNotNull($after);
        self::assertSame($before->getCommonIdentity(), $after->getCommonIdentity());
        self::assertSame($before->getDirectoryIdentity(), $after->getDirectoryIdentity());
        self::assertNotSame($before->getWorktreeIdentity(), $after->getWorktreeIdentity());
    }

    /**
     * Declines unavailable or changed observations
     */
    public function testDeclinesUnavailableOrChangedObservation(): void
    {
        $this->ordinary();
        $host = HostId::generate();
        self::assertNull($this->observer(available: false)->observe($host, 'root:sample', 'original'));
        self::assertNull($this->observer()->observe($host, 'root:absent', 'original'));
        self::assertNull($this->observer(changeMount: true)->observe($host, 'root:sample', 'original'));
        $this->linked();
        $this->refuseScan = true;
        self::assertNull($this->observer()->observe($host, 'root:sample', 'original'));
        $this->refuseScan = false;
        $this->omitLinkedRegistration = true;
        self::assertNull($this->observer()->observe($host, 'root:sample', 'linked'));
    }

    /**
     * Refuses unsupported metadata without guessing identity
     */
    public function testRefusesUnsupportedMetadataInsteadOfGuessing(): void
    {
        $this->ordinary();
        $this->linked();
        $initial = $this->entries;
        $invalid = [
            ['linked', '/linked/.git', 'not a pointer'],
            ['linked', '/linked/.git', 'gitdir: /private/examples/a'],
            ['linked', '/linked/.git', "gitdir: /private/outside\n"],
            ['linked', '/linked/.git', 'gitdir: '.self::HOST.self::COMMON."\n"],
            ['original', self::COMMON.'/commondir', "../other\n"],
            ['linked', self::LINK.'/commondir', "../other\n"],
            ['original', self::LINK.'/commondir', "../other\n"],
            ['original', self::COMMON.'/worktrees/bad name/gitdir', 'unused'],
            ['linked', self::LINK.'/gitdir', "/private/examples/nogit\n"],
            ['linked', self::LINK.'/gitdir', "/private/examples/wrong/.git\n"],
            ['original', self::LINK.'/gitdir', "/private/examples/original/.git\n"],
            ['original', self::COMMON.'/config.worktree', 'unexpected'],
            ['original', self::COMMON.'/config.lock', ''],
            ['original', self::COMMON.'/HEAD', "ref: refs/tags/private\n"]
        ];
        foreach ($invalid as [$selected, $path, $contents]) {
            $this->entries = $initial;
            $this->put($path, $contents);
            self::assertNull($this->observer()->observe(HostId::generate(), 'root:sample', $selected), $path);
        }
    }

    /**
     * Refuses unsafe paths or changed metadata reads
     */
    public function testVerifiesFilesAndContainment(): void
    {
        $this->put('/file', 'abc');
        $this->put('/other', 'xyz');
        $this->put('/hardlink', 'abc');
        $this->put('/public', 'abc');
        $this->put('/symlink', null);
        $this->modes = ['/public' => 0100666, '/symlink' => 0120777];
        $this->links['/hardlink'] = 2;
        $root = new CheckoutRoot(self::TARGET, self::HOST, $this->metadata());
        self::assertSame(self::TARGET, $root->map(self::HOST));
        self::assertNull($root->map(self::HOST.'-other'));
        self::assertSame(self::HOST, $root->hostLocator(self::TARGET));
        self::assertNull($root->kind(self::TARGET.'/missing'));
        self::assertSame('abc', $root->file(self::TARGET.'/file', 3)[0]);
        $this->refuses(fn () => $root->hostLocator('/outside'));
        $this->refuses(fn () => $root->directory(self::TARGET.'/symlink'));
        $this->refuses(fn () => $root->directory(self::TARGET.'/../'));
        $this->refuses(fn () => $root->file(self::TARGET.'/hardlink'));
        $this->refuses(fn () => $root->file(self::TARGET.'/public'));
        $this->refuses(fn () => $root->file(self::TARGET.'/bad\\name'));
        $this->refuses(fn () => $root->kind(self::TARGET.'/bad\\name'));
        $this->refuses(fn () => $root->map(self::HOST.'/../outside'));
        $this->refuses(fn () => new CheckoutRoot('relative', self::HOST, $this->metadata()));
        $this->refuses(fn () => new CheckoutRoot(self::TARGET.'/missing', self::HOST, $this->metadata()));
        $this->noncanonical = self::TARGET;
        $this->refuses(fn () => $root->directory(self::TARGET));
        $this->noncanonical = null;
        $this->differentFile = '/other';
        $this->refuses(fn () => $root->file(self::TARGET.'/file'));
        $this->differentFile = null;
        $this->missingFile = '/file';
        $this->refuses(fn () => $root->file(self::TARGET.'/file'));
        $this->missingFile = null;
        $this->shortRead = true;
        $this->refuses(fn () => $root->file(self::TARGET.'/file'));
    }

    /**
     * Projects supported fields and refuses malformed decoder replies
     */
    public function testDecoderProjectsOnlySupportedFieldsAndBounds(): void
    {
        $output = implode('', [
            "core.repositoryformatversion\n0\0core.bare\nfalse\0core.hookspath\nprivate\0",
            "extensions.worktreeconfig\ntrue\0fightagentos.checkoutlink\0fightagentos.checkoutlink\nsecret\0",
            "remote.Origin.url\nhttps://example.invalid/repo\0remote.Origin.pushurl\ngit@example.invalid:repo\0"
        ]);
        self::assertSame([
            'markers'        => 2,
            'worktreeConfig' => true,
            'remotes'        => [
                ['name' => 'Origin', 'kind' => 'url', 'locator' => 'https://example.invalid/repo'],
                ['name' => 'Origin', 'kind' => 'pushurl', 'locator' => 'git@example.invalid:repo']
            ]
        ], $this->config($output)->inspect('raw'));
        $this->refuses(fn () => (new ReadOnlyGitConfig())->inspect(str_repeat('x', 16385)));
        $this->refuses(fn () => $this->config('')->inspect("bad\0input"));
        $unsupported = [
            'truncated', "include.path\0", "includeif.gitdir:/root.path\0", "url.something.insteadof\0",
            "extensions.objectformat\nsha256\0", "core.worktree\0", "core.bare\ntrue\0",
            "core.repositoryformatversion\n2\0", "remote.origin.url\0", "remote.origin.promisor\0"
        ];
        foreach ($unsupported as $bytes) {
            $this->refuses(fn () => $this->config($bytes)->inspect('raw'));
        }
        $this->refuses(fn () => $this->config("remote.origin.url\nfixture\0")->inspect('raw', true));
        $this->refuses(fn () => $this->config('', exit: 1)->inspect('raw'));
        $this->refuses(fn () => $this->config('diagnostic', stream: Process::ERR)->inspect('raw'));
        $this->refuses(fn () => $this->config(str_repeat('x', 65537))->inspect('raw'));
        $this->refuses(fn () => $this->config('', processFails: true)->inspect('raw'));
    }

    /**
     * Models an ordinary checkout with bounded metadata
     */
    private function ordinary(): void
    {
        $this->put(self::COMMON.'/objects/pack', null);
        $this->put(self::COMMON.'/objects/info', null);
        $this->put(self::COMMON.'/config', 'raw common config');
        $this->put(self::COMMON.'/HEAD', "ref: refs/heads/feature/main\n");
    }

    /**
     * Models one linked Worktree with reciprocal registration pointers
     */
    private function linked(): void
    {
        $this->registration('linked', self::HOST.'/linked');
        $this->put(self::LINK.'/HEAD', str_repeat('a', 40)."\n");
        $this->put('/linked/.git', 'gitdir: '.self::HOST.self::LINK."\n");
    }

    /**
     * Models a registration without requiring the target to be present
     */
    private function registration(string $name, string $path): void
    {
        $base = self::COMMON.'/worktrees/'.$name;
        $this->put($base.'/gitdir', $path."/.git\n");
        $this->put($base.'/commondir', "../..\n");
    }

    /**
     * Adds a synthetic file or directory and its parents
     */
    private function put(string $path, ?string $contents): void
    {
        $this->entries[$path] = $contents;
        while (dirname($path) !== '/') {
            $path = dirname($path);
            $this->entries[$path] ??= null;
        }
    }

    /**
     * Supplies metadata for a synthetic directory entry
     *
     * @return array{dev: int, ino: int, uid: int, gid: int, mode: int, nlink: int, size: int}|false
     */
    private function stat(string $path): array|false
    {
        $contents = $this->entries[$path] ?? null;
        $index = array_search($path, array_keys($this->entries), true);
        if ($index === false) {
            return false;
        }

        return [
            'dev'   => 1,
            'ino'   => $index + 1,
            'uid'   => posix_geteuid(),
            'gid'   => 1,
            'mode'  => $this->modes[$path] ?? ($contents === null ? 0040700 : 0100600),
            'nlink' => $this->links[$path] ?? 1,
            'size'  => strlen($contents ?? '')
        ];
    }

    /**
     * Replaces filesystem access with metadata and in-memory file contents
     */
    private function metadata(): CheckoutMetadata
    {
        /** @var list<string> $children */
        $children = [];

        return new CheckoutMetadata(
            status: fn (string $path) => $this->stat(substr($path, strlen(self::TARGET))),
            openStatus: fn () => $this->stat($this->opened ?? ''),
            canonicalPath: fn (string $path) => $path === $this->noncanonical ? false : $path,
            readable: static fn () => true,
            searchable: static fn () => true,
            open: function (string $path) {
                $entry = substr($path, strlen(self::TARGET));
                if ($this->missingFile === $entry) {
                    return false;
                }
                $this->opened = $this->differentFile ?? $entry;
                $contents = $this->entries[$this->opened] ?? '';
                $handle = fopen('php://memory', 'w+b');
                self::assertIsResource($handle);
                fwrite($handle, $contents);
                fseek($handle, $this->shortRead ? 1 : 0);

                return $handle;
            },
            openDirectory: function (string $path) use (&$children) {
                if ($this->refuseScan) {
                    return false;
                }
                $relative = substr($path, strlen(self::TARGET));
                $children = ['.', '..'];
                foreach (array_keys($this->entries) as $entry) {
                    if (dirname($entry) === $relative && !($this->omitLinkedRegistration && $entry === self::LINK)) {
                        $children[] = basename($entry);
                    }
                }

                return fopen('php://memory', 'w+b');
            },
            nextEntry: static function () use (&$children): string|false {
                return array_shift($children) ?? false;
            },
            closeDirectory: static function ($stream): void {
                fclose($stream);
            }
        );
    }

    /**
     * Supplies a stable or changed read-only mount observation
     */
    private function observer(
        string $output = '',
        bool $available = true,
        bool $changeMount = false
    ): ApprovedRootCheckoutObserver {
        $filesystem = $this->createStub(ApprovedRootFilesystem::class);
        $filesystem->method('hasConfigurationDirectory')->willReturn(true);
        $filesystem->method('permissions')->willReturn(['readable' => true, 'writable' => false]);
        $boot = "fixture-boot\n";
        $mount = '2 1 0:1 / '.self::TARGET.' ro - tmpfs tmpfs rw';
        $snapshot = json_encode(['x-fight-approved-roots' => [
            'version' => 1, 'roots' => ['sample' => [
                'access'     => 'ro',
                'path'       => self::HOST,
                'target'     => self::TARGET,
                'activation' => Uuid::comb()->toString(),
                'mount'      => hash('sha256', serialize([$boot, '100', $mount]))
            ]]
        ]], JSON_THROW_ON_ERROR);
        $filesystem->method('read')->willReturnCallback(
            static function (string $path) use ($snapshot, $mount, $changeMount, $boot): string {
                static $seen = false;
                if ($path === '/kernel/mountinfo') {
                    $line = $seen && $changeMount ? '9'.substr($mount, 1) : $mount;
                    $seen = true;

                    return $line."\n";
                }

                return match ($path) {
                    '/settings/roots.json' => $snapshot,
                    '/proc/1/stat' => '1 (php-fpm) S '.str_repeat('0 ', 18)."100 0\n",
                    default => $boot
                };
            }
        );

        return new ApprovedRootCheckoutObserver(
            new ApprovedRootAccess($filesystem, '/settings/roots.json', '/bind', '/kernel/mountinfo'),
            $this->config($output, $available),
            $this->metadata()
        );
    }

    /**
     * Supplies decoder outcomes without starting a process
     */
    private function config(
        string $output,
        bool $available = true,
        int $exit = 0,
        string $stream = Process::OUT,
        bool $processFails = false
    ): ReadOnlyGitConfig {
        $file = $this->createStub(SplFileInfo::class);
        $file->method('isFile')->willReturn($available);
        $file->method('isExecutable')->willReturn($available);
        $process = $this->createMock(Process::class);
        $input = '';
        $process->method('setInput')->willReturnCallback(
            static function (string $bytes) use (&$input, $process): Process {
                $input = $bytes;

                return $process;
            }
        );
        $process->method('getOutput')->willReturnCallback(static function () use (&$input, $output): string {
            return $input === 'secondary config' ? '' : $output;
        });
        $process->method('run')->willReturnCallback(
            static function (callable $observe) use ($output, $exit, $stream, $processFails): int {
                if ($processFails) {
                    throw new RuntimeException();
                }
                $observe($stream, $output);

                return $exit;
            }
        );

        return new ReadOnlyGitConfig($file, $process);
    }

    /**
     * Expects observation to fail closed
     */
    private function refuses(callable $operation): void
    {
        try {
            $operation();
        } catch (UnexpectedValueException) {
            $this->addToAssertionCount(1);

            return;
        }
        self::fail('Expected observation refusal.');
    }
}
