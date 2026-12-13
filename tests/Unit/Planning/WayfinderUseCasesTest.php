<?php

declare(strict_types=1);

namespace Tests\Unit\Planning;

use App\Application\Planning\WayfinderCreationAudit;
use App\Application\Planning\WayfinderMap\CommandHandler\CreateWayfinderMapHandler;
use App\Application\Planning\WayfinderTicket\CommandHandler\CreateWayfinderTicketHandler;
use App\Domain\Planning\PlanningActor;
use App\Domain\Planning\WayfinderMap\Command\CreateWayfinderMap;
use App\Domain\Planning\WayfinderMap\WayfinderMap;
use App\Domain\Planning\WayfinderMap\WayfinderMapContent;
use App\Domain\Planning\WayfinderMap\WayfinderMapId;
use App\Domain\Planning\WayfinderMap\WayfinderMapRepository;
use App\Domain\Planning\WayfinderMap\WayfinderMapSlug;
use App\Domain\Planning\WayfinderTicket\Command\CreateWayfinderTicket;
use App\Domain\Planning\WayfinderTicket\WayfinderReference;
use App\Domain\Planning\WayfinderTicket\WayfinderTicket;
use App\Domain\Planning\WayfinderTicket\WayfinderTicketContent;
use App\Domain\Planning\WayfinderTicket\WayfinderTicketId;
use App\Domain\Planning\WayfinderTicket\WayfinderTicketRepository;
use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Project\ProjectMetadata;
use App\Domain\Workspace\Project\ProjectRepository;
use App\Domain\Workspace\Project\ProjectSources;
use App\Domain\Workspace\Workspace\WorkspaceId;
use DateTimeImmutable;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Domain\AccessControl\Agent\AgentId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use Fight\Common\Domain\Messaging\Event\CommandFailedEvent;
use Fight\Common\Domain\Messaging\Event\EventMessage;
use Fight\Common\Domain\Messaging\MessageId;
use Fight\Common\Domain\Messaging\Meta;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use UnexpectedValueException;

/**
 * Class WayfinderUseCasesTest
 */
final class WayfinderUseCasesTest extends TestCase
{
    private DateTimeImmutable $time;
    private Project $project;
    private WayfinderMap $map;
    private CreateWayfinderMap $mapCommand;
    private CreateWayfinderTicket $ticketCommand;
    private bool $inTransaction = false;

    /**
     * Provides synthetic domain state and independent actor identities
     */
    protected function setUp(): void
    {
        $this->time = new DateTimeImmutable('2026-12-01T17:10:00.654321+01:00');
        $userId = UserId::generate();
        $this->project = Project::register(
            ProjectId::generate(),
            WorkspaceId::generate(),
            new ProjectMetadata('Wayfinder', 'wayfinder'),
            new ProjectSources(null, []),
            $userId,
            $this->time
        );
        $this->mapCommand = new CreateWayfinderMap(
            $this->project->getWorkspaceId(),
            $this->project->getId(),
            WayfinderMapId::generate(),
            new PlanningActor($userId),
            new WayfinderMapSlug('Next'),
            new WayfinderMapContent('Decide', 'One answer')
        );
        $this->map = WayfinderMap::create(
            $this->mapCommand->getMapId(),
            $this->project->getId(),
            $this->mapCommand->getSlug(),
            $this->mapCommand->getContent()
        );
        $this->ticketCommand = new CreateWayfinderTicket(
            $this->project->getWorkspaceId(),
            $this->project->getId(),
            $this->mapCommand->getMapId(),
            WayfinderTicketId::generate(),
            new PlanningActor(AgentId::generate()),
            new WayfinderTicketContent('Which approach?', 'This Project'),
            MessageId::generate(),
            str_repeat('b', 32)
        );
    }

