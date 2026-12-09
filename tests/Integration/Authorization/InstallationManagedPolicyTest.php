<?php

declare(strict_types=1);

namespace Tests\Integration\Authorization;

use App\Adapter\Authorization\JsonManagedPolicy;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionId;
use PHPUnit\Framework\TestCase;

/**
 * Protects the approved installation catalog and least-privilege memberships
 */
final class InstallationManagedPolicyTest extends TestCase
{
    /**
     * Defines exactly the approved authority and references every supported permission
     */
    public function testExactCatalogAndMemberships(): void
    {
        $policy = (new JsonManagedPolicy())->load();
        $names = [];
        $tiers = [];
        foreach ($policy->getPermissions() as $permission) {
            $names[$permission->getId()->toString()] = $permission->getName()->toString();
            $tiers[$permission->getName()->toString()] = $permission->getTier()->value;
        }
        $expected = [
            'VIEW_DASHBOARD', 'READ_OWN_SESSIONS', 'DELETE_OWN_SESSIONS', 'READ_USERS', 'INVITE_USERS',
            'MANAGE_USER_INVITATIONS', 'ASSIGN_SUPER_ADMIN', 'REMOVE_SUPER_ADMIN', 'DISABLE_USERS',
            'ENABLE_USERS', 'DELETE_USERS', 'RESTORE_USERS', 'MANAGE_USER_ROLES', 'READ_SESSIONS',
            'DELETE_SESSIONS', 'READ_ROLES', 'CREATE_ROLES', 'UPDATE_ROLES', 'DELETE_ROLES',
            'READ_PERMISSIONS', 'MANAGE_ROLE_PERMISSIONS', 'READ_SWAGGER'
        ];
        $baseReferences = [
            ...$expected, 'READ_PROJECTS', 'REGISTER_PROJECTS', 'GENERATE_REFERENCE_IDS',
            'READ_INSTALLATION_INFORMATION'
        ];
        $checkouts = ['PREVIEW_PROJECT_CHECKOUTS', 'READ_PROJECT_CHECKOUTS', 'LINK_PROJECT_CHECKOUTS',
            'DESIGNATE_PROJECT_WORKTREES'];
        $changes = ['ARCHIVE_PROJECTS', 'RESTORE_PROJECTS', 'CHANGE_PROJECT_SOURCE',
            'EXPLAIN_CHECKOUT_MATCH', 'RELINK_PROJECT_CHECKOUTS'];
        $wayfinder = ['READ_WAYFINDER', 'CREATE_WAYFINDER_MAPS', 'CREATE_WAYFINDER_TICKETS'];
        $references = [...$baseReferences, ...$checkouts, ...$changes, ...$wayfinder];
        $catalog = [
            ...$baseReferences, 'READ_LOGS', 'EXPORT_LOGS', 'RESTORE_LOG_ARCHIVES', 'DOWNLOAD_LOG_ARCHIVES',
            ...$checkouts, ...$changes, ...$wayfinder
        ];
        self::assertSame($catalog, array_values($names));
        $safe = [
            'VIEW_DASHBOARD', 'READ_OWN_SESSIONS', 'DELETE_OWN_SESSIONS',
            'READ_PROJECTS', 'REGISTER_PROJECTS', 'GENERATE_REFERENCE_IDS',
            'ARCHIVE_PROJECTS', 'RESTORE_PROJECTS', 'CHANGE_PROJECT_SOURCE', ...$wayfinder
        ];
        foreach ($catalog as $name) {
            self::assertSame(in_array($name, $safe, true) ? 'ADMIN_SAFE' : 'SUPER_ADMIN_ONLY', $tiers[$name]);
        }
        $roles = $policy->getRoles();
        self::assertCount(2, $roles);
        self::assertSame('ROLE_USER', $roles[0]->getName()->toString());
        self::assertSame('ROLE_SUPER_ADMIN', $roles[1]->getName()->toString());
        $toName = static fn(PermissionId $id): string => $names[$id->toString()];
        self::assertSame(
            ['VIEW_DASHBOARD', 'READ_OWN_SESSIONS', 'DELETE_OWN_SESSIONS'],
            array_map($toName, $roles[0]->getPermissionIds())
        );
        self::assertSame($catalog, array_map($toName, $roles[1]->getPermissionIds()));
        self::assertSame($references, array_map($toName, $policy->getReferencedPermissionIds()));
        self::assertSame($policy->toArray(), (new JsonManagedPolicy())->load()->toArray());
        // Freeze the once-generated identity mapping as well as the separately asserted authority rules.
        self::assertSame(
            '3175f4f2518eaab35cd1c74f440296d082b00c3126e3597d7f45c6cb79006fea',
            hash('sha256', json_encode($policy->toArray(), JSON_THROW_ON_ERROR))
        );
    }
}
