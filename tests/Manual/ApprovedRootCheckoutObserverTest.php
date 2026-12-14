<?php

declare(strict_types=1);

namespace Tests\Manual;

use App\Adapter\Installation\ApprovedRootAccess;
use App\Adapter\Installation\ApprovedRootCheckoutObserver;
use App\Adapter\Installation\ApprovedRootFilesystem;
use App\Adapter\Installation\ReadOnlyGitConfig;
use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Project\ProjectInputRejected;
use Fight\Common\Domain\Value\Identifier\Uuid;
use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Process\Process;
use UnexpectedValueException;

/**
 * Exercises checkout observation against Git's real metadata without giving Git an observation repository
 */
final class ApprovedRootCheckoutObserverTest extends TestCase
{
    /**
     * Observes a checkout and linked trees without modifying Git or exposing an unavailable location
     */
    public function testObservesRealGitWithoutModifyingIt(): void
    {
        $scratch = dirname(__DIR__, 2).'/var/checkout-observer-'.bin2hex(random_bytes(8));
        self::assertTrue(mkdir($scratch, 0700));
        $root = $scratch.'/sample-'.str_repeat('a', 64);
        $original = $root.'/original';
        $linked = $root.'/linked';
        $outside = $scratch.'/outside';
        $originalMask = umask(0022);
        try {
            self::assertTrue(mkdir($root, 0700));
            $this->git($scratch, 'init', '--template=', '-b', 'main', $original);
            file_put_contents($original.'/sample.txt', "fixture\n");
            $this->git($original, 'add', '--', 'sample.txt');
            $author = ['-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid'];
            $this->git($original, ...[...$author, 'commit', '-m', 'Fixture']);
            $this->git($original, 'remote', 'add', 'origin', 'https://github.com/example/sample.git');
            $this->git($original, 'worktree', 'add', '--detach', $linked);
            $this->git($original, 'worktree', 'add', '-b', 'outside-fixture', $outside);
            $this->git($root, 'clone', '--template=', '--no-local', $original, $root.'/clone');
            $this->git($root.'/clone', 'remote', 'set-url', 'origin', 'https://github.com/example/sample.git');
            $initial = $this->snapshot($scratch);
            $observer = $this->observer($scratch, $root);
            $host = HostId::generate();

            $main = $observer->observe($host, 'root:sample', 'original');
            self::assertNotNull($main);
            self::assertSame('original', $main->getWorktree());
            self::assertSame('original/.git', $main->getCommonDirectory());
            self::assertSame('branch', $main->getHeadKind());
            self::assertSame('main', $main->getBranch());
            self::assertFalse($main->hasMarker());
            self::assertCount(1, $main->getSources());
            self::assertSame(1, $main->getAvailableLinkedWorktrees());
            self::assertSame(1, $main->getUnavailableLinkedWorktrees());

            $other = $observer->observe($host, 'root:sample', 'linked');
            self::assertNotNull($other);
            self::assertSame('detached', $other->getHeadKind());
            self::assertNull($other->getBranch());
            self::assertSame($main->getCommonDirectory(), $other->getCommonDirectory());
            self::assertSame(1, $other->getAvailableLinkedWorktrees());
            self::assertSame(1, $other->getUnavailableLinkedWorktrees());
            $clone = $observer->observe($host, 'root:sample', 'clone');
            self::assertNotNull($clone);
            self::assertEquals($main->getSources(), $clone->getSources());
            self::assertSame($main->getContinuity()?->getCommonPath(), $other->getContinuity()?->getCommonPath());
            self::assertNotSame($main->getContinuity()?->getCommonPath(), $clone->getContinuity()?->getCommonPath());
            self::assertNotSame(
                $main->getContinuity()?->getWorktreePath(),
                $clone->getContinuity()?->getWorktreePath()
            );
            self::assertNull($observer->observe($host, 'root:sample', '../outside'));
            self::assertNull($observer->observe($host, 'root:sample', 'missing'));
            self::assertSame($initial, $this->snapshot($scratch));

            self::assertTrue(symlink($outside, $root.'/escape'));
            self::assertNull($observer->observe($host, 'root:sample', 'escape'));
            self::assertTrue(chmod($original.'/.git/config', 0666));
            self::assertNull($observer->observe($host, 'root:sample', 'original'));
            self::assertTrue(chmod($original.'/.git/config', 0644));
            $remote = 'https://synthetic:fixture@github.com/example/sample.git';
            $this->git($original, 'remote', 'set-url', 'origin', $remote);
            $this->expectException(ProjectInputRejected::class);
            $this->expectExceptionMessage('Invalid Project input.');
            $observer->observe($host, 'root:sample', 'original');
        } finally {
            umask($originalMask);
            $this->removeFixture($scratch);
        }
    }

