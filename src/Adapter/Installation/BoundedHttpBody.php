<?php

declare(strict_types=1);

namespace App\Adapter\Installation;

/**
 * Class BoundedHttpBody
 *
 * Counts body bytes even without Content-Length and retains them only when needed
 */
final class BoundedHttpBody
{
    public const int LIMIT = 32768;

    private int $received = 0;
    private bool $exceeded = false;
    private string $body = '';

    /**
     * Constructs BoundedHttpBody
     */
    public function __construct(private readonly bool $retain, private readonly int $limit = self::LIMIT)
    {
    }

    /**
     * Returns a short write to stop curl before retaining a chunk that crosses the limit
     */
    public function write(string $chunk): int
    {
        $size = strlen($chunk);
        if ($size > $this->limit - $this->received) {
            $this->exceeded = true;

            return 0;
        }
        $this->received += $size;
        if ($this->retain) {
            $this->body .= $chunk;
        }

        return $size;
    }

    /**
     * Reports an aborted read caused by the byte limit
     */
    public function exceededLimit(): bool
    {
        return $this->exceeded;
    }

    /**
     * Returns the retained bytes, if any
     */
    public function contents(): string
    {
        return $this->body;
    }
}
