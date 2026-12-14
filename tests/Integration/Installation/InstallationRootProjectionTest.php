<?php

declare(strict_types=1);

namespace Tests\Integration\Installation;

use App\Adapter\Installation\PlanningInstallationProbe;
use App\Application\Installation\Capability;
use App\Application\Installation\CapabilityReason;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Projects a configured root with no exact mount using the native supplier reader
 */
final class InstallationRootProjectionTest extends TestCase
{
    /**
     * Does not mistake a readable fixture directory for a mounted, approved root
     */
    public function testConfiguredRootWithoutMountDoesNotClaimAccess(): void
    {
        $directory = sys_get_temp_dir().'/private-root-fixture-'.bin2hex(random_bytes(8));
        $target = $directory.'/fixture-'.str_repeat('a', 64);
        $configuration = $directory.'/roots.json';
        self::assertTrue(mkdir($directory, 0700));
        try {
            self::assertTrue(mkdir($target, 0700));
            self::assertNotFalse(file_put_contents($configuration, json_encode([
                'x-fight-approved-roots' => [
                    'version' => 1,
                    'roots'   => ['fixture' => ['target' => $target, 'access' => 'ro']]
                ]
            ], JSON_THROW_ON_ERROR)));
            $worker = <<<'PHP'
                use App\Adapter\Installation\ApprovedRootAccess;

                require $argv[1];
                $reader = new ApprovedRootAccess(
                    configuration: $argv[2], rootDirectory: $argv[3]
                );
                echo json_encode($reader->observe(), JSON_THROW_ON_ERROR);
                PHP;
            $probe = new PlanningInstallationProbe(
                'fixture-worker',
                static fn(array $command, float $timeout): Process => new Process([
                    $command[0], '-r', $worker, dirname(__DIR__, 3).'/vendor/autoload.php', $configuration, $directory
                ], timeout: $timeout)
            );
            $reading = $probe->observe(Capability::APPROVED_ROOTS);
            self::assertSame(CapabilityReason::NOT_MOUNTED, $reading->reason());
            self::assertCount(1, $reading->roots());
            $root = $reading->roots()[0];
            self::assertSame('root:fixture', $root->locator());
            self::assertSame(CapabilityReason::NOT_MOUNTED, $root->reason());
            self::assertFalse($root->mounted());
            self::assertFalse($root->readable());
            self::assertFalse($root->writeGranted());
            self::assertFalse($root->writable());
            self::assertStringNotContainsString('private-root-fixture-', serialize($reading));
        } finally {
            if (is_file($configuration)) {
                unlink($configuration);
            }
            if (is_dir($target)) {
                rmdir($target);
            }
            rmdir($directory);
        }
    }
}
