<?php

declare(strict_types=1);

namespace App\Adapter\Http\Api\V1\Authority;

use Fight\AccessControl\Domain\AccessControl\Role\Command\GrantPermissionToCustomRole;
use Fight\AccessControl\Domain\AccessControl\Role\Command\RevokePermissionFromCustomRole;
use Fight\AccessControl\Domain\AccessControl\Role\Query\GetRoleById;
use Fight\AccessControl\Domain\AccessControl\Role\Query\RoleView;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRevision;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Query\QueryBus;

/**
 * Class RolePermissionOutcome
 *
 * Determines the exact revision established by one synchronous membership request
 */
final readonly class RolePermissionOutcome
{
    /**
     * Constructs RolePermissionOutcome
     */
    public function __construct(private QueryBus $queryBus, private CommandBus $commandBus)
    {
    }

    /**
     * Uses the coherent predecessor and returns only after the handler confirms success
     */
    public function execute(GrantPermissionToCustomRole | RevokePermissionFromCustomRole $command): RoleRevision
    {
        /** @var RoleView $view */
        $view = $this->queryBus->fetch(new GetRoleById($command->getRoleId()));
        $expected = $command->getExpectedRevision();
        if (!$view->getRevision()->equals($expected)) {
            throw new StateConflict();
        }

        $held = array_any($view->getPermissionIds(), $command->getPermissionId()->equals(...));
        $changes = ($command instanceof GrantPermissionToCustomRole) !== $held;
        $this->commandBus->execute($command);

        // A competing commit can already be visible here; it is not this request's result.
        return $changes ? $expected->next() : $expected;
    }
}
