<?php

declare(strict_types=1);

namespace Tests\Unit\Workspace;

use App\Adapter\Installation\UnavailableCheckoutLinkWriter;
use App\Application\Workspace\Checkout\CheckoutLinkCompletionAudit;
use App\Application\Workspace\Checkout\CheckoutLinkWriterBoundary;
use App\Application\Workspace\Checkout\CheckoutObserver;
use App\Application\Workspace\Checkout\CommandHandler\FinalizeCheckoutLinkHandler;
use App\Application\Workspace\Checkout\InspectCheckoutLink;
use App\Application\Workspace\Checkout\QueryHandler\GetCheckoutLinkResultHandler;
use App\Domain\Workspace\Checkout\Checkout;
use App\Domain\Workspace\Checkout\CheckoutEvidence;
use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Checkout\CheckoutLinkConflict;
use App\Domain\Workspace\Checkout\CheckoutLinkExecutorId;
use App\Domain\Workspace\Checkout\CheckoutLinkJournal;
use App\Domain\Workspace\Checkout\CheckoutLinkMarker;
use App\Domain\Workspace\Checkout\CheckoutLinkOperationId;
use App\Domain\Workspace\Checkout\CheckoutLinkProposalId;
use App\Domain\Workspace\Checkout\CheckoutLinkRequest;
use App\Domain\Workspace\Checkout\CheckoutLinkReservation;
use App\Domain\Workspace\Checkout\CheckoutLinkResult;
use App\Domain\Workspace\Checkout\CheckoutRepository;
use App\Domain\Workspace\Checkout\Command\FinalizeCheckoutLink;
use App\Domain\Workspace\Checkout\Command\LinkCheckout;
use App\Domain\Workspace\Checkout\Event\CheckoutLinked;
use App\Domain\Workspace\Checkout\Query\GetCheckoutLinkResult;
use App\Domain\Workspace\Checkout\Query\PreviewCheckoutLink;
use App\Domain\Workspace\Checkout\RetainedCheckoutLink;
use App\Domain\Workspace\Host\Host;
use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Host\HostRepository;
use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Project\ProjectMetadata;
use App\Domain\Workspace\Project\ProjectRepository;
use App\Domain\Workspace\Project\ProjectSources;
use App\Domain\Workspace\Workspace\WorkspaceId;
use App\Domain\Workspace\Worktree\Event\WorktreeLinked;
use App\Domain\Workspace\Worktree\Worktree;
use App\Domain\Workspace\Worktree\WorktreeId;
use App\Domain\Workspace\Worktree\WorktreeRepository;
use Closure;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use Fight\Common\Domain\Messaging\Event\Event;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Tests\Support\AccessClock;

/**
 * Exercises exact-operation checks and event timing behind an injected writer boundary
 */
