<?php

declare(strict_types=1);

namespace App\Application\Workspace\Project\QueryHandler;

use App\Application\Workspace\Project\View\ProjectSourceChangePreview;
use App\Domain\Workspace\Project\ProjectRepository;
use App\Domain\Workspace\Project\Query\PreviewProjectSourceChange;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Query\QueryHandler;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use InvalidArgumentException;

/**
 * Class PreviewProjectSourceChangeHandler
 *
 * Checks proposed primary and equivalent claims without considering the upstream a claim
 */
final readonly class PreviewProjectSourceChangeHandler implements QueryHandler
{
    /**
     * Constructs PreviewProjectSourceChangeHandler
     *
     * Receives the scoped Project collection
     */
    public function __construct(private ProjectRepository $projectRepository)
    {
    }

    /**
     * @inheritDoc
     */
    public static function queryRegistration(): string
    {
        return PreviewProjectSourceChange::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(QueryMessage $queryMessage): ProjectSourceChangePreview
    {
        /** @var PreviewProjectSourceChange $query */
        $query = $queryMessage->payload();
        if ($queryMessage->payloadType()->toClassName() !== PreviewProjectSourceChange::class) {
            throw new InvalidArgumentException('Unexpected Project query.');
        }
        $project = $this->projectRepository->getById($query->getWorkspaceId(), $query->getProjectId());
        if ($project === null) {
            throw new ResourceNotFound();
        }
        $owners = $this->projectRepository->countActiveSourceOwners(
            $query->getWorkspaceId(),
            $query->getSources()->all(),
            $project->getId()
        );

        return new ProjectSourceChangePreview(
            $query->getSources(),
            $project->getLifecycle(),
            $project->getSourceRevision(),
            $project->getLifecycleRevision(),
            $owners > 0
        );
    }
}
