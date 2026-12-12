<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Project;

/**
 * Class ProjectSources
 *
 * Holds the explicit Project-owned equivalence set with bounded unique claims
 */
final readonly class ProjectSources
{
    /** @var list<SourceDescriptor> */
    private array $equivalent;

    /**
     * Constructs ProjectSources
     *
     * @phpstan-param list<SourceDescriptor> $equivalent
     */
    public function __construct(
        private ?SourceDescriptor $primary = null,
        array $equivalent = [],
        private ?SourceDescriptor $upstream = null
    ) {
        if (count($equivalent) > 7 || ($primary === null && $equivalent !== [])) {
            throw new ProjectInputRejected();
        }
        $keys = $primary === null ? [] : [$primary->key() => true];
        foreach ($equivalent as $source) {
            if (isset($keys[$source->key()])) {
                throw new ProjectInputRejected();
            }
            $keys[$source->key()] = true;
        }
        if ($upstream !== null && ($primary === null || isset($keys[$upstream->key()]))) {
            throw new ProjectInputRejected();
        }
        usort($equivalent, static fn(SourceDescriptor $leftSource, SourceDescriptor $rightSource): int => strcmp(
            $leftSource->key(),
            $rightSource->key()
        ));
        $this->equivalent = $equivalent;
    }

    /**
     * Reconstitutes stored, normalized descriptors
     *
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            $data['primary'] === null ? null : SourceDescriptor::reconstitute($data['primary']),
            array_values(array_map(SourceDescriptor::reconstitute(...), $data['equivalent'])),
            $data['upstream'] === null ? null : SourceDescriptor::reconstitute($data['upstream'])
        );
    }

    /**
     * Returns normalized descriptors and keeps the upstream outside the claim set
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'primary'    => $this->primary?->toArray(),
            'equivalent' => array_map(
                static fn(SourceDescriptor $source): array => $source->toArray(),
                $this->equivalent
            ),
            'upstream'   => $this->upstream?->toArray()
        ];
    }

    /**
     * Returns every approved claim in canonical order
     *
     * @return list<SourceDescriptor>
     */
    public function all(): array
    {
        return $this->primary === null ? [] : [$this->primary, ...$this->equivalent];
    }

    /**
     * Returns the equivalent source descriptors
     *
     * @return list<SourceDescriptor>
     */
    public function getEquivalent(): array
    {
        return $this->equivalent;
    }

    /**
     * Returns the primary source descriptor
     */
    public function getPrimary(): ?SourceDescriptor
    {
        return $this->primary;
    }

    /**
     * Returns the upstream source descriptor
     */
    public function getUpstream(): ?SourceDescriptor
    {
        return $this->upstream;
    }
}
