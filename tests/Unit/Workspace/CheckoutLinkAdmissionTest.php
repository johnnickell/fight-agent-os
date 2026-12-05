<?php

declare(strict_types=1);

namespace Tests\Unit\Workspace;

use App\Application\Workspace\Checkout\CheckoutLinkIntentAudit;
use App\Application\Workspace\Checkout\CheckoutObserver;
use App\Application\Workspace\Checkout\CommandHandler\ConfirmCheckoutLinkHandler;
use App\Application\Workspace\Checkout\CommandHandler\LinkCheckoutHandler;
use App\Application\Workspace\Checkout\CommandHandler\PrepareCheckoutLinkHandler;
use App\Application\Workspace\Checkout\InspectCheckoutLink;
use App\Application\Workspace\Checkout\QueryHandler\GetCheckoutLinkConfirmationHandler;
use App\Application\Workspace\Checkout\ReadCheckoutLinkConfirmation;
use App\Domain\Workspace\Checkout\CheckoutEvidence;
use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Checkout\CheckoutLinkConfirmationSubject;
use App\Domain\Workspace\Checkout\CheckoutLinkConflict;
use App\Domain\Workspace\Checkout\CheckoutLinkJournal;
use App\Domain\Workspace\Checkout\CheckoutLinkMarker;
use App\Domain\Workspace\Checkout\CheckoutLinkOperationId;
use App\Domain\Workspace\Checkout\CheckoutLinkProposalId;
use App\Domain\Workspace\Checkout\CheckoutLinkRequest;
use App\Domain\Workspace\Checkout\Command\ConfirmCheckoutLink;
use App\Domain\Workspace\Checkout\Command\LinkCheckout;
use App\Domain\Workspace\Checkout\Command\PrepareCheckoutLink;
use App\Domain\Workspace\Checkout\FirstLinkConfirmation;
use App\Domain\Workspace\Checkout\NativeCheckoutObservation;
use App\Domain\Workspace\Checkout\Query\GetCheckoutLinkConfirmation;
use App\Domain\Workspace\Checkout\Query\GetCheckoutLinkResult;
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
use App\Domain\Workspace\Worktree\WorktreeId;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Tests\Support\AccessClock;

/**
 * Class CheckoutLinkAdmissionTest
 *
 * Exercises exact binding, drift and retry decisions independently of persistence
 */
