<?php

declare(strict_types=1);

namespace App\Adapter\Http\Api\V1\Wayfinder;

use App\Adapter\Http\Api\V1\Projects\ProjectInput;
use App\Adapter\Http\Api\V1\Projects\ProjectWorkspaceAdmission;
use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\ProjectRepository;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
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
        private ProjectRepository $projectRepository
    ) {
    }

    /**
     * Returns admitted Project and actor without granting the request authority over any other target
     *
     * @return array{Project, UserId}
     */
    public function require(ServerRequestInterface $request): array
    {
        $workspaceId = ProjectInput::workspace($request);
        $actor = $this->workspaceAdmission->require(ProjectInput::authentication($request), $workspaceId);
        $project = $this->projectRepository->getById($workspaceId, ProjectInput::project($request));
        if ($project === null || !$project->isActive()) {
            throw new ResourceNotFound();
        }

        return [$project, $actor];
    }
}
