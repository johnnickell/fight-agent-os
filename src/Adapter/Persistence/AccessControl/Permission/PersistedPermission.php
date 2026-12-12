<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\AccessControl\Permission;

use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\Permission\Permission;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionId;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionName;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionTier;

/**
 * Class PersistedPermission
 *
 * Reconstitutes a managed Permission without invoking no-op reconciliation
 */
final class PersistedPermission extends Permission
{
    /**
     * Reconstitutes stored managed state including its update time
     */
    public static function reconstitute(
        PermissionId $id,
        PermissionName $name,
        PermissionTier $tier,
        DateTimeImmutable $createdAt,
        DateTimeImmutable $updatedAt
    ): self {
        return new self($id, $name, $tier, true, $createdAt, $updatedAt);
    }
}