    /**
     * Coordinates persistence and required audit before publishing the exact persisted envelope
     */
    #[DataProvider('publicationOutcomes')]
    public function testCommittedEnvelopeUsesOriginalActorAndExactCommand(bool $ticket, bool $publicationFails): void
    {
        $command = $ticket ? $this->ticketCommand : $this->mapCommand;
        self::assertEquals($command, $command::fromArray($command->toArray()));
        $id = MessageId::generate();
        $message = new CommandMessage($id, $this->time->modify('-1 second'), $command, Meta::create());
        $projectRepository = $this->createMock(ProjectRepository::class);
        $projectRepository->expects(self::once())->method('lock')
            ->with($command->getWorkspaceId(), $command->getProjectId())
            ->willReturn($this->project);
        $mapRepository = $this->createMock(WayfinderMapRepository::class);
        $ticketRepository = $this->createMock(WayfinderTicketRepository::class);
        $audit = $this->createMock(WayfinderCreationAudit::class);
        $eventDispatcher = $this->createMock(EventDispatcher::class);
        $failureNotification = null;
        $eventDispatcher->expects(
            $publicationFails ? self::once() : self::never()
        )->method('trigger')->willReturnCallback(
            static function (CommandFailedEvent $event) use (&$failureNotification): void {
                $failureNotification = $event;
            }
        );
        $publicationFailure = $publicationFails ? new RuntimeException('Synthetic subscriber failure') : null;
        $persisted = null;
        $written = static function (WayfinderMap|WayfinderTicket $root, EventMessage $event) use (&$persisted): void {
            $persisted = $event;
            self::assertSame($root->getCreation(), $event->payload());
        };
        if ($ticket) {
            $mapRepository->expects(self::once())->method('lockActiveMap')
                ->with($command->getProjectId(), $command->getMapId())
                ->willReturn($this->map);
            $ticketRepository->expects(self::once())->method('nextReference')->willReturn(new WayfinderReference(42));
            $ticketRepository->expects(self::once())->method('addTicket')->willReturnCallback($written);
        } else {
            $mapRepository->expects(self::once())->method('addMap')->willReturnCallback($written);
        }
        $audit->expects(self::once())->method('record')->willReturnCallback(function (
            WorkspaceId $workspaceId,
            ProjectId $projectId,
            EventMessage $event
        ) use (
            $command,
            &$persisted
        ): void {
            self::assertTrue($this->inTransaction);
            self::assertSame($command->getWorkspaceId(), $workspaceId);
            self::assertSame($command->getProjectId(), $projectId);
            self::assertSame($persisted, $event);
        });
        $eventDispatcher->expects(self::once())->method('dispatch')->willReturnCallback(function (
            EventMessage $event
        ) use (
            &$persisted,
            $command,
            $id,
            $publicationFailure
        ): void {
            self::assertFalse($this->inTransaction);
            self::assertSame($persisted, $event);
            self::assertSame($this->time, $event->timestamp());
            $eventMetadata = $event->meta()->toArray();
            self::assertSame($command->getActor()->getId()->toString(), $eventMetadata['actor_id']);
            self::assertSame($id->toString(), $eventMetadata['command_id']);
            self::assertSame($id->toString(), $eventMetadata['causation_id']);
            self::assertSame($command->getCorrelationId()?->toString(), $eventMetadata['correlation_id'] ?? null);
            self::assertSame($command->getRequestCorrelationId(), $eventMetadata['request_correlation_id'] ?? null);
            if ($publicationFailure !== null) {
                throw $publicationFailure;
            }
        });
        $handler = $ticket ? new CreateWayfinderTicketHandler(
            $projectRepository,
            $mapRepository,
            $ticketRepository,
            $audit,
            $this->unitOfWork(),
            $this->clock(),
            $eventDispatcher
        ) : new CreateWayfinderMapHandler(
            $projectRepository,
            $mapRepository,
            $audit,
            $this->unitOfWork(),
            $this->clock(),
            $eventDispatcher
        );
        self::assertSame($command::class, $handler::commandRegistration());
        try {
            $handler->handle($message);
            self::assertNull($publicationFailure);
        } catch (RuntimeException $failure) {
            self::assertSame($publicationFailure, $failure);
        }
        if ($publicationFails) {
            self::assertInstanceOf(CommandFailedEvent::class, $failureNotification);
            self::assertSame(
                'Wayfinder creation committed; event delivery failed.',
                $failureNotification->getErrorMessage()
            );
            self::assertSame([
                'operation' => $ticket ? 'create_wayfinder_ticket' : 'create_wayfinder_map'
            ], $failureNotification->getCommand()->toArray());
        }
    }

