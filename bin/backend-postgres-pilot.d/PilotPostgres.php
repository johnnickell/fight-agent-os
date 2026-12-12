<?php

declare(strict_types=1);

namespace Fight\Tooling\PostgresPilot;

use Docker\API\Model\HostConfig;
use Testcontainers\Container\GenericContainer;

/**
 * Class PilotPostgres
 */
final class PilotPostgres extends GenericContainer
{
    /**
     * Constructs PilotPostgres
     *
     * @param string $image PostgreSQL image
     * @param array $limits Compose test database limits
     *
     * @phpstan-param array{mem_limit: numeric-string, cpus: float, pids_limit: int} $limits
     */
    public function __construct(string $image, private readonly array $limits)
    {
        parent::__construct($image);
    }

    /**
     * Applies the Compose test database limits to Testcontainers
     */
    protected function createHostConfig(): HostConfig
    {
        $config = parent::createHostConfig() ?? new HostConfig();
        $config->setNetworkMode($this->networkName);
        $config->setMemory((int) $this->limits['mem_limit']);
        $config->setNanoCpus((int) ($this->limits['cpus'] * 1_000_000_000));
        $config->setPidsLimit($this->limits['pids_limit']);

        return $config;
    }
}
