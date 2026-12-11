<?php

declare(strict_types=1);

namespace App\Adapter\Http\Api\V1\Wayfinder;

use App\Adapter\Http\Api\V1\Projects\ProjectInput;
use App\Adapter\Http\Api\V1\Projects\ProjectWorkspaceAdmission;
use App\Application\Workspace\Project\View\ProjectView;
use App\Domain\Workspace\Project\Query\FindActiveProjectById;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class WayfinderAdmission
 *
 * Checks the current Project target after the HTTP operation permission
 */
final readonly class WayfinderAdmission
{
    /**
     * Constructs WayfinderAdmission
     */
    public function __construct(
        private ProjectWorkspaceAdmission $workspaceAdmission,
        private QueryBus $queryBus
    ) {
    }

    /**
     * Returns admitted Project and actor without granting the request authority over any other target
     *
     * @return array{ProjectView, UserId}
     */
    public function require(ServerRequestInterface $request): array
    {
        $workspaceId = ProjectInput::workspace($request);
        $actor = $this->workspaceAdmission->require(ProjectInput::authentication($request), $workspaceId);
        $project = $this->queryBus->fetch(new FindActiveProjectById($workspaceId, ProjectInput::project($request)));
        if ($project === null) {
            throw new ResourceNotFound();
        }

        return [$project, $actor];
    }
}
