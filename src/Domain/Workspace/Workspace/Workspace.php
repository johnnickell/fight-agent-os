<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Workspace;

use DateTimeImmutable;

/**
 * Class Workspace
 *
 * Represents the installation's initial Workspace without enrolling a Host or granting access
 */
final readonly class Workspace
{
    /**
     * Constructs Workspace
     */
    public function __construct(private WorkspaceId $id, private DateTimeImmutable $createdAt)
    {
    }

    /**
     * Returns the id
     */
    public function getId(): WorkspaceId
    {
        return $this->id;
    }

    /**
     * Returns the created at
     */
    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
