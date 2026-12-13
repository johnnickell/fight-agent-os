<?php

declare(strict_types=1);

namespace App\Application\Installation\QueryHandler;

use App\Application\Installation\Capability;
use App\Application\Installation\InstallationProbe;
use App\Application\Installation\View\CapabilityView;
use App\Application\Installation\View\InstallationCapabilitiesView;
use App\Domain\Installation\Query\GetInstallationCapabilities;
use Closure;
use DateTimeImmutable;
use Fight\Common\Application\Messaging\Query\QueryHandler;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use InvalidArgumentException;

/**
 * Class GetInstallationCapabilitiesHandler
 *
 * Collects one fresh pass over the declared capabilities; never caches results
 */
final readonly class GetInstallationCapabilitiesHandler implements QueryHandler
{
    private const int FRESH_FOR_SECONDS = 15;

    /**
     * Constructs GetInstallationCapabilitiesHandler
     *
     * @phpstan-param Closure(): DateTimeImmutable $clock
     */
    public function __construct(private InstallationProbe $installationProbe, private Closure $clock)
    {
    }

    /**
     * @inheritDoc
     */
    public static function queryRegistration(): string
    {
        return GetInstallationCapabilities::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(QueryMessage $queryMessage): InstallationCapabilitiesView
    {
        /** @var GetInstallationCapabilities $query */
        $query = $queryMessage->payload();
        if ($queryMessage->payloadType()->toClassName() !== GetInstallationCapabilities::class) {
            throw new InvalidArgumentException('Unexpected installation query.');
        }

        $readings = [];
        foreach (Capability::cases() as $capability) {
            $started = ($this->clock)();
            $readings[] = [$capability, $this->installationProbe->observe($capability), $started];
        }
        $completed = ($this->clock)();
        $capabilities = [];
        foreach ($readings as [$capability, $reading, $started]) {
            $age = $completed->getTimestamp() - $started->getTimestamp();
            $capabilities[] = new CapabilityView($capability, $reading, $started, $age < 0
                || $age >= self::FRESH_FOR_SECONDS);
        }

        return new InstallationCapabilitiesView($completed, $capabilities);
    }
}
