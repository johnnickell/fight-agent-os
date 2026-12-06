<?php

declare(strict_types=1);

namespace App\Adapter\Installation;

use Closure;

/**
 * Class CheckoutMetadata
 *
 * Binds native metadata primitives without mixing them with checkout observation policy
 *
 * @phpstan-type FileStatus array{dev: int, ino: int, uid: int, gid: int, mode: int, nlink: int, size: int}
 */
final readonly class CheckoutMetadata
{
    /** @var Closure(string): (FileStatus|false) */
    public Closure $status;
    /** @var Closure(resource): (FileStatus|false) */
    public Closure $openStatus;
    /** @var Closure(string): (string|false) */
    public Closure $canonicalPath;
    /** @var Closure(string): bool */
    public Closure $readable;
    /** @var Closure(string): bool */
    public Closure $searchable;
    /** @var Closure(string, string): (resource|false) */
    public Closure $open;
    /** @var Closure(string): (resource|false) */
    public Closure $openDirectory;
    /** @var Closure(resource): (string|false) */
    public Closure $nextEntry;
    /** @var Closure(resource): void */
    public Closure $closeDirectory;

    /**
     * Constructs CheckoutMetadata
     *
     * @param (Closure(string): (FileStatus|false))|null $status
     * @param (Closure(resource): (FileStatus|false))|null $openStatus
     * @param (Closure(string): (string|false))|null $canonicalPath
     * @param (Closure(string): bool)|null $readable
     * @param (Closure(string): bool)|null $searchable
     * @param (Closure(string, string): (resource|false))|null $open
     * @param (Closure(string): (resource|false))|null $openDirectory
     * @param (Closure(resource): (string|false))|null $nextEntry
     * @param (Closure(resource): void)|null $closeDirectory
     */
    public function __construct(
        ?Closure $status = null,
        ?Closure $openStatus = null,
        ?Closure $canonicalPath = null,
        ?Closure $readable = null,
        ?Closure $searchable = null,
        ?Closure $open = null,
        ?Closure $openDirectory = null,
        ?Closure $nextEntry = null,
        ?Closure $closeDirectory = null
    ) {
        /** @var Closure(string): (FileStatus|false) $nativeStatus */
        $nativeStatus = lstat(...);
        /** @var Closure(resource): (FileStatus|false) $nativeOpenStatus */
        $nativeOpenStatus = fstat(...);
        $this->status = $status ?? $nativeStatus;
        $this->openStatus = $openStatus ?? $nativeOpenStatus;
        $this->canonicalPath = $canonicalPath ?? realpath(...);
        $this->readable = $readable ?? is_readable(...);
        $this->searchable = $searchable ?? is_executable(...);
        $this->open = $open ?? fopen(...);
        $this->openDirectory = $openDirectory ?? opendir(...);
        $this->nextEntry = $nextEntry ?? readdir(...);
        $this->closeDirectory = $closeDirectory ?? closedir(...);
    }
}
