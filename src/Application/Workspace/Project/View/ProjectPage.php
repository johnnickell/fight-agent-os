<?php

declare(strict_types=1);

namespace App\Application\Workspace\Project\View;

/**
 * Class ProjectPage
 */
final readonly class ProjectPage
{
    /**
     * Constructs ProjectPage
     *
     * @phpstan-param list<ProjectView> $items
     */
    public function __construct(private array $items, private bool $hasMore, private int $offset, private int $limit)
    {
    }

    /**
     * Returns the items on this page
     *
     * @return list<ProjectView>
     */
    public function getItems(): array
    {
        return $this->items;
    }

    /**
     * Reports whether another page is available
     */
    public function hasMore(): bool
    {
        return $this->hasMore;
    }

    /**
     * Returns the offset
     */
    public function getOffset(): int
    {
        return $this->offset;
    }

    /**
     * Returns the limit
     */
    public function getLimit(): int
    {
        return $this->limit;
    }
}
