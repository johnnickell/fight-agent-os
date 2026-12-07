<?php

declare(strict_types=1);

namespace App\Application\Workspace\Project\View;

/**
 * Class ProjectHistoryPage
 *
 * Reports a bounded page of recorded Project transitions
 */
final readonly class ProjectHistoryPage
{
    /**
     * Constructs ProjectHistoryPage
     *
     * Carries the page and whether another page was observed
     *
     * @phpstan-param list<ProjectChange> $items
     */
    public function __construct(public array $items, public bool $hasMore, public int $offset, public int $limit)
    {
    }
}
