<?php

declare(strict_types=1);

namespace App\Application\Workspace\Project\QueryHandler;

use App\Application\Workspace\Project\View\ProjectView;
use App\Domain\Workspace\Project\ProjectRepository;
use App\Domain\Workspace\Project\Query\FindActiveProjectById;
use Fight\Common\Application\Messaging\Query\QueryHandler;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use InvalidArgumentException;

/**
 * Class FindActiveProjectByIdHandler
 *
 * Reads an active Project without consulting archived claims
 */
final readonly class FindActiveProjectByIdHandler implements QueryHandler
{
    /**
     * Constructs FindActiveProjectByIdHandler
     */
    public function __construct(private ProjectRepository $projectRepository)
    {
    }

    /**
     * @inheritDoc
     */
    public static function queryRegistration(): string
    {
        return FindActiveProjectById::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(QueryMessage $queryMessage): ?ProjectView
    {
        /** @var FindActiveProjectById $query */
        $query = $queryMessage->payload();
        if ($queryMessage->payloadType()->toClassName() !== FindActiveProjectById::class) {
            throw new InvalidArgumentException('Unexpected Project query.');
        }
        $project = $this->projectRepository->getById($query->getWorkspaceId(), $query->getProjectId());

        return $project !== null && $project->isActive() ? ProjectView::fromProject($project) : null;
    }
}
