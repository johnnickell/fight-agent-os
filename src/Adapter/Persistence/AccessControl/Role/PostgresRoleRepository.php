<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\AccessControl\Role;

use App\Adapter\Persistence\AccessControl\CatalogOrdering;
use App\Adapter\Persistence\Locking\AuthorizationReferenceFences;
use App\Adapter\Persistence\PersistenceConflict;
use App\Adapter\Persistence\PostgresUniqueConstraintRace;
use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Fight\AccessControl\Domain\AccessControl\Permission\Permission;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionId;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionTier;
use Fight\AccessControl\Domain\AccessControl\Role\Role;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRepository;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRevision;
use Fight\Common\Domain\Collection\ArrayList;
use Fight\Common\Domain\Repository\Pagination;
use Fight\Common\Domain\Repository\ResultSet;

/**
 * Class PostgresRoleRepository
 */
final readonly class PostgresRoleRepository implements RoleRepository
{
    /**
     * Constructs PostgresRoleRepository
     */
    public function __construct(
        private Connection $connection,
        private AuthorizationReferenceFences $referenceFences
    ) {
    }

    /**
     * @inheritDoc
     */
    public function add(Role $role): void
    {
        $this->holdWriters();
        if (!str_ends_with($role->getRevision()->toString(), ':1') || !$this->lockEligiblePermissions($role)) {
            throw new PersistenceConflict('Role permission membership is not authoritative.');
        }

        $incarnation = explode(':', $role->getRevision()->toString())[0];
        if (
            $this->connection->executeStatement(
                'INSERT INTO role_incarnations (incarnation, role_id) VALUES (?, ?) ON CONFLICT DO NOTHING',
                [$incarnation, $role->getId()->toString()]
            ) !== 1
        ) {
            throw new PersistenceConflict('The role identity or name is already in use.');
        }

        $inserted = $this->connection->executeStatement(
            <<<'SQL'
INSERT INTO roles (id, name, managed, created_at, updated_at, revision)
VALUES (:id, :name, :managed, :created_at, :updated_at, :revision)
ON CONFLICT DO NOTHING
SQL,
            $this->values($role),
            ['managed' => ParameterType::BOOLEAN]
        );
        if ($inserted !== 1) {
            throw new PersistenceConflict('The role identity or name is already in use.');
        }

        $this->insertMemberships($role);
    }

    /**
     * @inheritDoc
     */
    public function getById(RoleId $id): ?Role
    {
        return $this->one('id', $id->toString());
    }

    /**
     * @inheritDoc
     */
    public function getByName(RoleName $name): ?Role
    {
        return $this->one('name', $name->toString());
    }

    /**
     * @inheritDoc
     */
    public function getByIds(array $ids): array
    {
        $roles = [];
        $seen = [];

        foreach ($ids as $id) {
            $serialized = $id->toString();
            if (isset($seen[$serialized])) {
                continue;
            }

            $seen[$serialized] = true;
            $role = $this->getById($id);
            if ($role instanceof Role) {
                $roles[] = $role;
            }
        }

        return $roles;
    }

    /**
     * @inheritDoc
     */
    public function getAll(Pagination $pagination): ResultSet
    {
        $rows = CatalogOrdering::apply(
            $this->connection->createQueryBuilder()->select('*')->from('roles'),
            $pagination,
            allowName: true
        )
            ->setMaxResults($pagination->limit())
            ->setFirstResult($pagination->offset())
            ->fetchAllAssociative();
        $records = ArrayList::of(Role::class)->replace(array_map($this->hydrate(...), $rows));

        return new ResultSet(
            $pagination->page(),
            $pagination->perPage(),
            (int) $this->connection->createQueryBuilder()->select('COUNT(*)')->from('roles')->fetchOne(),
            $records
        );
    }

    /**
     * @inheritDoc
     */
    public function getManaged(): array
    {
        return array_values(array_map(
            $this->hydrate(...),
            $this->connection->createQueryBuilder()
                ->select('*')
                ->from('roles')
                ->where('managed = TRUE')
                ->orderBy('created_at')
                ->addOrderBy('id')
                ->fetchAllAssociative()
        ));
    }

    /**
     * @inheritDoc
     */
    public function getContainingPermission(PermissionId $id): array
    {
        return array_values(array_map(
            $this->hydrate(...),
            $this->connection->createQueryBuilder()
                ->select('roles.*')
                ->from('roles')
                ->innerJoin('roles', 'role_permissions', 'rp', 'rp.role_id = roles.id')
                ->where('rp.permission_id = :id')
                ->setParameter('id', $id->toString())
                ->orderBy('roles.created_at')
                ->addOrderBy('roles.id')
                ->fetchAllAssociative()
        ));
    }

    /**
     * @inheritDoc
     */
    public function validatePermissionReference(PermissionId $permissionId): bool
    {
        $this->referenceFences->holdPermissionReferences();

        return $this->lockAuthoritativePermissions([$permissionId]);
    }

    /**
     * @inheritDoc
     */
    public function validateCustomPermissionGrant(Permission $expected): bool
    {
        $this->referenceFences->holdPermissionReferences();
        if ($expected->getTier() !== PermissionTier::ADMIN_SAFE) {
            return false;
        }

        return $this->connection->fetchOne(
            <<<'SQL'
SELECT 1 FROM permissions WHERE id = :id AND name = :name AND tier = 'ADMIN_SAFE'
    AND managed = :managed AND created_at = :created_at AND updated_at = :updated_at
SQL,
            [
                'id'         => $expected->getId()->toString(),
                'name'       => $expected->getName()->toString(),
                'managed'    => $expected->isManaged(),
                'created_at' => $this->date($expected->getCreatedAt()),
                'updated_at' => $this->date($expected->getUpdatedAt())
            ],
            ['managed' => ParameterType::BOOLEAN]
        ) !== false;
    }

    /**
     * @inheritDoc
     */
    public function validateCurrent(Role $expected): bool
    {
        $this->holdWriters();
        $current = $this->getById($expected->getId());

        return $current !== null && $expected->hasSameState($current);
    }

    /**
     * @inheritDoc
     */
    public function replace(Role $expected, Role $replacement): bool
    {
        if (
            !$expected->getId()->equals($replacement->getId())
            || $expected->isManaged() !== $replacement->isManaged()
            || $expected->getCreatedAt() != $replacement->getCreatedAt()
        ) {
            return false;
        }

        $this->holdWriters();
        if ($expected->hasSameState($replacement)) {
            return $this->validateCurrent($expected);
        }
        if (
            !$expected->getRevision()->next()->equals($replacement->getRevision())
            || ($expected->getName()->equals($replacement->getName())
                && $this->permissionSet($expected) === $this->permissionSet($replacement))
            || !$this->lockEligiblePermissions($replacement)
        ) {
            return false;
        }

        $current = $this->connection->createQueryBuilder()
            ->select('*')
            ->from('roles')
            ->where('id = :id')
            ->setParameter('id', $expected->getId()->toString())
            ->forUpdate()
            ->fetchAssociative();
        if ($current === false || !$this->matches($expected, $current)) {
            return false;
        }

        $updated = PostgresUniqueConstraintRace::execute(
            $this->connection,
            'uq_roles_name',
            fn(): int => (int) $this->connection->createQueryBuilder()
                ->update('roles')
                ->set('name', ':name')
                ->set('managed', ':managed')
                ->set('updated_at', ':updated_at')
                ->set('revision', ':revision')
                ->where('id = :id')
                ->andWhere('name = :expected_name')
                ->andWhere('managed = :expected_managed')
                ->andWhere('created_at = :created_at')
                ->andWhere('updated_at = :expected_updated_at')
                ->andWhere(<<<'SQL'
NOT EXISTS (SELECT 1 FROM roles conflicting
    WHERE conflicting.name = :name AND conflicting.id <> :id)
SQL
                )
                ->setParameters([
                    'id'                  => $expected->getId()->toString(),
                    'name'                => $replacement->getName()->toString(),
                    'managed'             => $replacement->isManaged(),
                    'updated_at'          => $this->date($replacement->getUpdatedAt()),
                    'revision'            => $replacement->getRevision()->toString(),
                    'expected_name'       => $expected->getName()->toString(),
                    'expected_managed'    => $expected->isManaged(),
                    'created_at'          => $this->date($expected->getCreatedAt()),
                    'expected_updated_at' => $this->date($expected->getUpdatedAt())
                ], ['managed' => ParameterType::BOOLEAN, 'expected_managed' => ParameterType::BOOLEAN])
                ->executeStatement()
        );
        if ($updated !== 1) {
            return false;
        }

        $this->connection->delete('role_permissions', ['role_id' => $expected->getId()->toString()]);
        $this->insertMemberships($replacement);

        return true;
    }

    /**
     * @inheritDoc
     */
    public function remove(Role $role): bool
    {
        $this->holdWriters();
        if (!$this->validateCurrent($role)) {
            return false;
        }

        return $this->connection->createQueryBuilder()
            ->delete('roles')
            ->where('id = :id')
            ->andWhere('name = :name')
            ->andWhere('managed = :managed')
            ->andWhere('created_at = :created_at')
            ->andWhere('updated_at = :updated_at')
            ->andWhere('revision = :revision')
            ->andWhere('NOT EXISTS (SELECT 1 FROM user_role_assignments WHERE role_id = :id)')
            ->setParameters([
                'id'         => $role->getId()->toString(),
                'name'       => $role->getName()->toString(),
                'managed'    => $role->isManaged(),
                'created_at' => $this->date($role->getCreatedAt()),
                'updated_at' => $this->date($role->getUpdatedAt()),
                'revision'   => $role->getRevision()->toString()
            ], ['managed' => ParameterType::BOOLEAN])
            ->executeStatement() === 1;
    }

    /**
     * Validates current membership eligibility under the shared tier fence
     */
    private function lockEligiblePermissions(Role $role): bool
    {
        return $this->lockAuthoritativePermissions(
            $role->getPermissionIds(),
            $role->isManaged() && $role->getName()->toString() === 'ROLE_SUPER_ADMIN'
        );
    }

    /**
     * Acquires reference locks on the role's permissions
     *
     * @phpstan-param list<PermissionId> $permissionIds
     */
    private function lockAuthoritativePermissions(array $permissionIds, bool $allowProtected = true): bool
    {
        $ids = array_values(array_unique(array_map(
            static fn(PermissionId $id): string => $id->toString(),
            $permissionIds
        )));
        sort($ids);
        if ($ids === []) {
            return true;
        }

        // DBAL QueryBuilder only supports FOR UPDATE; membership needs the weaker KEY SHARE lock.
        $found = $this->connection->fetchFirstColumn(
            <<<'SQL'
SELECT id FROM permissions WHERE id IN (?)
    AND (tier = 'ADMIN_SAFE' OR (tier = 'SUPER_ADMIN_ONLY' AND ?))
ORDER BY id FOR KEY SHARE
SQL,
            [$ids, $allowProtected],
            [ArrayParameterType::STRING, ParameterType::BOOLEAN]
        );

        return count($found) === count($ids);
    }

    /**
     * Inserts role membership records
     */
    private function insertMemberships(Role $role): void
    {
        $ids = array_values(array_unique(array_map(
            static fn(PermissionId $id): string => $id->toString(),
            $role->getPermissionIds()
        )));
        sort($ids);

        foreach ($ids as $permissionId) {
            $this->connection->insert('role_permissions', [
                'role_id'       => $role->getId()->toString(),
                'permission_id' => $permissionId
            ]);
        }
    }

    /**
     * Reads one role and its ordered membership from the same PostgreSQL statement snapshot
     */
    private function one(string $column, string $value): ?Role
    {
        $row = $this->connection->createQueryBuilder()
            ->select('roles.*', <<<'SQL'
                array_to_json(ARRAY(
                    SELECT permission_id FROM role_permissions
                    WHERE role_id = roles.id
                    ORDER BY permission_id
                )) AS permission_ids
                SQL)
            ->from('roles')
            ->where($column.' = :value')
            ->setParameter('value', $value)
            ->fetchAssociative();
        if ($row === false) {
            return null;
        }

        /** @var list<string> $permissionIds */
        $permissionIds = json_decode((string) $row['permission_ids'], true, flags: JSON_THROW_ON_ERROR);

        return $this->hydrate($row, $permissionIds);
    }

    /**
     * Reconstitutes a role and its permissions from a database row
     *
     * @phpstan-param array<string, mixed> $row
     * @phpstan-param list<mixed>|null $membership
     */
    private function hydrate(array $row, ?array $membership = null): Role
    {
        $id = RoleId::fromString((string) $row['id']);
        $name = RoleName::fromString((string) $row['name']);
        $createdAt = new DateTimeImmutable((string) $row['created_at']);
        $permissionIds = array_map(
            static fn(mixed $permissionId): PermissionId => PermissionId::fromString((string) $permissionId),
            $membership ?? $this->membershipIds((string) $row['id'])
        );

        return Role::reconstitute(
            $id,
            $name,
            $permissionIds,
            $this->boolean($row['managed']),
            $createdAt,
            new DateTimeImmutable((string) $row['updated_at']),
            RoleRevision::fromString($row['revision'])
        );
    }

    /**
     * Checks stored role state against the expected role
     *
     * @phpstan-param array<string, mixed> $row
     */
    private function matches(Role $expected, array $row): bool
    {
        if (
            (string) $row['revision'] !== $expected->getRevision()->toString()
            || (string) $row['name'] !== $expected->getName()->toString()
            || $this->boolean($row['managed']) !== $expected->isManaged()
            || new DateTimeImmutable((string) $row['created_at']) != $expected->getCreatedAt()
            || new DateTimeImmutable((string) $row['updated_at']) != $expected->getUpdatedAt()
        ) {
            return false;
        }

        $stored = array_map(
            'strval',
            $this->membershipIds($expected->getId()->toString())
        );
        $wanted = array_values(array_unique(array_map(
            static fn(PermissionId $id): string => $id->toString(),
            $expected->getPermissionIds()
        )));
        sort($wanted);

        return $stored === $wanted;
    }

    /**
     * Lists the permission IDs assigned to a role
     *
     * @phpstan-return list<mixed>
     */
    private function membershipIds(string $roleId): array
    {
        return array_values($this->connection->createQueryBuilder()
            ->select('permission_id')
            ->from('role_permissions')
            ->where('role_id = :role_id')
            ->setParameter('role_id', $roleId)
            ->orderBy('permission_id')
            ->fetchFirstColumn());
    }

    /**
     * Maps role fields to database columns
     *
     * @phpstan-return array<string, mixed>
     */
    private function values(Role $role): array
    {
        return [
            'id'         => $role->getId()->toString(),
            'name'       => $role->getName()->toString(),
            'managed'    => $role->isManaged(),
            'created_at' => $this->date($role->getCreatedAt()),
            'updated_at' => $this->date($role->getUpdatedAt()),
            'revision'   => $role->getRevision()->toString()
        ];
    }

    /**
     * Serializes Role writers with registration and Permission reference changes
     */
    private function holdWriters(): void
    {
        $this->referenceFences->holdPermissionReferences();
        $this->referenceFences->holdRoleReferences();
    }

    /**
     * Returns canonical membership for change admission
     *
     * @return list<string>
     */
    private function permissionSet(Role $role): array
    {
        $ids = array_map(static fn(PermissionId $id): string => $id->toString(), $role->getPermissionIds());
        sort($ids);

        return $ids;
    }

    /**
     * Converts a database boolean value
     */
    private function boolean(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 't';
    }

    /**
     * Formats a date for PostgreSQL
     */
    private function date(DateTimeImmutable $date): string
    {
        return $date->format('Y-m-d H:i:s.uP');
    }
}