    /**
     * Exercises both aggregate-owned transactions
     *
     * @return iterable<array{bool}>
     */
    public static function creationKinds(): iterable
    {
        yield 'map' => [false];
        yield 'ticket' => [true];
    }

    /**
     * Covers errors from subscribers after both transactions have committed
     *
     * @return iterable<array{bool, bool}>
     */
    public static function publicationOutcomes(): iterable
    {
        foreach (self::creationKinds() as $name => [$ticket]) {
            yield "$name published" => [$ticket, false];
            yield "$name publication failed" => [$ticket, true];
        }
    }

    /**
     * Reports a private business failure without replacing the original error
     */
    #[DataProvider('creationKinds')]
    public function testFailureNotificationIsSafeAndDoesNotMaskTheError(bool $ticket): void
    {
        $original = new RuntimeException('private-transaction-marker');
        $transactionalUnitOfWork = $this->createStub(TransactionalUnitOfWork::class);
        $transactionalUnitOfWork->method('commitTransactional')->willThrowException($original);
        $eventDispatcher = $this->createMock(EventDispatcher::class);
        $notification = null;
        $eventDispatcher->expects(self::once())->method('trigger')->willReturnCallback(
            static function (CommandFailedEvent $event) use (&$notification): never {
                $notification = $event;
                throw new RuntimeException('The notification also failed');
            }
        );
        $projectRepository = $this->createStub(ProjectRepository::class);
        $wayfinderMapRepository = $this->createStub(WayfinderMapRepository::class);
        $audit = $this->createStub(WayfinderCreationAudit::class);
        $handler = $ticket ? new CreateWayfinderTicketHandler(
            $projectRepository,
            $wayfinderMapRepository,
            $this->createStub(WayfinderTicketRepository::class),
            $audit,
            $transactionalUnitOfWork,
            $this->clock(),
            $eventDispatcher
        ) : new CreateWayfinderMapHandler(
            $projectRepository,
            $wayfinderMapRepository,
            $audit,
            $transactionalUnitOfWork,
            $this->clock(),
            $eventDispatcher
        );
        try {
            $handler->handle(CommandMessage::create($ticket ? $this->ticketCommand : $this->mapCommand));
            self::fail('Expected the original creation failure.');
        } catch (RuntimeException $failure) {
            self::assertSame($original, $failure);
        }
        self::assertInstanceOf(CommandFailedEvent::class, $notification);
        self::assertSame(
            $ticket ? 'Wayfinder ticket creation failed.' : 'Wayfinder map creation failed.',
            $notification->getErrorMessage()
        );
        $operation = ['operation' => $ticket ? 'create_wayfinder_ticket' : 'create_wayfinder_map'];
        self::assertSame($operation, $notification->getCommand()->toArray());
        self::assertEquals($notification, CommandFailedEvent::fromArray($notification->toArray()));
    }

