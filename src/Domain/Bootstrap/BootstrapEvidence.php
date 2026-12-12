<?php

declare(strict_types=1);

namespace App\Domain\Bootstrap;

use App\Domain\Bootstrap\Command\BootstrapSuperAdmin;
use Fight\AccessControl\Domain\AccessControl\User\UserId;

/**
 * Class BootstrapEvidence
 *
 * Distinguishes a trusted bootstrap operator from an authenticated or pending target
 */
final readonly class BootstrapEvidence
{
    /**
     * Constructs BootstrapEvidence
     *
     * Captures the operator and target of a verified bootstrap
     */
    private function __construct(private string $actorId, private UserId $userId)
    {
    }

    /**
     * Records verified bootstrap membership in a separate mandatory completion transaction
     */
    public static function completed(BootstrapSuperAdmin $command): self
    {
        return new self($command->operator()->auditActorId(), $command->userId());
    }

    /**
     * Returns the recorded audit actor
     */
    public function actorId(): string
    {
        return $this->actorId;
    }

    /**
     * Returns the invited administrator identity
     */
    public function userId(): UserId
    {
        return $this->userId;
    }
}
