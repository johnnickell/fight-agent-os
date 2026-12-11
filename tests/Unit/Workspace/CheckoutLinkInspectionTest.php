<?php

declare(strict_types=1);

namespace Tests\Unit\Workspace;

use App\Application\Workspace\Checkout\CheckoutLinkAudit;
use App\Application\Workspace\Checkout\CheckoutLinkConfirmation;
use App\Application\Workspace\Checkout\CheckoutObserver;
use App\Application\Workspace\Checkout\CommandHandler\LinkCheckoutHandler;
use App\Application\Workspace\Checkout\CommandHandler\RelinkCheckoutHandler;
use App\Application\Workspace\Checkout\InspectCheckoutLink;
use App\Application\Workspace\Checkout\QueryHandler\ExplainCheckoutMatchHandler;
use App\Application\Workspace\Checkout\QueryHandler\ListProjectCheckoutsHandler;
use App\Application\Workspace\Checkout\QueryHandler\PreviewCheckoutLinkHandler;
use App\Application\Workspace\Worktree\CommandHandler\DesignateWorktreeHandler;
use App\Domain\Workspace\Checkout\Checkout;
use App\Domain\Workspace\Checkout\CheckoutContinuity;
use App\Domain\Workspace\Checkout\CheckoutEvidence;
use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Checkout\CheckoutRepository;
use App\Domain\Workspace\Checkout\Command\LinkCheckout;
use App\Domain\Workspace\Checkout\Command\RelinkCheckout;
use App\Domain\Workspace\Checkout\Event\CheckoutLinked;
use App\Domain\Workspace\Checkout\Event\CheckoutRelinked;
use App\Domain\Workspace\Checkout\Query\ExplainCheckoutMatch;
use App\Domain\Workspace\Checkout\Query\ListProjectCheckouts;
use App\Domain\Workspace\Checkout\Query\PreviewCheckoutLink;
use App\Domain\Workspace\Host\Host;
use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Host\HostRepository;
use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\ProjectConflict;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Project\ProjectInputRejected;
use App\Domain\Workspace\Project\ProjectMetadata;
use App\Domain\Workspace\Project\ProjectRepository;
use App\Domain\Workspace\Project\ProjectSources;
use App\Domain\Workspace\Project\Query\GetProjectById;
use App\Domain\Workspace\Project\SourceDescriptor;
use App\Domain\Workspace\Workspace\WorkspaceId;
use App\Domain\Workspace\Worktree\Command\DesignateWorktree;
use App\Domain\Workspace\Worktree\Event\WorktreeDesignated;
use App\Domain\Workspace\Worktree\Event\WorktreeLinked;
use App\Domain\Workspace\Worktree\Worktree;
use App\Domain\Workspace\Worktree\WorktreeId;
use App\Domain\Workspace\Worktree\WorktreeRepository;
use ArrayObject;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Adapter\Messaging\Command\Sync\Routing\InMemoryCommandRouter;
use Fight\Common\Adapter\Messaging\Command\Sync\RoutingCommandBus;
use Fight\Common\Adapter\Messaging\Query\Routing\InMemoryQueryRouter;
use Fight\Common\Adapter\Messaging\Query\RoutingQueryBus;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Tests\Support\AccessClock;

/**
 * Exercises scoped first-link decisions with no filesystem or database mutation
 */
final class CheckoutLinkInspectionTest extends TestCase
{
    private const string ROOT = 'root:projects';

    private const string PATH = 'checkout';

    private const array REMOTE = [
        'name' => 'origin', 'kind' => 'url', 'locator' => 'git@github.com:Example/Project.git'
    ];

    private Project $project;

    private Host $host;

    private UserId $actorId;