    /**
     * Refuses a nonexistent Project without writing audit or storage
     */
    public function testMapRequiresAnActiveProject(): void
    {
        $projectRepository = $this->createStub(ProjectRepository::class);
        $projectRepository->method('lock')->willReturn(null);
        $wayfinderMapRepository = $this->createMock(WayfinderMapRepository::class);
        $wayfinderMapRepository->expects(self::never())->method('addMap');
        $this->expectException(ResourceNotFound::class);
        (new CreateWayfinderMapHandler(
            $projectRepository,
            $wayfinderMapRepository,
            $this->createStub(WayfinderCreationAudit::class),
            $this->unitOfWork(),
            $this->clock(),
            $this->createStub(EventDispatcher::class)
        ))->handle(CommandMessage::create($this->mapCommand));
    }

    /**
     * Rejects unrelated command messages before any persistence
     */
    public function testMapHandlerRejectsTicketMessage(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new CreateWayfinderMapHandler(
            $this->createStub(ProjectRepository::class),
            $this->createStub(WayfinderMapRepository::class),
            $this->createStub(WayfinderCreationAudit::class),
            $this->unitOfWork(),
            $this->clock(),
            $this->createStub(EventDispatcher::class)
        ))->handle(CommandMessage::create($this->ticketCommand));
    }

    /**
     * Requires a valid Project and parent before allocating a reference
     */
    #[DataProvider('creationKinds')]
    public function testTicketRequiresAnActiveProjectAndMap(bool $hasProject): void
    {
        $projectRepository = $this->createStub(ProjectRepository::class);
        $projectRepository->method('lock')->willReturn($hasProject ? $this->project : null);
        $wayfinderMapRepository = $this->createStub(WayfinderMapRepository::class);
        $wayfinderMapRepository->method('lockActiveMap')->willReturn(null);
        $wayfinderTicketRepository = $this->createMock(WayfinderTicketRepository::class);
        $wayfinderTicketRepository->expects(self::never())->method('nextReference');
        $this->expectException(ResourceNotFound::class);
        (new CreateWayfinderTicketHandler(
            $projectRepository,
            $wayfinderMapRepository,
            $wayfinderTicketRepository,
            $this->createStub(WayfinderCreationAudit::class),
            $this->unitOfWork(),
            $this->clock(),
            $this->createStub(EventDispatcher::class)
        ))->handle(CommandMessage::create($this->ticketCommand));
    }

    /**
     * Rejects unrelated map commands before ticket allocation
     */
    public function testTicketHandlerRejectsMapMessage(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new CreateWayfinderTicketHandler(
            $this->createStub(ProjectRepository::class),
            $this->createStub(WayfinderMapRepository::class),
            $this->createStub(WayfinderTicketRepository::class),
            $this->createStub(WayfinderCreationAudit::class),
            $this->unitOfWork(),
            $this->clock(),
            $this->createStub(EventDispatcher::class)
        ))->handle(CommandMessage::create($this->mapCommand));
    }

    /**
     * Keeps an explicit system operation distinct and rejects unknown actor kinds
     */
    public function testSystemActorDoesNotBecomeAUser(): void
    {
        $system = new PlanningActor(MessageId::generate());
        self::assertSame('system', $system->toArray()['actor_kind']);
        self::assertEquals($system, PlanningActor::fromArray($system->toArray()));
        $this->expectException(UnexpectedValueException::class);
        PlanningActor::fromArray(array_replace($system->toArray(), ['actor_kind' => 'unknown']));
    }

    /**
     * Returns a deterministic clock for envelope attribution
     */
    private function clock(): Clock
    {
        $clock = $this->createStub(Clock::class);
        $clock->method('now')->willReturn($this->time);

        return $clock;
    }

    /**
     * Marks the callback boundary to distinguish audit from publication
     */
    private function unitOfWork(): TransactionalUnitOfWork
    {
        $unitOfWork = $this->createStub(TransactionalUnitOfWork::class);
        $unitOfWork->method('commitTransactional')->willReturnCallback(function (callable $transaction): mixed {
            $this->inTransaction = true;
            try {
                return $transaction();
            } finally {
                $this->inTransaction = false;
            }
        });

        return $unitOfWork;
    }
}
