<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Installation;

use App\Adapter\Installation\PlanningInstallationProbe;
use App\Application\Installation\Capability;
use App\Application\Installation\CapabilityReason;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Checks the bounded process and supplier output boundary without touching services
 */
final class PlanningInstallationProbeTest extends TestCase
{
    /**
     * Maps only documented read results and never reflects process messages or output
     */
    #[DataProvider('processResults')]
    public function testMapsDeclaredProbe(
        Capability $capability,
        string $target,
        int $exit,
        string $output,
        CapabilityReason $reason,
        ?string $version = null
    ): void {
        $process = $this->createStub(Process::class);
        $process->method('run')->willReturn($exit);
        $process->method('getOutput')->willReturn($output);
        $factory = static function (array $command, float $timeout) use ($process, $target): Process {
            self::assertSame(1.5, $timeout);
            self::assertSame($target, end($command));
            self::assertContains('/private/worker.php', $command);

            return $process;
        };
        $probe = new PlanningInstallationProbe('/private/worker.php', $factory);
        $result = $probe->observe($capability);
        self::assertSame($reason, $result->reason());
        self::assertSame($version, $result->version()?->number());
        self::assertSame([], $result->roots());
    }

    /**
     * Supplies supported health, readiness and failure observations
     *
     * @return iterable<array{Capability, string, int, string, CapabilityReason, 5?: string}>
     */
    public static function processResults(): iterable
    {
        $bad = CapabilityReason::MALFORMED_RESPONSE;
        $internal = CapabilityReason::INTERNAL_UNAVAILABLE;
        $postgresql = Capability::POSTGRESQL;
        $mailpit = Capability::MAILPIT->value;
        $s3 = Capability::PLANNING_STORAGE->value;
        yield [$postgresql, 'postgresql', 0, '17.12', CapabilityReason::AVAILABLE, '17.12'];
        yield [$postgresql, 'postgresql', 0, 'available', $bad];
        yield [$postgresql, 'postgresql', 0, 'not_configured', CapabilityReason::NOT_CONFIGURED];
        yield [$postgresql, 'postgresql', 0, 'unreachable', CapabilityReason::UNREACHABLE];
        yield [$postgresql, 'postgresql', 0, '17.12-private-marker', $bad];
        yield [Capability::MIGRATIONS, 'migrations', 0, 'migration_required', CapabilityReason::MIGRATION_REQUIRED];
        yield [Capability::MIGRATIONS, 'migrations', 1, '/private/DATABASE_URL-invented', $internal];
        yield [Capability::MAILPIT, $mailpit, 60, '', CapabilityReason::HTTPS_UNVERIFIED];
        yield [Capability::MAILPIT, $mailpit, 6, '', CapabilityReason::UNREACHABLE];
        yield [Capability::MAILPIT, $mailpit, 28, '', CapabilityReason::TIMEOUT];
        yield [Capability::MAILPIT, $mailpit, 63, '', $bad];
        yield [Capability::MAILPIT, $mailpit, 99, '', $internal];
        yield [Capability::MAILPIT, $mailpit, 0, 'invented SMTP marker', $bad];
        yield [Capability::MAILPIT, $mailpit, 0, '200 ', CapabilityReason::AVAILABLE];
        yield [Capability::PLANNING_STORAGE, $s3, 0, '403 application/xml', $bad];
        yield [Capability::PLANNING_STORAGE, $s3, 0, "\n403 application/xml", $bad];
        yield [Capability::PLANNING_STORAGE, $s3, 0, "<Error>\n403 application/xml", $bad];
        yield [Capability::PLANNING_STORAGE, $s3, 0, "<Error/>\n403 application/xml", $bad];
        yield [Capability::PLANNING_STORAGE, $s3, 0, "<html/>\n403 text/html", $bad];
        yield [Capability::PLANNING_STORAGE, $s3, 7, '', CapabilityReason::UNREACHABLE];
        yield [Capability::PLANNING_STORAGE, $s3, 0, "\n200 application/xml", CapabilityReason::UNHEALTHY];
        $roots = Capability::APPROVED_ROOTS;
        $path = 'approved_roots';
        yield [$roots, $path, 0, '{"roots":[],"reason":"no_configuration_mount"}', CapabilityReason::NOT_CONFIGURED];
        yield [$roots, $path, 0, '{"roots":[],"reason":"configuration_unavailable"}', $bad];
        yield [$roots, $path, 0, '{"roots":[],"reason":"mount_table_unavailable"}', CapabilityReason::NOT_CHECKABLE];
        yield [$roots, $path, 0, 'private-marker', $bad];
        yield [$roots, $path, 0, '{"roots":[{}],"reason":null}', $bad];
        yield [$roots, $path, 1, 'private-marker', $internal];
    }

