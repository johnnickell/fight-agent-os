<?php

declare(strict_types=1);

namespace App\Domain\Planning\WayfinderMap\Event;

use App\Domain\Planning\WayfinderMap\WayfinderMapId;
use App\Domain\Planning\WayfinderMap\WayfinderMapSlug;
use App\Domain\Workspace\Project\ProjectId;
use Fight\Common\Domain\Messaging\Event\Event;
use UnexpectedValueException;

/**
 * Class WayfinderMapCreated
 *
 * Records initial ownership, slug and a reference to the immutable creation payload
 */
final readonly class WayfinderMapCreated implements Event
{
    /**
     * Constructs WayfinderMapCreated
     */
    public function __construct(
        private WayfinderMapId $mapId,
        private ProjectId $projectId,
        private WayfinderMapSlug $slug,
        private string $contentDigest
    ) {
        if (preg_match('/\A[0-9a-f]{64}\z/D', $contentDigest) !== 1) {
            throw new UnexpectedValueException('Invalid Wayfinder map content digest.');
        }
    }

    /**
     * @inheritDoc
     */
    public static function fromArray(array $data): static
    {
        return new self(
            WayfinderMapId::fromString($data['map_id']),
            ProjectId::fromString($data['project_id']),
            new WayfinderMapSlug($data['slug']),
            $data['content_digest']
        );
    }

    /**
     * Identifies the payload owned by this creation event without content-derived deduplication
     */
    public function contentKey(): string
    {
        return 'wayfinder-map/'.$this->mapId->toString().'/1';
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return [
            'map_id'         => $this->mapId->toString(),
            'project_id'     => $this->projectId->toString(),
            'slug'           => $this->slug->toString(),
            'content_digest' => $this->getContentDigest()
        ];
    }

    /**
     * Returns the map ID
     */
    public function getMapId(): WayfinderMapId
    {
        return $this->mapId;
    }

    /**
     * Returns the project ID
     */
    public function getProjectId(): ProjectId
    {
        return $this->projectId;
    }

    /**
     * Returns the slug
     */
    public function getSlug(): WayfinderMapSlug
    {
        return $this->slug;
    }

    /**
     * Returns the content digest
     */
    public function getContentDigest(): string
    {
        return $this->contentDigest;
    }
}
