<?php

declare(strict_types=1);

namespace App\Application\Workspace\Project\QueryHandler;

use App\Application\Workspace\Project\ProjectChangeAudit;
use App\Application\Workspace\Project\View\ProjectHistoryPage;
use App\Domain\Workspace\Project\ProjectRepository;
use App\Domain\Workspace\Project\Query\ListProjectHistory;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Query\QueryHandler;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use InvalidArgumentException;

/**
 * Class ListProjectHistoryHandler
 *
 * Returns the retained history only for a Project in the requested scope
 */
final readonly class ListProjectHistoryHandler implements QueryHandler
{
    /**
     * Constructs ListProjectHistoryHandler
     *
     * Receives the scoped Project and retained audit capabilities
     */
    public function __construct(
        private ProjectRepository $projectRepository,
        private ProjectChangeAudit $projectChangeAudit
    ) {
    }

    /**
     * @inheritDoc
     */
    public static function queryRegistration(): string
    {
        return ListProjectHistory::class;
    }

    /**
     * @inheritDoc
     */
    public function handle(QueryMessage $queryMessage): ProjectHistoryPage
    {
        $query = $queryMessage->payload();
        if (!$query instanceof ListProjectHistory) {
            throw new InvalidArgumentException('Unexpected Project query.');
        }
        if ($this->projectRepository->getById($query->workspaceId, $query->projectId) === null) {
            throw new ResourceNotFound();
        }
        $items = $this->projectChangeAudit->slice(
            $query->workspaceId,
            $query->projectId,
            $query->offset,
            $query->limit + 1
        );

        return new ProjectHistoryPage(
            array_slice($items, 0, $query->limit),
            count($items) > $query->limit,
            $query->offset,
            $query->limit
        );
    }
}
