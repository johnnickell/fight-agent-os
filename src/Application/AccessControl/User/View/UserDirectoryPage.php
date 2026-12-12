<?php

declare(strict_types=1);

namespace App\Application\AccessControl\User\View;

/**
 * Class UserDirectoryPage
 *
 * Exposes a safe directory page with canonical pagination metadata
 */
final readonly class UserDirectoryPage
{
    /**
     * Constructs UserDirectoryPage
     *
     * @phpstan-param list<DirectoryUser> $users
     */
    public function __construct(
        private int $page,
        private int $perPage,
        private int $totalPages,
        private int $totalRecords,
        private array $users
    ) {
    }

    /**
     * Returns the page number
     */
    public function page(): int
    {
        return $this->page;
    }

    /**
     * Returns the page size
     */
    public function perPage(): int
    {
        return $this->perPage;
    }

    /**
     * Returns the number of pages
     */
    public function totalPages(): int
    {
        return $this->totalPages;
    }

    /**
     * Returns the number of matching Users
     */
    public function totalRecords(): int
    {
        return $this->totalRecords;
    }

    /**
     * Returns the Users on this page
     *
     * @return list<DirectoryUser>
     */
    public function users(): array
    {
        return $this->users;
    }
}