final class CheckoutLinkAdmissionTest extends TestCase
{
    private CheckoutLinkRequest $request;
    private InspectCheckoutLink $inspection;
    private CheckoutLinkJournal&MockObject $journal;
    private CheckoutLinkIntentAudit&MockObject $audit;
    private AccessClock $clock;
    private PrepareCheckoutLinkHandler $preparation;
    private LinkCheckoutHandler $link;
    private ConfirmCheckoutLinkHandler $confirm;
    private GetCheckoutLinkConfirmationHandler $read;
    private Host $host;
    private bool $transaction = false;
    private ?string $nativeWrite = 'native-observation';
    private string $rootFact = 'mount-1';

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->clock = new AccessClock(new DateTimeImmutable('2026-12-04T12:00:00.123456Z'));
        $this->request = new CheckoutLinkRequest(
            WorkspaceId::generate(),
            ProjectId::generate(),
            HostId::generate(),
            UserId::generate(),
            'root:fixtures',
            'project',
            'fixture-key',
            CheckoutLinkProposalId::generate(),
            CheckoutLinkOperationId::generate(),
            CheckoutId::generate(),
            WorktreeId::generate(),
            $this->clock->now()
        );
        $this->host = new Host($this->request->hostId, $this->request->workspaceId, $this->clock->now());
        $projects = $this->createStub(ProjectRepository::class);
        $projects->method('getById')->willReturn(Project::register(
            $this->request->projectId,
            $this->request->workspaceId,
            new ProjectMetadata('Project', 'project'),
            new ProjectSources(),
            $this->request->actorId,
            $this->clock->now()
        ));
        $hosts = $this->createStub(HostRepository::class);
        $hosts->method('findInitial')->willReturnCallback(fn(): Host => $this->host);
        $observer = $this->createStub(CheckoutObserver::class);
        $observer->method('observe')->willReturnCallback(function (): CheckoutEvidence {
            self::assertFalse($this->transaction);

            return new CheckoutEvidence(
                'root:fixtures',
                '/approved',
                '/approved/project',
                '/approved/project/.git',
                '/approved/project/.git',
                $this->rootFact,
                'object-v1',
                false,
                [],
                [],
                [],
                nativeWriteObservation: $this->nativeWrite
            );
        });
        $this->inspection = new InspectCheckoutLink($projects, $hosts, $observer);
        $this->journal = $this->createMock(CheckoutLinkJournal::class);
        $this->audit = $this->createMock(CheckoutLinkIntentAudit::class);
        $unitOfWork = $this->createStub(TransactionalUnitOfWork::class);
        $unitOfWork->method('commitTransactional')->willReturnCallback(function (callable $action): mixed {
            $this->transaction = true;
            try {
                return $action();
            } finally {
                $this->transaction = false;
            }
        });
        $this->preparation = new PrepareCheckoutLinkHandler(
            $this->inspection,
            $this->journal,
            $unitOfWork,
            $this->clock
        );
        $this->link = new LinkCheckoutHandler(
            $this->inspection,
            $this->journal,
            $this->audit,
            $unitOfWork,
            $this->clock
        );
        $nativeConfirmation = new ReadCheckoutLinkConfirmation($this->inspection);
        $this->confirm = new ConfirmCheckoutLinkHandler($this->journal, $nativeConfirmation, $unitOfWork, $this->clock);
        $this->read = new GetCheckoutLinkConfirmationHandler($this->journal, $nativeConfirmation, $this->clock);
    }

    /**
     * Saves exact evidence once, does not renew it, and never admits intent in preparation
     */
    public function testPrepareAndRetry(): void
    {
        $proposal = $this->retained();
        $this->journal->method('find')->willReturnOnConsecutiveCalls(null, $proposal);
        $this->journal->expects(self::exactly(2))->method('lockSubjects')->with($this->request);
        $this->journal->expects(self::once())->method('addProposal')->willReturnCallback(function (
            CheckoutLinkRequest $request,
            FirstLinkConfirmation $observed
        ) use ($proposal): void {
            self::assertTrue($this->transaction);
            self::assertSame($this->request, $request);
            self::assertTrue($proposal->accepts($observed, $this->clock->now()));
        });
        $this->journal->expects(self::never())->method('addIntent');
        $message = new PrepareCheckoutLink($this->request);
        self::assertSame($message->toArray(), PrepareCheckoutLink::fromArray($message->toArray())->toArray());
        $this->preparation->handle(CommandMessage::create($message));
        $this->clock->time = $this->clock->time->modify('+9 minutes');
        $this->preparation->handle(CommandMessage::create($message));
    }

    /**
     * Admits only an explicitly confirmed, freshly observed request and audits it in the same transaction
     */
    public function testAdmitAndRetry(): void
    {
        $proposal = $this->retained();
        $pending = $this->retained(true);
        $this->journal->method('find')->willReturnOnConsecutiveCalls(
            $proposal,
            $proposal,
            $pending,
            $proposal,
            $pending
        );
        $this->journal->expects(self::exactly(2))->method('lockSubjects')->with($this->request);
        $this->journal->expects(self::once())->method('addIntent')->willReturnCallback(function (
            CheckoutLinkRequest $request,
            CheckoutEvidence $evidence,
            CheckoutLinkMarker $marker
        ): void {
            self::assertTrue($this->transaction);
            self::assertSame($this->request, $request);
            self::assertSame('/approved/project/.git', $evidence->canonicalCommonDirectory);
            self::assertStringContainsString($request->operationId->toString(), $marker->value());
        });
        $this->audit->expects(self::once())->method('recordIntentAudit')->willReturnCallback(function (): void {
            self::assertTrue($this->transaction);
        });
        $message = new LinkCheckout($this->request);
        self::assertSame($message->toArray(), LinkCheckout::fromArray($message->toArray())->toArray());
        for ($i = 0; $i < 3; ++$i) {
            $this->link->handle(CommandMessage::create($message));
        }
    }

    /**
     * Denies drift, changed identity, late confirmation and a member revision changed after observation
     */
    #[DataProvider('refusals')]
    public function testLinkRefusal(string $change): void
    {
        $proposal = $this->retained();
        $request = $this->request;
        if ($change === 'changed request') {
            $request = CheckoutLinkRequest::fromArray(array_replace($request->toArray(), [
                'operation_id' => CheckoutLinkOperationId::generate()->toString()
            ]));
        }
        if ($change === 'changed mount') {
            $this->rootFact = 'mount-2';
        }
        if ($change === 'read only') {
            $this->nativeWrite = null;
        }
        if ($change === 'expired') {
            $this->clock->time = $proposal->expiresAt;
        }
        $this->journal->method('find')->willReturnOnConsecutiveCalls(
            $proposal,
            $change === 'missing' ? null : $proposal
        );
        if ($change === 'host revision') {
            $this->journal->method('lockSubjects')->willReturnCallback(function (): void {
                $this->host = new Host($this->host->id, $this->host->workspaceId, $this->host->enrolledAt, 2);
            });
        }
        $this->journal->expects(self::never())->method('addIntent');
        $this->audit->expects(self::never())->method('recordIntentAudit');
        $this->expectException(CheckoutLinkConflict::class);
        $this->link->handle(CommandMessage::create(new LinkCheckout($request)));
    }

    /**
     * Supplies changes that may not consume a confirmation
     *
     * @return iterable<array{string}>
     */
    public static function refusals(): iterable
    {
        foreach (['changed request', 'changed mount', 'read only', 'expired', 'missing', 'host revision'] as $change) {
            yield $change => [$change];
        }
    }

    /**
     * Does not recreate an expired or stale confirmation even after pruning
     */
    #[DataProvider('preparationRefusals')]
    public function testPreparationRefusal(string $change): void
    {
        $proposal = $this->retained();
        if ($change === 'expired') {
            $this->clock->time = $proposal->expiresAt;
        } elseif ($change === 'read only') {
            $this->nativeWrite = null;
        } else {
            $this->rootFact = 'mount-2';
        }
        $this->journal->method('find')->willReturn($change === 'changed' ? $proposal : null);
        $this->journal->expects(self::never())->method('addProposal');
        $this->expectException(CheckoutLinkConflict::class);
        $this->preparation->handle(CommandMessage::create(new PrepareCheckoutLink($this->request)));
    }

    /**
     * Supplies preparation refusals
     *
     * @return iterable<array{string}>
     */
    public static function preparationRefusals(): iterable
    {
        yield ['expired'];
        yield ['read only'];
        yield ['changed'];
    }

    /**
     * Records exact human consent once under the fence and leaves physical admission untouched
     */
    public function testNativeConfirmation(): void
    {
        [$subject, $proposal] = $this->nativeProposal();
        $this->journal->method('findNativeProposal')->with($subject)->willReturn($proposal);
        $this->journal->expects(self::once())->method('lockSubjects')->with($proposal->request);
        $this->journal->expects(self::once())->method('recordConfirmation')->willReturnCallback(function (
            CheckoutLinkProposalId $id,
            DateTimeImmutable $now
        ) use ($proposal): void {
            self::assertTrue($this->transaction);
            self::assertSame($proposal->request->proposalId, $id);
            self::assertSame($this->clock->now(), $now);
        });
        $this->journal->expects(self::never())->method('addIntent');
        $query = new GetCheckoutLinkConfirmation($subject);
        self::assertSame($query->toArray(), GetCheckoutLinkConfirmation::fromArray($query->toArray())->toArray());
        $view = $this->read->handle(QueryMessage::create($query));
        self::assertSame('project/.git', $view->commonDirectory);
        self::assertNull($view->confirmedAt);
        $command = new ConfirmCheckoutLink($subject, $view->fingerprint);
        self::assertSame($command->toArray(), ConfirmCheckoutLink::fromArray($command->toArray())->toArray());
        $this->confirm->handle(CommandMessage::create($command));
        $this->expectException(CheckoutLinkConflict::class);
        $this->link->handle(CommandMessage::create(new LinkCheckout($proposal->request)));
    }

    /**
     * Rejects stale or substituted consent without admitting a physical operation
     */
    #[DataProvider('confirmationRefusals')]
    public function testNativeConfirmationRefusesChange(string $change): void
    {
        [$subject, $proposal] = $this->nativeProposal();
        $this->journal->method('findNativeProposal')->willReturnOnConsecutiveCalls(
            $proposal,
            $change === 'removed' ? null : $proposal
        );
        $this->journal->expects(self::never())->method('recordConfirmation');
        if ($change === 'host drift') {
            $this->journal->method('lockSubjects')->willReturnCallback(function (): void {
                $this->host = new Host($this->host->id, $this->host->workspaceId, $this->host->enrolledAt, 2);
            });
        }
        if ($change === 'expiry') {
            $this->clock->time = $proposal->expiresAt;
        }
        $this->expectException(CheckoutLinkConflict::class);
        $this->confirm->handle(CommandMessage::create(new ConfirmCheckoutLink(
            $subject,
            $change === 'substituted' ? str_repeat('0', 64) : $proposal->fingerprint()
        )));
    }

    /**
     * Lists material drift between preview and approval
     *
     * @return iterable<array{string}>
     */
    public static function confirmationRefusals(): iterable
    {
        yield ['removed'];
        yield ['host drift'];
        yield ['expiry'];
        yield ['substituted'];
    }

    /**
     * Rejects malformed, escaping, or credential-bearing native evidence before retention
     */
    #[DataProvider('unusableObservations')]
    public function testUnusableNativeObservation(int $index, mixed $value): void
    {
        $this->expectException(CheckoutLinkConflict::class);
        NativeCheckoutObservation::decode('root:fixtures', array_replace(self::nativeFacts(), [$index => $value]));
    }

    /**
     * Lists malformed Git facts an executor proof cannot make acceptable
     *
     * @return iterable<string, array{int, mixed}>
     */
    public static function unusableObservations(): iterable
    {
        yield 'grant' => [0, 'bad'];
        yield 'remote map' => [12, ['name' => 'origin']];
        yield 'incomplete remote' => [12, [['origin']]];
        yield 'unsupported remote kind' => [12, [['origin', 'clone', 'https://example.test/repo']]];
        yield 'credential-bearing remote' => [12, [['origin', 'url', 'https://user:secret@example.test/repo']]];
        yield 'linked worktree outside root' => [10, ['/outside/worktree']];
        yield 'malformed path list' => [10, 'not-a-list'];
        yield 'non-string path' => [11, [42]];
    }

    /**
     * Rejects incomplete observation frames
     */
    public function testIncompleteNativeObservation(): void
    {
        $this->expectException(CheckoutLinkConflict::class);
        NativeCheckoutObservation::decode('root:fixtures', []);
    }

    /**
     * Reports the registered message subjects and rejects an unexpected command
     */
    public function testNativeConfirmationWrongCommand(): void
    {
        self::assertSame(ConfirmCheckoutLink::class, ConfirmCheckoutLinkHandler::commandRegistration());
        self::assertSame(GetCheckoutLinkConfirmation::class, GetCheckoutLinkConfirmationHandler::queryRegistration());
        $this->expectException(InvalidArgumentException::class);
        $this->confirm->handle(CommandMessage::create(new LinkCheckout($this->request)));
    }

    /**
     * Rejects an unexpected query without trying to open a proposal
     */
    public function testNativeConfirmationWrongQuery(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->read->handle(QueryMessage::create(new GetCheckoutLinkResult($this->request)));
    }

    /**
     * Builds a retained proposal from signed-evidence-shaped fixture data without opening Git
     *
     * @return array{CheckoutLinkConfirmationSubject, RetainedCheckoutLink}
     */
    private function nativeProposal(): array
    {
        $request = CheckoutLinkRequest::fromArray($this->request->toArray() + ['native' => self::nativeFacts()]);
        $binding = $this->inspection->observeRequest($request);
        self::assertNotNull($binding);

        return [new CheckoutLinkConfirmationSubject(
            $request->workspaceId,
            $request->projectId,
            $request->actorId,
            $request->operationId
        ), new RetainedCheckoutLink($request, $binding->issuedAt, $binding->expiresAt, $binding->canonical(), false)];
    }

    /**
     * Supplies bounded private Git facts that the fixture observer attests
     *
     * @return list<mixed>
     */
    private static function nativeFacts(): array
    {
        return [str_repeat('a', 32), str_repeat('b', 32), '/approved', [1, 2, 3], '/approved/project',
            '/approved/project/.git', '/approved/project/.git', str_repeat('c', 64), str_repeat('d', 64),
            'branch', ['/approved/linked'], [], [['origin', 'url', 'https://example.test/project']]];
    }

    /**
     * Rejects wrong command types at the registered handler boundary
     */
    #[DataProvider('wrongCommands')]
    public function testWrongCommand(bool $isLink): void
    {
        self::assertSame(PrepareCheckoutLink::class, PrepareCheckoutLinkHandler::commandRegistration());
        self::assertSame(LinkCheckout::class, LinkCheckoutHandler::commandRegistration());
        $this->expectException(InvalidArgumentException::class);
        if ($isLink) {
            $this->link->handle(CommandMessage::create(new PrepareCheckoutLink($this->request)));
        } else {
            $this->preparation->handle(CommandMessage::create(new LinkCheckout($this->request)));
        }
    }

    /**
     * Supplies both command directions
     *
     * @return iterable<array{bool}>
     */
    public static function wrongCommands(): iterable
    {
        yield [true];
        yield [false];
    }

    /**
     * Refuses keys that cannot round-trip as exact bounded identities
     */
    public function testInvalidKey(): void
    {
        $this->expectException(CheckoutLinkConflict::class);
        CheckoutLinkRequest::fromArray(array_replace($this->request->toArray(), [
            'idempotency_key' => 'key with spaces'
        ]));
    }

    /**
     * Builds one matching private proposal from trusted fixture evidence
     */
    private function retained(bool $pending = false): RetainedCheckoutLink
    {
        $observed = $this->inspection->observeRequest($this->request);
        self::assertNotNull($observed);

        return new RetainedCheckoutLink(
            $this->request,
            $observed->issuedAt,
            $observed->expiresAt,
            $observed->canonical(),
            $pending
        );
    }
}