    /**
     * Counts raw markers independently of ambient configuration and refuses includes without opening them
     */
    public function testReadsExactRawMarkersButNotIncludes(): void
    {
        $gitConfig = new ReadOnlyGitConfig();
        $raw = "[FightAgentOS]\ncheckoutlink = synthetic-first\ncheckoutlink = synthetic-second\n";
        self::assertSame(['markers' => 2, 'worktreeConfig' => false, 'remotes' => []], $gitConfig->inspect($raw));
        self::assertSame(1, $gitConfig->inspect("[fightagentos]\ncheckoutlink\n", true)['markers']);
        $this->expectException(UnexpectedValueException::class);
        $gitConfig->inspect("[includeIf \"gitdir:/\"]\npath = /never-open-include\n");
    }

    /**
     * Uses synthetic checked mount metadata with the real repository and Git decoder
     */
    private function observer(string $directory, string $root): ApprovedRootCheckoutObserver
    {
        $filesystem = $this->createStub(ApprovedRootFilesystem::class);
        $filesystem->method('hasConfigurationDirectory')->willReturn(true);
        $boot = "fixture-boot\n";
        $line = "2 1 0:1 / {$root} ro - tmpfs tmpfs rw";
        $filesystem->method('read')->willReturnMap([
            ['/settings/roots.json', 65537, json_encode(['x-fight-approved-roots' => [
                'version' => 1, 'roots' => ['sample' => [
                    'access'     => 'ro',
                    'path'       => $root,
                    'target'     => $root,
                    'activation' => Uuid::comb()->toString(),
                    'mount'      => hash('sha256', serialize([$boot, '100', $line]))
                ]]
            ]], JSON_THROW_ON_ERROR)],
            ['/kernel/mountinfo', 262145, $line."\n"],
            ['/proc/1/stat', 4096, '1 (php-fpm) S '.str_repeat('0 ', 18)."100 0\n"],
            ['/proc/sys/kernel/random/boot_id', 64, $boot]
        ]);
        $filesystem->method('permissions')->willReturn(['readable' => true, 'writable' => false]);

        return new ApprovedRootCheckoutObserver(
            new ApprovedRootAccess($filesystem, '/settings/roots.json', $directory, '/kernel/mountinfo'),
            new ReadOnlyGitConfig()
        );
    }

    /**
     * Runs fixture setup only, with no ambient Git settings or templates
     */
    private function git(string $directory, string ...$arguments): void
    {
        $process = new Process(['/usr/bin/env', '-i', 'LC_ALL=C', '/usr/local/bin/git', ...$arguments], $directory);
        $process->mustRun();
    }

    /**
     * Captures all fixture files, including config, refs, index and worktree paths before and after observation
     *
     * @return array<string, string|false>
     */
    private function snapshot(string $directory): array
    {
        $files = [];
        $iterator = new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS);
        foreach (new RecursiveIteratorIterator($iterator) as $file) {
            $files[$file->getPathname()] = hash_file('sha256', $file->getPathname());
        }
        ksort($files, SORT_STRING);

        return $files;
    }

    /**
     * Removes only the exclusively created test tree, including its linked worktrees
     */
    private function removeFixture(string $directory): void
    {
        $iterator = new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS);
        foreach (new RecursiveIteratorIterator($iterator, RecursiveIteratorIterator::CHILD_FIRST) as $file) {
            $path = $file->getPathname();
            if ($file->isDir() && !$file->isLink()) {
                rmdir($path);
            } else {
                unlink($path);
            }
        }
        rmdir($directory);
        self::assertFileDoesNotExist($directory);
    }
}