final class CheckoutLinkFinalizationTest extends TestCase
{
    private CheckoutLinkRequest $request;
    private AccessClock $clock;
    private ?Host $host;
    private InspectCheckoutLink $inspection;
    private CheckoutLinkJournal&MockObject $journal;
    private CheckoutRepository&MockObject $checkouts;
    private WorktreeRepository&MockObject $worktrees;
    private CheckoutLinkCompletionAudit&MockObject $audit;
    private EventDispatcher&MockObject $events;
    private CheckoutLinkExecutorId $executorId;
    private string $marker;
    private bool $transaction = false;
    private bool $writerExcluded = false;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->clock = new AccessClock(new DateTimeImmutable('2026-12-04T12:00:00Z'));
        $this->request = new CheckoutLinkRequest(
            WorkspaceId::generate(),
            ProjectId::generate(),
            HostId::generate(),
            UserId::generate(),
            'root:fixtures',
            'project',
            'operation-key',
            CheckoutLinkProposalId::generate(),
            CheckoutLinkOperationId::generate(),
            CheckoutId::generate(),
            WorktreeId::generate(),
            $this->clock->now()
        );
        $this->executorId = CheckoutLinkExecutorId::generate();
        $request = $this->request;
        $this->marker = (new CheckoutLinkMarker(
            $request->workspaceId,
            $request->projectId,
            $request->hostId,
            $request->checkoutId,
            1,
            $request->operationId
        ))->value();
        $this->host = new Host($request->hostId, $request->workspaceId, $this->clock->now());
        $projects = $this->createStub(ProjectRepository::class);
        $projects->method('getById')->willReturn(Project::register(
            $request->projectId,
            $request->workspaceId,
            new ProjectMetadata('Project', 'project'),
            new ProjectSources(),
            $request->actorId,
            $this->clock->now()
        ));
        $hosts = $this->createStub(HostRepository::class);
        $hosts->method('findInitial')->willReturnCallback(fn() => $this->host);
        $observer = $this->createMock(CheckoutObserver::class);
        $observer->method('observe')->willReturnCallback(function (): CheckoutEvidence {
            self::assertFalse($this->transaction);

            return $this->evidence(false);
        });
        $this->inspection = new InspectCheckoutLink($projects, $hosts, $observer);
        $this->journal = $this->createMock(CheckoutLinkJournal::class);
        $this->checkouts = $this->createMock(CheckoutRepository::class);
        $this->worktrees = $this->createMock(WorktreeRepository::class);
        $this->audit = $this->createMock(CheckoutLinkCompletionAudit::class);
        $this->events = $this->createMock(EventDispatcher::class);
    }

    /**
     * Finishes an admitted intent after proposal expiry and emits exact facts only after committing
     */
    public function testExactRecoveryAndReplay(): void
    {
        $pending = $this->pending();
        $retained = $pending;
        $this->clock->time = $pending->expiresAt->modify('+1 hour');
        $this->journal->method('find')->willReturnCallback(static function () use (&$retained): RetainedCheckoutLink {
            return $retained;
        });
        $this->journal->expects(self::once())->method('lockSubjects')->willReturnCallback(function (): void {
            self::assertTrue($this->transaction && $this->writerExcluded);
        });
        $request = $this->request;
        $this->checkouts->expects(self::once())->method('addCheckout')->with(
            new Checkout(
                $request->checkoutId,
                $request->workspaceId,
                $request->projectId,
                $request->hostId,
                'root:fixtures',
                '/fixtures/project/.git'
            ),
            $request->operationId,
            1
        );
        $this->worktrees->expects(self::once())->method('addWorktree')->with(
            new Worktree($request->worktreeId, $request->checkoutId, '/fixtures/project', '/fixtures/project/.git'),
            $request->operationId
        );
        $this->journal->expects(self::once())->method('recordResult')->willReturnCallback(
            static function (CheckoutLinkResult $result) use (&$retained, $pending): void {
                $retained = new RetainedCheckoutLink(
                    $pending->request,
                    $pending->issuedAt,
                    $pending->expiresAt,
                    '',
                    false,
                    $pending->reservation,
                    $result
                );
            }
        );
        $this->audit->expects(self::once())->method('recordCompletion')->with(
            self::isInstanceOf(CheckoutLinkResult::class),
            $request->actorId,
            $this->executorId
        );
        $emitted = [];
        $this->events->expects(self::exactly(2))->method('trigger')->willReturnCallback(function (Event $event) use (
            &$emitted
        ): void {
            self::assertFalse($this->transaction);
            self::assertTrue($this->writerExcluded);
            self::assertEquals($event, $event::fromArray($event->toArray()));
            $emitted[] = $event;
        });
        $handler = $this->handler($this->writer());
        $command = FinalizeCheckoutLink::fromArray($request->toArray());
        self::assertSame($request->toArray(), $command->toArray());
        $handler->handle(CommandMessage::create($command));
        $handler->handle(CommandMessage::create($command));
        self::assertEquals([
            new CheckoutLinked(
                $request->workspaceId,
                $request->projectId,
                $request->hostId,
                $request->checkoutId,
                $request->operationId
            ),
            new WorktreeLinked($request->workspaceId, $request->checkoutId, $request->worktreeId, $request->operationId)
        ], $emitted);
        $query = GetCheckoutLinkResult::fromArray($request->toArray());
        $status = (new GetCheckoutLinkResultHandler($this->journal))->handle(QueryMessage::create($query));
        self::assertSame($request->toArray(), $query->toArray());
        self::assertEquals($request->operationId, $status->operationId);
        self::assertEquals($request->checkoutId, $status->result?->checkoutId);
        self::assertEquals($request->worktreeId, $status->result?->worktreeId);
    }

    /**
     * Refuses absent, conflicting and stale evidence without persisting a result or emitting events
     */
    #[DataProvider('refusals')]
    public function testRefuses(string $scenario): void
    {
        $pending = $this->pending(
            $scenario === 'wrong_generation' ? 2 : 1,
            $scenario === 'other_operation' ? CheckoutLinkOperationId::generate() : null
        );
        $current = match ($scenario) {
            'no_pending' => null,
            'unconsumed' => new RetainedCheckoutLink(
                $this->request,
                $pending->issuedAt,
                $pending->expiresAt,
                '',
                false
            ),
            'changed_reservation' => $this->pending(2),
            default => $pending
        };
        if ($scenario === 'missing_host') {
            $this->host = null;
        }
        $request = $scenario === 'foreign_subject' ? CheckoutLinkRequest::fromArray(array_replace(
            $this->request->toArray(),
            ['operation_id' => CheckoutLinkOperationId::generate()->toString()]
        )) : $this->request;
        $this->journal->method('find')->willReturnOnConsecutiveCalls(
            $scenario === 'changed_reservation' ? $pending : $current,
            $current
        );
        $this->checkouts->expects(self::never())->method('addCheckout');
        $this->journal->expects(self::never())->method('recordResult');
        $this->events->expects(self::never())->method('trigger');
        $writer = $scenario === 'no_grant' ? new UnavailableCheckoutLinkWriter() : $this->writer($scenario);
        $handler = $this->handler($writer);
        $this->expectException(CheckoutLinkConflict::class);
        $handler->handle(CommandMessage::create(new FinalizeCheckoutLink($request)));
    }

    /**
     * Covers refusal before readback, at exact marker comparison, and at the transaction fence
     *
     * @return iterable<string, array{string}>
     */
    public static function refusals(): iterable
    {
        foreach (
            [
            'no_pending', 'unconsumed', 'no_grant', 'foreign_subject', 'wrong_generation', 'other_operation',
            'missing_marker', 'duplicate_marker', 'worktree_override', 'different_marker', 'changed_path',
            'root_drift', 'changed_reservation', 'missing_host'
            ] as $case
        ) {
            yield $case => [$case];
        }
    }

    /**
     * Suppresses duplicate effects if another call committed while this call waited for exclusion
     */
    public function testCompletionWhileWaitingForLock(): void
    {
        $pending = $this->pending();
        $request = $this->request;
        $complete = new RetainedCheckoutLink(
            $request,
            $pending->issuedAt,
            $pending->expiresAt,
            '',
            false,
            $pending->reservation,
            new CheckoutLinkResult(
                $request->operationId,
                $request->projectId,
                $request->hostId,
                $request->checkoutId,
                $request->worktreeId,
                1
            )
        );
        $this->journal->method('find')->willReturnOnConsecutiveCalls($pending, $complete);
        $this->checkouts->expects(self::never())->method('addCheckout');
        $this->events->expects(self::never())->method('trigger');
        $this->handler($this->writer())->handle(CommandMessage::create(new FinalizeCheckoutLink($request)));
    }

    /**
     * Exposes original pending state without leaking evidence, only for an exact consumed subject
     */
    public function testSafePendingView(): void
    {
        $pending = $this->pending();
        $this->journal->method('find')->willReturn($pending);
        $handler = new GetCheckoutLinkResultHandler($this->journal);
        $status = $handler->handle(QueryMessage::create(new GetCheckoutLinkResult($this->request)));
        self::assertSame(['operationId', 'result'], array_keys(get_object_vars($status)));
        self::assertSame($this->request->operationId, $status->operationId);
        self::assertNull($status->result);
        $this->expectException(CheckoutLinkConflict::class);
        $other = CheckoutLinkRequest::fromArray(array_replace($this->request->toArray(), [
            'actor_id' => UserId::generate()->toString()
        ]));
        $handler->handle(QueryMessage::create(new GetCheckoutLinkResult($other)));
    }

    /**
     * Rejects status reads before intent or without an original subject
     */
    #[DataProvider('statusRefusals')]
    public function testStatusRefused(bool $exists): void
    {
        $request = $this->request;
        $now = $this->clock->now();
        $proposal = new RetainedCheckoutLink($request, $now, $now->modify('+10 minutes'), '', false);
        $this->journal->method('find')->willReturn($exists ? $proposal : null);
        $handler = new GetCheckoutLinkResultHandler($this->journal);
        $this->expectException(CheckoutLinkConflict::class);
        $handler->handle(QueryMessage::create(new GetCheckoutLinkResult($request)));
    }

    /**
     * Supplies status refusal cases
     *
     * @return iterable<array{bool}>
     */
    public static function statusRefusals(): iterable
    {
        yield [false];
        yield [true];
    }

    /**
     * Rejects malformed dispatch without entering either capability
     */
    public function testWrongCommand(): void
    {
        self::assertSame(FinalizeCheckoutLink::class, FinalizeCheckoutLinkHandler::commandRegistration());
        $this->expectException(InvalidArgumentException::class);
        $this->handler($this->writer())->handle(CommandMessage::create(new LinkCheckout($this->request)));
    }

    /**
     * Rejects preview as a physical result query
     */
    public function testWrongQuery(): void
    {
        self::assertSame(GetCheckoutLinkResult::class, GetCheckoutLinkResultHandler::queryRegistration());
        $this->expectException(InvalidArgumentException::class);
        $request = $this->request;
        (new GetCheckoutLinkResultHandler($this->journal))->handle(QueryMessage::create(new PreviewCheckoutLink(
            $request->workspaceId,
            $request->projectId,
            $request->hostId,
            $request->rootLocator,
            $request->relativePath
        )));
    }

    /**
     * Makes B's transaction boundary observable separately from the Host callback
     */
    private function handler(CheckoutLinkWriterBoundary $writer): FinalizeCheckoutLinkHandler
    {
        $transactions = $this->createStub(TransactionalUnitOfWork::class);
        $transactions->method('commitTransactional')->willReturnCallback(function (callable $action): mixed {
            $this->transaction = true;
            try {
                return $action();
            } finally {
                $this->transaction = false;
            }
        });

        return new FinalizeCheckoutLinkHandler(
            $this->journal,
            $writer,
            $this->inspection,
            $this->checkouts,
            $this->worktrees,
            $this->audit,
            $transactions,
            $this->events,
            $this->clock
        );
    }

    /**
     * Supplies controlled readback without a real marker or native lock
     */
    private function writer(string $scenario = ''): CheckoutLinkWriterBoundary
    {
        $writer = $this->createStub(CheckoutLinkWriterBoundary::class);
        $writer->method('withReadback')->willReturnCallback(function (
            CheckoutLinkRequest $request,
            string $commonDirectory,
            Closure $finalize
        ) use ($scenario): void {
            self::assertFalse($this->transaction);
            self::assertEquals($this->request, $request);
            self::assertSame('/fixtures/project/.git', $commonDirectory);
            $this->writerExcluded = true;
            try {
                $common = match ($scenario) {
                    'missing_marker' => [],
                    'duplicate_marker' => [$this->marker, $this->marker],
                    'different_marker' => [$this->marker.' '],
                    default => [$this->marker]
                };
                $finalize(
                    $this->executorId,
                    $this->evidence(true, $scenario),
                    $common,
                    $scenario === 'worktree_override' ? [$this->marker] : []
                );
            } finally {
                $this->writerExcluded = false;
            }
        });

        return $writer;
    }

    /**
     * Constructs exact admitted evidence for the test operation
     */
    private function pending(int $generation = 1, ?CheckoutLinkOperationId $operationId = null): RetainedCheckoutLink
    {
        $original = $this->inspection->observeRequest($this->request);
        self::assertNotNull($original);
        $request = $this->request;

        return new RetainedCheckoutLink(
            $request,
            $original->issuedAt,
            $original->expiresAt,
            $original->canonical(),
            true,
            new CheckoutLinkReservation(
                $operationId ?? $request->operationId,
                $request->checkoutId,
                $request->worktreeId,
                '/fixtures/project/.git',
                '/fixtures/project',
                $generation,
                $this->marker
            )
        );
    }

    /**
     * Returns bounded evidence with a controlled physical drift when requested
     */
    private function evidence(bool $hasMarker, string $scenario = ''): CheckoutEvidence
    {
        return new CheckoutEvidence(
            'root:fixtures',
            '/fixtures',
            $scenario === 'changed_path' ? '/fixtures/other' : '/fixtures/project',
            '/fixtures/project/.git',
            '/fixtures/project/.git',
            $scenario === 'root_drift' ? 'other-root' : 'root-mount',
            'same-objects',
            $hasMarker,
            [],
            [],
            [],
            nativeWriteObservation: 'same-grant'
        );
    }
}
