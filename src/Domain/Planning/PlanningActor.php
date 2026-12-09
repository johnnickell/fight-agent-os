<?php

declare(strict_types=1);

namespace App\Domain\Planning;

use Fight\AccessControl\Domain\AccessControl\Agent\AgentId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Messaging\MessageId;
use UnexpectedValueException;

/**
 * Class PlanningActor
 *
 * Distinguishes acting agents, users and explicitly identified system operations
 */
final readonly class PlanningActor
{
    /**
     * Constructs PlanningActor
     */
    public function __construct(private UserId|AgentId|MessageId $id)
    {
    }

    /**
     * Restores a recorded actor without falling back to user attribution
     *
     * @phpstan-param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(match ($data['actor_kind']) {
            'user'   => UserId::fromString($data['actor_id']),
            'agent'  => AgentId::fromString($data['actor_id']),
            'system' => MessageId::fromString($data['actor_id']),
            default  => throw new UnexpectedValueException('Unsupported Planning actor kind.')
        });
    }

    /**
     * Returns the distinct actor kind and identity for provenance
     *
     * @return array{actor_kind: string, actor_id: string}
     */
    public function toArray(): array
    {
        return [
            'actor_kind' => match (true) {
                $this->id instanceof UserId  => 'user',
                $this->id instanceof AgentId => 'agent',
                default                      => 'system'
            },
            'actor_id'   => $this->id->toString()
        ];
    }

    /**
     * Returns the id
     */
    public function getId(): UserId|AgentId|MessageId
    {
        return $this->id;
    }
}
