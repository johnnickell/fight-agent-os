<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Host;

/**
 * Interface HostRepository
 */
interface HostRepository
{
    /**
     * Finds the enrolled initial Host without creating one
     */
    public function findInitial(): ?Host;

    /**
     * Adds the initial Host within the owning transaction
     *
     * @throws InitialHostAlreadyExists
     */
    public function addInitial(Host $host): void;
}