    private DateTimeImmutable $now;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->now = new DateTimeImmutable('2026-12-01T13:00:00Z');
        $this->actorId = UserId::generate();
        $workspaceId = WorkspaceId::generate();
        $this->host = new Host(HostId::generate(), $workspaceId, $this->now);
        $this->project = Project::register(
            ProjectId::generate(),
            $workspaceId,
            new ProjectMetadata('Project', 'project'),
            new ProjectSources(SourceDescriptor::fromInput([
                'type' => 'github_repository_v1', 'locator' => 'https://github.com/example/project'
            ])),
            $this->actorId,
            $this->now
        );
    }

    /**
     * Returns safe root-relative evidence and does not create identity or confirmation authority
     */
    public function testPreviewProjectsOnlySafeFacts(): void
    {
        $observer = $this->createMock(CheckoutObserver::class);
        $observer->expects(self::once())->method('observe')->with($this->host->id, self::ROOT, self::PATH)
            ->willReturn(self::evidence([self::REMOTE]));
        $reader = new InspectCheckoutLink($this->projectRepository(), $this->hostRepository(), $observer);
        $query = new PreviewCheckoutLink(
            $this->host->workspaceId,
            $this->project->getId(),
            $this->host->id,
            self::ROOT,
            self::PATH
        );
        self::assertEquals($query, PreviewCheckoutLink::fromArray($query->toArray()));
        $view = new PreviewCheckoutLinkHandler($reader)->handle(QueryMessage::create($query));

        self::assertSame([
            'reason'                     => 'selected_project_source_match',
            'root'                       => self::ROOT,
            'worktree'                   => self::PATH,
            'commonDirectory'            => 'checkout/.git',
            'availableLinkedWorktrees'   => 1,
            'unavailableLinkedWorktrees' => 1,
            'headKind'                   => 'branch',
            'confirmation'               => null
        ], get_object_vars($view));
    }

    /**
     * Refuses an unrelated message without observing the filesystem
     */
    public function testPreviewHandlerRefusesUnrelatedQuery(): void
    {
        $observer = $this->createMock(CheckoutObserver::class);
        $observer->expects(self::never())->method('observe');
        $reader = new InspectCheckoutLink($this->projectRepository(), $this->hostRepository(), $observer);
        self::assertSame(PreviewCheckoutLink::class, PreviewCheckoutLinkHandler::queryRegistration());
        $this->expectException(InvalidArgumentException::class);
        new PreviewCheckoutLinkHandler($reader)->handle(QueryMessage::create(
            new GetProjectById($this->host->workspaceId, $this->project->getId())
        ));
    }

    /**
     * Keeps missing or wrong-scope registration from triggering any filesystem probe
     */
    public function testProjectMustExistInWorkspace(): void
    {
        $observer = $this->createMock(CheckoutObserver::class);
        $observer->expects(self::never())->method('observe');
        $projects = $this->createMock(ProjectRepository::class);
        $wrongScope = WorkspaceId::generate();
        $projects->expects(self::once())->method('getById')->with($wrongScope, $this->project->getId())
            ->willReturn(null);
        $reader = new InspectCheckoutLink($projects, $this->hostRepository(), $observer);

        $this->expectException(ResourceNotFound::class);
        $reader->preview($wrongScope, $this->project->getId(), $this->host->id, self::ROOT, self::PATH);
    }

    /**
     * Refuses a different Host, unapproved locator shape, and unsafe relative input before observation
     */
    public function testRefusesUnscopedInputsBeforeObservation(): void
    {
        $observer = $this->createMock(CheckoutObserver::class);
        $observer->expects(self::never())->method('observe');
        $reader = new InspectCheckoutLink($this->projectRepository(), $this->hostRepository(), $observer);
        $cases = [
            [HostId::generate(), self::ROOT, self::PATH, 'host_unavailable'],
            [$this->host->id, 'invalid-root', self::PATH, 'invalid_location'],
            [$this->host->id, self::ROOT, '../checkout', 'invalid_location'],
            [$this->host->id, self::ROOT, '/checkout', 'invalid_location'],
            [$this->host->id, self::ROOT, "check\\out", 'invalid_location'],
            [$this->host->id, self::ROOT, "\xff", 'invalid_location']
        ];
        foreach ($cases as [$hostId, $root, $path, $reason]) {
            $view = $reader->preview($this->host->workspaceId, $this->project->getId(), $hostId, $root, $path);
            self::assertSame($reason, $view->reason);
            self::assertNull($view->worktree);
        }
    }

    /**
     * Refuses and redacts unsupported remote observations, including a credential-bearing locator
     */
    #[DataProvider('unsafeRemotes')]
    public function testRefusesUnsafeSourceWithoutReturningIt(string $name, string $locator): void
    {
        $observer = $this->createStub(CheckoutObserver::class);
        $observer->method('observe')->willReturnCallback(static fn(): CheckoutEvidence => self::evidence([[
            'name' => $name, 'kind' => 'url', 'locator' => $locator
        ]]));
        $reader = new InspectCheckoutLink($this->projectRepository(), $this->hostRepository(), $observer);
        $view = $reader->preview(
            $this->host->workspaceId,
            $this->project->getId(),
            $this->host->id,
            self::ROOT,
            self::PATH
        );

        self::assertSame('unsupported_evidence', $view->reason);
        self::assertNull($view->root);
    }

    /**
     * Supplies unsafe remote names and locators
     *
     * @return array<string, array{string, string}>
     */
    public static function unsafeRemotes(): array
    {
        return [
            'credential-bearing locator' => ['private', 'https://synthetic-credential@example.test/project'],
            'unsafe name'                => ["private\n", 'https://example.test/project']
        ];
    }

    /**
     * Distinguishes unavailable observations, existing markers, no match and a competing active source claim
     */
    public function testDoesNotInferAuthority(): void
    {
        $otherRemote = ['name' => 'upstream', 'kind' => 'url', 'locator' => 'https://example.test/fork'];
        $cases = [
            [null, false, 'observation_unavailable'],
            [self::evidence(path: '/approved/other'), false, 'observation_unavailable'],
            [self::evidence([self::REMOTE], marker: true), false, 'existing_marker_requires_reconciliation'],
            [self::evidence(), false, 'no_approved_source_match'],
            [self::evidence([self::REMOTE, $otherRemote]), true, 'other_project_source_requires_resolution']
        ];
        foreach ($cases as [$evidence, $foreignClaim, $reason]) {
            $reader = $this->reader($evidence, $foreignClaim);
            $view = $reader->preview(
                $this->host->workspaceId,
                $this->project->getId(),
                $this->host->id,
                self::ROOT,
                self::PATH
            );
            self::assertSame($reason, $view->reason);
        }
    }

    /**
     * Rejects unsafe physical evidence rather than turning it into a first-link candidate
     *
     * @phpstan-param list<string> $otherPaths
     * @phpstan-param list<string> $unavailablePaths
     */
    #[DataProvider('invalidEvidence')]
    public function testFailsClosedOnInvalidEvidence(
        string $path,
        string $common,
        string $rootFact,
        array $otherPaths,
        array $unavailablePaths = []
    ): void {
        $this->expectException(ProjectInputRejected::class);
        new CheckoutEvidence(
            self::ROOT,
            '/approved',
            $path,
            $common,
            $common,
            $rootFact,
            'object facts',
            false,
            $otherPaths,
            $unavailablePaths,
            []
        );
    }

    /**
     * Supplies unsafe path, ambiguous worktree and missing root identity cases
     *
     * @return array<string, array{string, string, string, list<string>, 4?: list<string>}>
     */
    public static function invalidEvidence(): array
    {
        return [
            'neighbor root'   => ['/approved-other/checkout', '/approved/.git', 'mount facts', []],
            'traversal'       => ['/approved/checkout', '/approved/checkout/../.git', 'mount facts', []],
            'root drift'      => ['/approved/checkout', '/approved/checkout/.git', '', []],
            'duplicate'       => ['/approved/checkout', '/approved/.git', 'mount facts', ['/approved/checkout']],
            'invalid locator' => ['/approved/checkout', '/approved/.git', 'mount facts', [], ['relative']]
        ];
    }

    /**
     * Checks exact re-observation and refuses a different actor, remount, replacement or expiry
     */
    #[DataProvider('confirmationChanges')]
    public function testConfirmationBindsFreshEvidence(string $change): void
    {
        $clock = new AccessClock();
        $clock->time = $this->now;
        $proofs = new CheckoutLinkConfirmation($clock, str_repeat('a', 32));
        $continuity = self::continuity();
        $original = self::evidence([self::REMOTE], continuity: $continuity);
        $after = match ($change) {
            'remount' => self::evidence([self::REMOTE], rootObservation: 'another mount', continuity: $continuity),
            'marker' => self::evidence([self::REMOTE], marker: true, continuity: $continuity),
            'replacement' => self::evidence(
                [self::REMOTE],
                objectObservation: 'different objects',
                continuity: $continuity
            ),
            'source' => self::evidence([], continuity: $continuity),
            'unverified' => self::evidence([self::REMOTE]),
            default => $original
        };
        $observer = $this->createStub(CheckoutObserver::class);
        $observer->method('observe')->willReturnOnConsecutiveCalls($original, $after, $after);
        $checkouts = $this->createStub(CheckoutRepository::class);
        if ($change === 'common-claim') {
            $claim = new Checkout(
                CheckoutId::generate(),
                $this->host->workspaceId,
                $this->project->getId(),
                $this->host->id,
                $continuity->commonPath,
                str_repeat('e', 64)
            );
            $checkouts->method('at')->willReturn(null, $claim, $claim);
        } elseif ($change === 'common-observation') {
            $claim = new Checkout(
                CheckoutId::generate(),
                $this->host->workspaceId,
                ProjectId::generate(),
                $this->host->id,
                '/host/another/.git',
                $continuity->commonIdentity
            );
            $checkouts->method('observed')->willReturn(null, $claim, $claim);
        }
        $worktrees = $this->createStub(WorktreeRepository::class);
        if ($change === 'worktree-claim') {
            $claimant = WorktreeId::generate();
            $worktrees->method('locationClaimant')->willReturn(null, $claimant, $claimant);
        } elseif ($change === 'worktree-observation') {
            $shared = new Checkout(
                CheckoutId::generate(),
                $this->host->workspaceId,
                $this->project->getId(),
                $this->host->id,
                $continuity->commonPath,
                $continuity->commonIdentity
            );
            $checkouts->method('at')->willReturn($shared);
            $observed = WorktreeId::generate();
            $worktrees->method('observed')->willReturn(null, $observed, $observed);
        }
        $reader = new InspectCheckoutLink(
            $this->projectRepository(),
            $this->hostRepository(),
            $observer,
            $proofs,
            $checkouts,
            $worktrees
        );
        $proposal = $reader->preview(
            $this->host->workspaceId,
            $this->project->getId(),
            $this->host->id,
            self::ROOT,
            self::PATH,
            $this->actorId
        );
        self::assertIsString($proposal->confirmation);
        $actor = $change === 'actor' ? UserId::generate() : $this->actorId;
        if ($change === 'expiry') {
            $clock->time = $this->now->modify('+10 minutes');
        }
        $command = new LinkCheckout(
            $this->host->workspaceId,
            $this->project->getId(),
            $this->host->id,
            CheckoutId::generate(),
            WorktreeId::generate(),
            $actor,
            self::ROOT,
            self::PATH,
            $proposal->confirmation
        );
        self::assertEquals($command, LinkCheckout::fromArray($command->toArray()));
        if (in_array($change, ['common-claim', 'worktree-claim', 'common-observation', 'worktree-observation'], true)) {
            try {
                $reader->confirm($command);
                self::fail('Consent cannot grant an already claimed location or object.');
            } catch (ProjectConflict $conflict) {
                self::assertSame('physical_claim_conflict', $conflict->getReason());
            }
            $withClaim = $reader->preview(
                $this->host->workspaceId,
                $this->project->getId(),
                $this->host->id,
                self::ROOT,
                self::PATH,
                $this->actorId
            );
            self::assertSame('physical_claim_conflict', $withClaim->reason);
            self::assertNull($withClaim->confirmation);
            self::assertNull($withClaim->worktree);

            return;
        }
        if ($change !== 'same') {
            $this->expectException(ProjectConflict::class);
        }
        self::assertSame([$this->project, $this->host, $original], $reader->confirm($command));
    }

    /**
     * Supplies exact consent comparison scenarios
     *
     * @return iterable<array{string}>
     */
    public static function confirmationChanges(): iterable
    {
        $changes = [
            'same', 'actor', 'remount', 'replacement', 'marker', 'source', 'unverified', 'expiry',
            'common-claim', 'worktree-claim', 'common-observation', 'worktree-observation'
        ];
        foreach ($changes as $change) {
            yield $change => [$change];
        }
    }

    /**
     * Checks continuity independently of branch observations and rejects a replaced mount or Worktree
     */
    public function testWorktreeAvailabilityRequiresBothMountAndObject(): void
    {
        $continuity = self::continuity();
        $first = self::evidence([self::REMOTE], continuity: $continuity);
        $checkout = new Checkout(
            CheckoutId::generate(),
            $this->host->workspaceId,
            $this->project->getId(),
            $this->host->id,
            $continuity->commonPath,
            $continuity->commonIdentity
        );
        $worktree = new Worktree(
            WorktreeId::generate(),
            $checkout,
            self::ROOT,
            self::PATH,
            $continuity->worktreePath,
            $continuity->worktreeIdentity,
            $first->approvalIdentity
        );
        self::assertNotNull($this->reader($first)->available($worktree));
        $anotherMount = self::evidence([self::REMOTE], rootObservation: 'different mount', continuity: $continuity);
        self::assertNull($this->reader($anotherMount)->available($worktree));
        $replacement = new CheckoutContinuity(
            $continuity->commonPath,
            $continuity->worktreePath,
            $continuity->commonIdentity,
            str_repeat('d', 64)
        );
        self::assertNull($this->reader(self::evidence([self::REMOTE], continuity: $replacement))->available($worktree));
        self::assertNull($this->reader(null)->available($worktree));
        $checkout->requireMatches($this->project->getId(), $replacement);
        $this->expectException(ProjectConflict::class);
        $checkout->requireMatches(ProjectId::generate(), $replacement);
    }

    /**
     * Links and designates with audit inside the transaction and notification only afterwards
     */
    #[DataProvider('existingCheckoutCases')]
    public function testLinkThenDesignate(bool $existing): void
    {
        $clock = new AccessClock();
        $clock->time = $this->now;
        $facts = self::continuity();
        $evidence = self::evidence([self::REMOTE], continuity: $facts);
        $projects = $this->projectRepository();
        $observer = $this->createStub(CheckoutObserver::class);
        $observer->method('observe')->willReturn($evidence);
        $reader = new InspectCheckoutLink(
            $projects,
            $this->hostRepository(),
            $observer,
            new CheckoutLinkConfirmation($clock, str_repeat('a', 32))
        );
        $workspaceId = $this->host->workspaceId;
        $projectId = $this->project->getId();
        $hostId = $this->host->id;
        $checkoutId = CheckoutId::generate();
        $worktreeId = WorktreeId::generate();
        $saved = new Checkout(
            $checkoutId,
            $workspaceId,
            $projectId,
            $hostId,
            $facts->commonPath,
            $facts->commonIdentity
        );
        $checkout = new Checkout(
            $existing ? CheckoutId::generate() : $checkoutId,
            $workspaceId,
            $projectId,
            $hostId,
            $facts->commonPath,
            $facts->commonIdentity
        );
        $worktree = new Worktree(
            $worktreeId,
            $checkout,
            self::ROOT,
            self::PATH,
            $facts->worktreePath,
            $facts->worktreeIdentity,
            $evidence->approvalIdentity,
            directoryIdentity: $facts->directoryIdentity
        );
        $checkouts = $this->createMock(CheckoutRepository::class);
        $checkouts->expects(self::exactly(2))->method('advanceProjectRevision')->with($this->project);
        $checkouts->expects(self::once())->method('at')->with($hostId, $facts->commonPath)
            ->willReturn($existing ? $checkout : null);
        $checkouts->expects($existing ? self::never() : self::once())->method('add')->with($saved);
        $worktrees = $this->createMock(WorktreeRepository::class);
        $worktrees->expects(self::once())->method('add')->with($worktree);
        $worktrees->expects(self::once())->method('get')->with($projectId, $worktreeId)->willReturn($worktree);
        $worktrees->expects(self::once())->method('designate')->with($worktree);
        $worktrees->method('forProject')->with($projectId)->willReturn([$worktree]);
        $order = new ArrayObject();
        $uow = $this->createMock(TransactionalUnitOfWork::class);
        $uow->expects(self::exactly(2))->method('commitTransactional')->willReturnCallback(
            static function (callable $operation) use ($order): mixed {
                $order->append('begin');
                $result = $operation();
                $order->append('commit');

                return $result;
            }
        );
        $audit = $this->createMock(CheckoutLinkAudit::class);
        $audit->expects(self::once())->method('linked')->with($worktree, !$existing, $this->actorId, $this->now)
            ->willReturnCallback(static function () use ($order): void {
                $order->append('link audit');
            });
        $audit->expects(self::once())->method('designated')->with($worktree, $this->actorId, $this->now)
            ->willReturnCallback(static function () use ($order): void {
                $order->append('designation audit');
            });
        $events = $this->createMock(EventDispatcher::class);
        $expected = [new WorktreeLinked($checkout->id, $worktreeId), new WorktreeDesignated($projectId, $worktreeId)];
        if (!$existing) {
            array_unshift($expected, new CheckoutLinked($projectId, $checkoutId));
        }
        $events->expects(self::exactly(count($expected)))->method('trigger')->willReturnCallback(
            static function (CheckoutLinked|WorktreeLinked|WorktreeDesignated $event) use (&$expected, $order): void {
                $order->append($event::class);
                self::assertEquals(array_shift($expected), $event);
                self::assertEquals($event, $event::fromArray($event->toArray()));
            }
        );

        $preview = $reader->preview($workspaceId, $projectId, $hostId, self::ROOT, self::PATH, $this->actorId);
        self::assertNotNull($preview->confirmation);
        $link = new LinkCheckout(
            $workspaceId,
            $projectId,
            $hostId,
            $checkoutId,
            $worktreeId,
            $this->actorId,
            self::ROOT,
            self::PATH,
            $preview->confirmation
        );
        self::assertSame(LinkCheckout::class, LinkCheckoutHandler::commandRegistration());
        new LinkCheckoutHandler($reader, $checkouts, $worktrees, $audit, $uow, $events, $clock)
            ->handle(CommandMessage::create($link));
        $query = new ListProjectCheckouts($workspaceId, $projectId);
        self::assertEquals($query, ListProjectCheckouts::fromArray($query->toArray()));
        self::assertSame(ListProjectCheckouts::class, ListProjectCheckoutsHandler::queryRegistration());
        $handler = new ListProjectCheckoutsHandler($projects, $worktrees, $reader, $audit);
        $view = $handler->handle(QueryMessage::create($query));
        self::assertSame($checkout->id, $view->worktrees[0]->checkoutId);
        self::assertTrue($view->worktrees[0]->available);
        self::assertFalse($view->worktrees[0]->superseded);
        self::assertFalse($view->worktrees[0]->designated);
        $designate = new DesignateWorktree($workspaceId, $projectId, $worktreeId, $this->actorId, $view->revision);
        self::assertEquals($designate, DesignateWorktree::fromArray($designate->toArray()));
        self::assertSame(DesignateWorktree::class, DesignateWorktreeHandler::commandRegistration());
        new DesignateWorktreeHandler($projects, $reader, $checkouts, $worktrees, $audit, $uow, $events, $clock)
            ->handle(CommandMessage::create($designate));
        self::assertSame([
            'begin', 'link audit', 'commit', ...($existing ? [] : [CheckoutLinked::class]), WorktreeLinked::class,
            'begin', 'designation audit', 'commit', WorktreeDesignated::class
        ], $order->getArrayCopy());
    }

    /**
     * Exercises both a new Checkout and adding a distinct linked Worktree
     *
     * @return iterable<array{bool}>
     */
    public static function existingCheckoutCases(): iterable
    {
        yield 'new' => [false];
        yield 'same common directory' => [true];
    }

    /**
     * Refuses wrong messages, absent scope, stale revision or unavailable evidence before any write
     *
     * @phpstan-param class-string<\Throwable> $exception
     */
    #[DataProvider('refusedOperations')]
    public function testRefusesCheckoutOperation(string $operation, string $reason, string $exception): void
    {
        $clock = new AccessClock();
        $clock->time = $this->now;
        $workspaceId = $this->project->getWorkspaceId();
        $projectId = $this->project->getId();
        $worktreeId = WorktreeId::generate();
        $projects = $this->createStub(ProjectRepository::class);
        $projects->method('getById')->willReturnOnConsecutiveCalls(
            $reason === 'missing project' ? null : $this->project,
            $reason === 'unavailable' ? $this->project : null
        );
        $observer = $this->createStub(CheckoutObserver::class);
        $reader = new InspectCheckoutLink($projects, $this->hostRepository(), $observer);
        $checkouts = $this->createStub(CheckoutRepository::class);
        $worktrees = $this->createStub(WorktreeRepository::class);
        if ($reason === 'unavailable') {
            $facts = self::continuity();
            $checkout = new Checkout(
                CheckoutId::generate(),
                $workspaceId,
                $projectId,
                $this->host->id,
                $facts->commonPath,
                $facts->commonIdentity
            );
            $worktrees->method('get')->willReturn(new Worktree(
                $worktreeId,
                $checkout,
                self::ROOT,
                self::PATH,
                $facts->worktreePath,
                $facts->worktreeIdentity,
                str_repeat('a', 64)
            ));
        }
        $uow = $this->createMock(TransactionalUnitOfWork::class);
        $uow->expects(self::never())->method('commitTransactional');
        $audit = $this->createStub(CheckoutLinkAudit::class);
        $events = $this->createMock(EventDispatcher::class);
        $events->expects(self::never())->method('trigger');
        $link = new LinkCheckout(
            $workspaceId,
            $projectId,
            $this->host->id,
            CheckoutId::generate(),
            $worktreeId,
            $this->actorId,
            self::ROOT,
            self::PATH,
            'unused'
        );
        $designate = new DesignateWorktree(
            $workspaceId,
            $projectId,
            $worktreeId,
            $this->actorId,
            $reason === 'stale revision' ? 2 : 1
        );
        $query = new ListProjectCheckouts($workspaceId, $projectId);
        if ($reason === 'wrong message') {
            $query = new GetProjectById($workspaceId, $projectId);
        }
        $this->expectException($exception);
        if ($operation === 'list') {
            $handler = new ListProjectCheckoutsHandler($projects, $worktrees, $reader, $audit);
            $handler->handle(QueryMessage::create($query));
        } elseif ($operation === 'explain') {
            new ExplainCheckoutMatchHandler($reader)->handle(QueryMessage::create($query));
        } elseif ($operation === 'relink') {
            new RelinkCheckoutHandler($reader, $checkouts, $worktrees, $audit, $uow, $events, $clock)
                ->handle(CommandMessage::create($designate));
        } elseif ($operation === 'link') {
            new LinkCheckoutHandler($reader, $checkouts, $worktrees, $audit, $uow, $events, $clock)
                ->handle(CommandMessage::create($designate));
        } else {
            new DesignateWorktreeHandler($projects, $reader, $checkouts, $worktrees, $audit, $uow, $events, $clock)
                ->handle(CommandMessage::create($reason === 'wrong message' ? $link : $designate));
        }
    }

    /**
     * Supplies refusal cases for physical-link handlers
     *
     * @return iterable<array{string,string,class-string<\Throwable>}>
     */
    public static function refusedOperations(): iterable
    {
        foreach (['link', 'list', 'designate', 'explain', 'relink'] as $operation) {
            yield $operation.' wrong message' => [$operation, 'wrong message', InvalidArgumentException::class];
        }
        yield 'absent list scope' => ['list', 'missing project', ResourceNotFound::class];
        yield 'changed list scope' => ['list', 'changed project', ProjectConflict::class];
        yield 'absent designation scope' => ['designate', 'missing project', ResourceNotFound::class];
        yield 'stale designation revision' => ['designate', 'stale revision', ProjectConflict::class];
        yield 'absent Worktree' => ['designate', 'missing Worktree', ResourceNotFound::class];
        yield 'unavailable Worktree' => ['designate', 'unavailable', ProjectConflict::class];
    }

    /**
     * Refuses a malformed confirmation or matching observations without qualified guard facts
     */
    public function testUnusableConfirmation(): void
    {
        $clock = new AccessClock();
        $clock->time = $this->now;
        $evidence = self::evidence([self::REMOTE]);
        $preview = $this->reader($evidence)->preview(
            $this->project->getWorkspaceId(),
            $this->project->getId(),
            $this->host->id,
            self::ROOT,
            self::PATH,
            $this->actorId
        );
        self::assertSame('identity_unverified', $preview->reason);
        self::assertNull($preview->confirmation);
        $this->expectException(ProjectConflict::class);
        new CheckoutLinkConfirmation($clock, str_repeat('k', 32))->require(
            'malformed',
            $this->actorId,
            $this->project,
            $this->host,
            $evidence
        );
    }

    /**
     * Refuses a confirmation key that is too short
     */
    public function testShortSigningKey(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new CheckoutLinkConfirmation(new AccessClock(), 'short');
    }

    /**
     * Refuses a noncanonical locator or invalid comparison digest before constructing evidence
     */
    #[DataProvider('invalidContinuity')]
    public function testInvalidDirectoryObservations(string $path, string $digest): void
    {
        $this->expectException(ProjectInputRejected::class);
        new CheckoutContinuity($path, '/approved/worktree', $digest, str_repeat('a', 64));
    }

    /**
     * Supplies invalid private directory facts
     *
     * @return iterable<array{string,string}>
     */
    public static function invalidContinuity(): iterable
    {
        yield 'path' => ['relative', str_repeat('a', 64)];
        yield 'digest' => ['/approved/.git', 'invalid'];
    }

    /**
     * Explains independent source, physical claim and location outcomes with no writes
     */
    #[DataProvider('matchCases')]
    public function testMatchDecision(string $case, string $outcome, string $reason): void
    {
        $initial = self::continuity();
        $candidate = $initial;
        $path = self::PATH;
        $remotes = [self::REMOTE];
        $oldEvidence = self::evidence($remotes, continuity: $initial);
        $owner = $case === 'foreign-claim' ? ProjectId::generate() : $this->project->getId();
        $checkout = new Checkout(
            CheckoutId::generate(),
            $this->host->workspaceId,
            $owner,
            $case === 'wrong-host' ? HostId::generate() : $this->host->id,
            $initial->commonPath,
            $initial->commonIdentity,
            str_starts_with($case, 'superseded'),
            $case === 'remount-legacy-common' ? null : str_repeat('9', 64)
        );
        $old = new Worktree(
            WorktreeId::generate(),
            $checkout,
            self::ROOT,
            self::PATH,
            $initial->worktreePath,
            $initial->worktreeIdentity,
            $oldEvidence->approvalIdentity,
            directoryIdentity: $case === 'legacy-move' ? null : $initial->directoryIdentity
        );
        $target = null;
        $claim = null;
        $worktrees = match ($case) {
            'unique-source', 'missing', 'source-free', 'ambiguous', 'foreign-claim', 'unavailable', 'unverified' => [],
            default => [$old]
        };
        switch ($case) {
            case 'unknown-selection':
                $target = WorktreeId::generate();
                // Fall through to observe a distinct Worktree under the linked Checkout.
            case 'sibling':
            case 'sibling-worktree-claim':
                $path = 'sibling';
                $candidate = new CheckoutContinuity(
                    $initial->commonPath,
                    '/host/sibling',
                    $initial->commonIdentity,
                    str_repeat('d', 64)
                );
                $claim = $checkout;
                break;
            case 'wrong-selection':
                $target = WorktreeId::generate();
                break;
            case 'superseded-selected':
            case 'remount':
                $target = $old->id;
                $claim = $checkout;
                break;
            case 'remount-unselected':
                $claim = $checkout;
                break;
            case 'remount-legacy-common':
            case 'remount-missing-common':
            case 'remount-observation-conflict-common':
            case 'remount-verified-common':
                $candidate = new CheckoutContinuity(
                    $initial->commonPath,
                    $initial->worktreePath,
                    str_repeat('8', 64),
                    $initial->worktreeIdentity,
                    $initial->directoryIdentity,
                    $case === 'remount-missing-common' ? null : str_repeat('9', 64)
                );
                $target = $old->id;
                $claim = $checkout;
                break;
            case 'move-unselected':
            case 'foreign-observation':
            case 'superseded':
            case 'old-still-visible':
            case 'wrong-host':
            case 'stale-relink':
            case 'legacy-move':
            case 'different-directory':
            case 'changed-move-impact':
            case 'move-worktree-observation-conflict':
            case 'retained-claim-at-move-destination':
            case 'common-claim-after-preview':
            case 'worktree-claim-after-preview':
            case 'move':
                $path = 'moved';
                $candidate = new CheckoutContinuity(
                    '/host/moved/.git',
                    '/host/moved',
                    $initial->commonIdentity,
                    str_repeat('d', 64),
                    $case === 'different-directory' ? str_repeat('f', 64) : $initial->directoryIdentity
                );
                if (!in_array($case, ['move-unselected', 'foreign-observation', 'superseded'], true)) {
                    $target = $old->id;
                }
                if (in_array($case, ['retained-claim-at-move-destination', 'common-claim-after-preview'], true)) {
                    $claim = new Checkout(
                        CheckoutId::generate(),
                        $this->host->workspaceId,
                        $this->project->getId(),
                        $this->host->id,
                        $candidate->commonPath,
                        str_repeat('e', 64)
                    );
                    if ($case === 'retained-claim-at-move-destination') {
                        $worktrees[] = new Worktree(
                            WorktreeId::generate(),
                            $claim,
                            self::ROOT,
                            $path,
                            $candidate->worktreePath,
                            str_repeat('8', 64),
                            $oldEvidence->approvalIdentity
                        );
                    }
                }
                break;
            case 'retained':
            case 'replacement':
            case 'replacement-observation-conflict':
            case 'replacement-observation-after-preview':
            case 'changed-impact':
            case 'unverified-relink':
                $candidate = new CheckoutContinuity(
                    $initial->commonPath,
                    $initial->worktreePath,
                    $case === 'unverified-relink' ? $initial->commonIdentity : str_repeat('e', 64),
                    str_repeat('d', 64)
                );
                $target = $case === 'retained' ? null : $old->id;
                $claim = $checkout;
                break;
            case 'clone':
                $path = 'clone';
                $candidate = new CheckoutContinuity(
                    '/host/clone/.git',
                    '/host/clone',
                    str_repeat('e', 64),
                    str_repeat('d', 64)
                );
                break;
            case 'foreign-claim':
                $claim = $checkout;
                break;
            case 'source-free':
            case 'missing':
            case 'linked-missing':
                $remotes = [];
                $claim = $case === 'linked-missing' ? $checkout : null;
                break;
            case 'changed':
            case 'ambiguous':
                $remotes = [['name' => 'upstream', 'kind' => 'url', 'locator' => 'https://example.test/changed.git']];
                if ($case === 'ambiguous') {
                    $remotes[] = self::REMOTE;
                } else {
                    $claim = $checkout;
                }
                break;
        }
        if ($case === 'archived') {
            $this->project = $this->project->archive(1, false, $this->actorId, $this->now);
        } elseif (in_array($case, ['fork', 'source-free'], true)) {
            $sources = $case === 'fork' ? new ProjectSources(
                $this->project->getSources()->getPrimary(),
                [],
                SourceDescriptor::fromInput([
                    'type' => 'git_network_v1', 'locator' => 'https://example.test/upstream.git'
                ])
            ) : new ProjectSources();
            $this->project = Project::register(
                $this->project->getId(),
                $this->host->workspaceId,
                new ProjectMetadata($this->project->getDisplayName(), $this->project->getSlug()),
                $sources,
                $this->actorId,
                $this->now
            );
            if ($case === 'fork') {
                $remotes[] = ['name' => 'upstream', 'kind' => 'url', 'locator' => 'https://example.test/upstream.git'];
            }
        }
        $projects = $this->projectRepository($case === 'ambiguous');
        $projects->method('countActiveSourceOwners')->willReturn(2);
        $mount = str_starts_with($case, 'remount') ? 'new approved activation' : 'approved mount revision 1, readonly';
        $evidence = $case === 'unavailable' ? null : self::evidence(
            $remotes,
            marker: $case === 'marker',
            path: '/approved/'.$path,
            rootObservation: $mount,
            continuity: $case === 'unverified' ? null : $candidate,
            linked: str_ends_with($case, '-common')
        );
        $observer = $this->createMock(CheckoutObserver::class);
        $observer->expects($case === 'archived' ? self::never() : self::atLeastOnce())->method('observe')
            ->willReturnCallback(static fn($host, $root, $location): ?CheckoutEvidence =>
                $location === $path ? $evidence : ($case === 'old-still-visible' ? $oldEvidence : null));
        $checkouts = $this->createStub(CheckoutRepository::class);
        if ($case === 'common-claim-after-preview') {
            $checkouts->method('at')->willReturn(null, $claim);
        } else {
            $checkouts->method('at')->willReturn($claim);
        }
        if (in_array($case, ['move-unselected', 'superseded', 'foreign-observation'], true)) {
            $checkouts->method('observed')->willReturn($case !== 'foreign-observation' ? $checkout : new Checkout(
                CheckoutId::generate(),
                $this->host->workspaceId,
                ProjectId::generate(),
                $this->host->id,
                $initial->commonPath,
                $initial->commonIdentity
            ));
        }
        $otherCheckoutCases = [
            'replacement-observation-conflict', 'replacement-observation-after-preview',
            'remount-observation-conflict-common'
        ];
        if (in_array($case, $otherCheckoutCases, true)) {
            $other = new Checkout(
                CheckoutId::generate(),
                $this->host->workspaceId,
                ProjectId::generate(),
                $this->host->id,
                '/host/separate/.git',
                $candidate->commonIdentity
            );
            $checkouts->method('observed')->willReturn(
                $case === 'replacement-observation-after-preview' ? null : $other,
                $other
            );
        } elseif (in_array($case, ['move', 'remount'], true)) {
            $checkouts->method('observed')->willReturn($checkout);
        }
        $trees = $this->createStub(WorktreeRepository::class);
        if ($case === 'move-worktree-observation-conflict') {
            $trees->method('observed')->willReturn(WorktreeId::generate());
        } elseif (in_array($case, ['remount', 'remount-verified-common'], true)) {
            $trees->method('observed')->willReturn($old->id);
        }
        if ($case === 'worktree-claim-after-preview') {
            $trees->method('locationClaimant')->willReturn(null, WorktreeId::generate());
        } elseif ($case === 'sibling-worktree-claim') {
            $trees->method('locationClaimant')->willReturn(WorktreeId::generate());
        } elseif ($case === 'remount-unselected') {
            $trees->method('locationClaimant')->willReturn($old->id);
        }
        if (in_array($case, ['move', 'changed-impact', 'changed-move-impact'], true)) {
            $sibling = new Worktree(
                WorktreeId::generate(),
                $checkout,
                self::ROOT,
                'sibling',
                '/host/sibling',
                str_repeat('f', 64),
                $oldEvidence->approvalIdentity,
                designated: true
            );
            $withSibling = [...$worktrees, $sibling];
            if ($case === 'move') {
                $otherCheckout = new Checkout(
                    CheckoutId::generate(),
                    $this->host->workspaceId,
                    $this->project->getId(),
                    $this->host->id,
                    '/host/separate/.git',
                    str_repeat('e', 64)
                );
                $withSibling[] = new Worktree(
                    WorktreeId::generate(),
                    $otherCheckout,
                    self::ROOT,
                    'separate',
                    '/host/separate',
                    str_repeat('8', 64),
                    $oldEvidence->approvalIdentity
                );
            }
            $trees->method('forProject')->willReturn($case === 'move' ? $withSibling : $worktrees, $withSibling);
        } else {
            $trees->method('forProject')->willReturn($worktrees);
        }
        $trees->method('get')->willReturn($old);
        $clock = new AccessClock();
        $clock->time = $this->now;
        $reader = new InspectCheckoutLink(
            $projects,
            $this->hostRepository(),
            $observer,
            new CheckoutLinkConfirmation($clock, str_repeat('k', 32)),
            $checkouts,
            $trees
        );
        $query = new ExplainCheckoutMatch(
            $this->host->workspaceId,
            $this->project->getId(),
            $this->host->id,
            self::ROOT,
            $path,
            $this->actorId,
            $target
        );
        self::assertEquals($query, ExplainCheckoutMatch::fromArray($query->toArray()));
        if ($case === 'superseded') {
            self::assertNull($reader->available($old));
        }
        if ($case === 'unknown-selection') {
            $this->expectException(ResourceNotFound::class);
        }
        $queryRouter = new InMemoryQueryRouter();
        $queryRouter->registerHandler(
            ExplainCheckoutMatchHandler::queryRegistration(),
            new ExplainCheckoutMatchHandler($reader)
        );
        $view = new RoutingQueryBus($queryRouter)->fetch($query);
        self::assertSame($outcome, $view->outcome);
        self::assertSame($reason, $view->reason);
        if (in_array($case, ['foreign-claim', 'foreign-observation', 'marker'], true)) {
            self::assertNull($view->checkoutId);
            self::assertNull($view->worktreeId);
        }
        $conflictCases = [
            'retained-claim-at-move-destination', 'replacement-observation-conflict',
            'remount-observation-conflict-common', 'move-worktree-observation-conflict'
        ];
        if (in_array($case, $conflictCases, true)) {
            self::assertSame('inspect_registration', $view->nextAction);
            self::assertNull($view->checkoutId);
            self::assertNull($view->worktreeId);
            self::assertNull($view->candidatePath);
            self::assertSame([], $view->relinkImpact);
            self::assertSame([], $view->replacementImpact);
        }
        if ($case === 'move') {
            self::assertCount(2, $view->relinkImpact);
            self::assertSame($old->id, $view->relinkImpact[0]->worktreeId);
            self::assertSame('moved', $view->relinkImpact[0]->relativePath);
            self::assertSame('available', $view->relinkImpact[0]->availabilityAfter);
            self::assertFalse($view->relinkImpact[0]->designated);
            self::assertSame('sibling', $view->relinkImpact[1]->relativePath);
            self::assertSame('unverified', $view->relinkImpact[1]->availabilityAfter);
            self::assertTrue($view->relinkImpact[1]->designated);
        }
        $consentCases = [
            'move', 'replacement', 'remount', 'remount-verified-common', 'stale-relink',
            'changed-impact', 'changed-move-impact', 'common-claim-after-preview', 'worktree-claim-after-preview',
            'replacement-observation-after-preview'
        ];
        if (!in_array($case, $consentCases, true)) {
            self::assertNull($view->confirmation);

            return;
        }
        self::assertNotNull($view->confirmation);
        $command = new RelinkCheckout(
            $this->host->workspaceId,
            $this->project->getId(),
            $this->host->id,
            $old->id,
            $this->actorId,
            self::ROOT,
            $path,
            $view->confirmation,
            $case === 'stale-relink' ? $view->revision + 1 : $view->revision,
            CheckoutId::generate(),
            WorktreeId::generate()
        );
        self::assertEquals($command, RelinkCheckout::fromArray($command->toArray()));
        $order = new ArrayObject();
        $claimChanged = in_array($case, [
            'common-claim-after-preview', 'worktree-claim-after-preview', 'replacement-observation-after-preview'
        ], true);
        $stale = $claimChanged || in_array($case, ['stale-relink', 'changed-impact', 'changed-move-impact'], true);
        $uow = $this->createMock(TransactionalUnitOfWork::class);
        $uow->expects($stale ? self::never() : self::once())->method('commitTransactional')->willReturnCallback(
            static function (callable $effect) use ($order): void {
                $effect();
                $order->append('commit');
            }
        );
        $events = $this->createMock(EventDispatcher::class);
        $expected = new CheckoutRelinked(
            $this->project->getId(),
            $case === 'replacement' ? $command->replacementCheckoutId : $old->checkout->id
        );
        $events->expects($stale ? self::never() : self::once())->method('trigger')->willReturnCallback(
            static function (CheckoutRelinked $event) use ($order, $expected): void {
                self::assertEquals($expected, $event);
                self::assertEquals($expected, CheckoutRelinked::fromArray($event->toArray()));
                self::assertSame(['commit'], $order->getArrayCopy());
            }
        );
        if ($stale) {
            $this->expectException(ProjectConflict::class);
        }
        $handler = new RelinkCheckoutHandler(
            $reader,
            $checkouts,
            $trees,
            $this->createStub(CheckoutLinkAudit::class),
            $uow,
            $events,
            $clock
        );
        $commandRouter = new InMemoryCommandRouter();
        $commandRouter->registerHandler($handler::commandRegistration(), $handler);
        try {
            new RoutingCommandBus($commandRouter)->execute($command);
        } catch (ProjectConflict $conflict) {
            if ($claimChanged) {
                self::assertSame('physical_claim_conflict', $conflict->getReason());
            }
            throw $conflict;
        }
    }

    /**
     * Supplies decisions that differ by one observed reason rather than directory or branch similarity
     *
     * @return iterable<array{string,string,string}>
     */
    public static function matchCases(): iterable
    {
        yield ['unique-source', 'confirmation_required', 'unique_approved_source'];
        yield ['missing', 'confirmation_required', 'source_missing'];
        yield ['linked-missing', 'confirmation_required', 'linked_source_missing'];
        yield ['changed', 'confirmation_required', 'linked_source_changed_or_conflicting'];
        yield ['ambiguous', 'confirmation_required', 'multiple_active_source_matches'];
        yield ['unavailable', 'refused', 'observation_unavailable'];
        yield ['unverified', 'refused', 'identity_unverified'];
        yield ['marker', 'refused', 'existing_marker_requires_reconciliation'];
        yield ['foreign-claim', 'refused', 'physical_claim_conflict'];
        yield ['foreign-observation', 'refused', 'physical_claim_conflict'];
        yield ['existing', 'automatic', 'existing_link_matches'];
        yield ['sibling', 'automatic', 'shared_common_directory'];
        yield ['sibling-worktree-claim', 'refused', 'physical_claim_conflict'];
        yield ['clone', 'confirmation_required', 'separate_checkout_candidate'];
        yield ['move', 'confirmation_required', 'moved_link'];
        yield 'retained same-Project claim' => [
            'retained-claim-at-move-destination', 'refused', 'physical_claim_conflict'
        ];
        yield ['legacy-move', 'refused', 'relink_identity_unverified'];
        yield ['different-directory', 'refused', 'relink_identity_unverified'];
        yield ['retained', 'confirmation_required', 'retained_location_needs_reconciliation'];
        yield ['replacement', 'confirmation_required', 'replacement_checkout_candidate'];
        yield ['replacement-observation-conflict', 'refused', 'physical_claim_conflict'];
        yield ['replacement-observation-after-preview', 'confirmation_required', 'replacement_checkout_candidate'];
        yield ['remount-observation-conflict-common', 'refused', 'physical_claim_conflict'];
        yield ['move-worktree-observation-conflict', 'refused', 'physical_claim_conflict'];
        yield ['changed-impact', 'confirmation_required', 'replacement_checkout_candidate'];
        yield ['changed-move-impact', 'confirmation_required', 'moved_link'];
        yield ['unverified-relink', 'refused', 'relink_identity_unverified'];
        yield ['wrong-selection', 'refused', 'worktree_already_linked'];
        yield ['unknown-selection', 'refused', ''];
        yield ['remount', 'confirmation_required', 'mount_reconfirmation_required'];
        yield ['remount-verified-common', 'confirmation_required', 'mount_reconfirmation_required'];
        yield ['remount-legacy-common', 'refused', 'relink_identity_unverified'];
        yield ['remount-missing-common', 'refused', 'relink_identity_unverified'];
        yield ['remount-unselected', 'confirmation_required', 'existing_worktree_needs_reconciliation'];
        yield ['move-unselected', 'confirmation_required', 'existing_checkout_observed_at_new_location'];
        yield ['old-still-visible', 'refused', 'relink_identity_unverified'];
        yield ['wrong-host', 'refused', 'relink_identity_unverified'];
        yield ['stale-relink', 'confirmation_required', 'moved_link'];
        yield ['common-claim-after-preview', 'confirmation_required', 'moved_link'];
        yield ['worktree-claim-after-preview', 'confirmation_required', 'moved_link'];
        yield ['superseded', 'refused', 'checkout_superseded'];
        yield ['superseded-selected', 'refused', 'relink_identity_unverified'];
        yield ['source-free', 'confirmation_required', 'source_missing_explicit_selection'];
        yield ['fork', 'confirmation_required', 'fork_upstream_requires_resolution'];
        yield ['archived', 'refused', 'project_archived'];
    }

    /**
     * Supplies approved object identities without trusting paths as identity
     */
    private static function continuity(): CheckoutContinuity
    {
        return new CheckoutContinuity(
            '/host/checkout/.git',
            '/host/checkout',
            str_repeat('b', 64),
            str_repeat('c', 64),
            str_repeat('a', 64)
        );
    }

    /**
     * Supplies a scoped Project repository with unexpected writes forbidden
     */
    private function projectRepository(bool $foreignClaim = false): ProjectRepository&MockObject
    {
        $repository = $this->createMock(ProjectRepository::class);
        $repository->expects(self::never())->method('add');
        $repository->method('getById')->with($this->host->workspaceId, $this->project->getId())
            ->willReturn($this->project);
        $repository->method('hasActiveSource')->with($this->host->workspaceId)->willReturn($foreignClaim);

        return $repository;
    }

    /**
     * Supplies only the enrolled Host and forbids creation from inspection
     */
    private function hostRepository(): HostRepository
    {
        $repository = $this->createMock(HostRepository::class);
        $repository->expects(self::never())->method('addInitial');
        $repository->method('findInitial')->willReturn($this->host);

        return $repository;
    }

    /**
     * Composes the read concern with a deterministic observation
     */
    private function reader(?CheckoutEvidence $evidence, bool $foreignClaim = false): InspectCheckoutLink
    {
        $observer = $this->createStub(CheckoutObserver::class);
        $observer->method('observe')->willReturn($evidence);

        return new InspectCheckoutLink($this->projectRepository($foreignClaim), $this->hostRepository(), $observer);
    }

    /**
     * Supplies physical facts without opening any path or raw Git configuration
     *
     * @phpstan-param list<array{name: string, kind: 'url'|'pushurl', locator: string}> $remotes
     */
    private static function evidence(
        array $remotes = [],
        bool $marker = false,
        string $path = '/approved/checkout',
        string $rootObservation = 'approved mount revision 1, readonly',
        string $objectObservation = 'observed objects and owners',
        ?CheckoutContinuity $continuity = null,
        bool $linked = false
    ): CheckoutEvidence {
        return new CheckoutEvidence(
            self::ROOT,
            '/approved',
            $path,
            '/approved/checkout/.git',
            $linked ? '/approved/checkout/.git/worktrees/fixture' : '/approved/checkout/.git',
            $rootObservation,
            $objectObservation,
            $marker,
            ['/approved/linked'],
            ['/not-opened/linked'],
            $remotes,
            'branch',
            $continuity
        );
    }
}