    /**
     * Does not treat an anonymous refusal as verified Planning storage health
     */
    public function testAnonymousStorageRefusalIsNotACheckOfStorageHealth(): void
    {
        self::assertSame('not_checkable', CapabilityReason::STORAGE_RESPONDING->state());
        $process = $this->createStub(Process::class);
        $process->method('run')->willReturn(0);
        $process->method('getOutput')->willReturn(
            '<Error><Code>AccessDenied</Code><Message>invented-private-marker</Message></Error>'."\n403 application/xml"
        );
        $probe = new PlanningInstallationProbe('worker', static fn(): Process => $process);
        $result = $probe->observe(Capability::PLANNING_STORAGE);
        self::assertSame(CapabilityReason::STORAGE_RESPONDING, $result->reason());
        self::assertStringNotContainsString('invented-private-marker', serialize($result));
    }

    /**
     * Retains only explicit approved-root facts, not private descendants or arbitrary fields
     */
    #[DataProvider('rootReadings')]
    public function testProjectsApprovedRootFacts(?string $outcome, CapabilityReason $reason): void
    {
        $process = $this->createStub(Process::class);
        $process->method('run')->willReturn(0);
        $root = [
            'locator'      => 'root:books',
            'mounted'      => $outcome === null,
            'readable'     => $outcome === null,
            'writeGranted' => true,
            'writable'     => false,
            'reason'       => $outcome,
            'target'       => '/private/marker/descendant'
        ];
        $facts = ['reason' => null, 'roots' => [$root]];
        $process->method('getOutput')->willReturn(json_encode($facts, JSON_THROW_ON_ERROR));
        $probe = new PlanningInstallationProbe('worker', static fn(): Process => $process);
        $result = $probe->observe(Capability::APPROVED_ROOTS);
        self::assertSame($reason, $result->reason());
        self::assertSame('root:books', $result->roots()[0]->locator());
        self::assertTrue($result->roots()[0]->writeGranted());
        self::assertFalse($result->roots()[0]->writable());
        self::assertStringNotContainsString('/private/', serialize($result));
    }

    /**
     * Supplies exact supplier outcomes without any file access
     *
     * @return iterable<array{?string, CapabilityReason}>
     */
    public static function rootReadings(): iterable
    {
        yield [null, CapabilityReason::AVAILABLE];
        yield ['exact_mount_not_observed', CapabilityReason::NOT_MOUNTED];
        yield ['mount_table_unavailable', CapabilityReason::NOT_CHECKABLE];
        yield ['access_unavailable', CapabilityReason::UNHEALTHY];
        yield ['invented-marker', CapabilityReason::MALFORMED_RESPONSE];
    }

    /**
     * Leaves the host HTTPS origin to the operator without starting a worker
     */
    public function testHostIngressIsNotCheckedFromTheContainer(): void
    {
        $probe = new PlanningInstallationProbe(
            'worker',
            static fn(): never => self::fail('The report attempted the host-origin callback.')
        );
        $result = $probe->observe(Capability::HTTPS_INGRESS);
        self::assertSame(CapabilityReason::HOST_INGRESS_NOT_CHECKABLE, $result->reason());
        self::assertSame('not_checkable', $result->reason()->state());
        self::assertStringContainsString('Not checkable in the container', $result->reason()->explanation());
        self::assertStringContainsString('Host: ./bin/https check-ingress', $result->reason()->explanation());
        self::assertStringContainsString('Does not check health or readiness', $result->reason()->explanation());
    }

    /**
     * Returns safe reasons for local limits without making network requests
     */
    public function testNoProcessForLocalFacts(): void
    {
        $noProcess = static fn(): never => self::fail('Should not spawn a process.');
        $probe = new PlanningInstallationProbe('worker', $noProcess);
        self::assertSame(CapabilityReason::AVAILABLE, $probe->observe(Capability::APPLICATION)->reason());
        self::assertSame(
            CapabilityReason::PERSISTENCE_NOT_VERIFIED,
            $probe->observe(Capability::PERSISTENCE)->reason()
        );
    }

    /**
     * Classifies a hard process timeout without sleeping or relying on scheduling
     */
    public function testHardTimeoutIsSafe(): void
    {
        $process = $this->createStub(Process::class);
        $process->method('getTimeout')->willReturn(1.5);
        $process->method('getCommandLine')->willReturn('private process marker');
        $timeout = new ProcessTimedOutException($process, ProcessTimedOutException::TYPE_GENERAL);
        $process->method('run')->willThrowException($timeout);
        $probe = new PlanningInstallationProbe('worker', static fn(): Process => $process);
        $result = $probe->observe(Capability::POSTGRESQL);
        self::assertSame(CapabilityReason::TIMEOUT, $result->reason());
        self::assertNull($result->version());
        self::assertStringNotContainsString('private process marker', serialize($result));
    }
}
