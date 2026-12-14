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
use App\Application\Workspace\Checkout\View\CheckoutMatchView;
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
use Fight\Common\Domain\Messaging\Event\CommandFailedEvent;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\AccessClock;
use Throwable;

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
        $observer->expects(self::once())->method('observe')->with($this->host->getId(), self::ROOT, self::PATH)
            ->willReturn(self::evidence([self::REMOTE]));
        $previewHandler = $this->previewHandler($observer);
        $query = new PreviewCheckoutLink(
            $this->host->getWorkspaceId(),
            $this->project->getId(),
            $this->host->getId(),
            self::ROOT,
            self::PATH
        );
        self::assertEquals($query, PreviewCheckoutLink::fromArray($query->toArray()));
        $view = $previewHandler->handle(QueryMessage::create($query));

        self::assertSame([
            'reason'                     => 'selected_project_source_match',
            'root'                       => self::ROOT,
            'worktree'                   => self::PATH,
            'commonDirectory'            => 'checkout/.git',
            'availableLinkedWorktrees'   => 1,
            'unavailableLinkedWorktrees' => 1,
            'headKind'                   => 'branch',
            'confirmation'               => null
         ], [
            'reason'                     => $view->getReason(),
            'root'                       => $view->getRoot(),
            'worktree'                   => $view->getWorktree(),
            'commonDirectory'            => $view->getCommonDirectory(),
            'availableLinkedWorktrees'   => $view->getAvailableLinkedWorktrees(),
            'unavailableLinkedWorktrees' => $view->getUnavailableLinkedWorktrees(),
            'headKind'                   => $view->getHeadKind(),
            'confirmation'               => $view->getConfirmation()
        ]);
    }

    /**
     * Refuses an unrelated message without observing the filesystem
     */
    public function testPreviewHandlerRefusesUnrelatedQuery(): void
    {
        $observer = $this->createMock(CheckoutObserver::class);
        $observer->expects(self::never())->method('observe');
        $previewHandler = $this->previewHandler($observer);
        self::assertSame(PreviewCheckoutLink::class, PreviewCheckoutLinkHandler::queryRegistration());
        $this->expectException(InvalidArgumentException::class);
        $previewHandler->handle(QueryMessage::create(
            new GetProjectById($this->host->getWorkspaceId(), $this->project->getId())
        ));
    }

    /**
     * Keeps missing or wrong-scope registration from triggering any filesystem probe
     */
    public function testProjectMustExistInWorkspace(): void
    {
        $observer = $this->createMock(CheckoutObserver::class);
        $observer->expects(self::never())->method('observe');
        $projectRepository = $this->createMock(ProjectRepository::class);
        $wrongScope = WorkspaceId::generate();
        $projectRepository->expects(self::once())->method('getById')->with($wrongScope, $this->project->getId())
            ->willReturn(null);
        $previewHandler = $this->previewHandler($observer, $projectRepository);

        $this->expectException(ResourceNotFound::class);
        $previewHandler->handle(QueryMessage::create(new PreviewCheckoutLink(
            $wrongScope,
            $this->project->getId(),
            $this->host->getId(),
            self::ROOT,
            self::PATH
        )));
    }

    /**
     * Refuses a different Host, unapproved locator shape, and unsafe relative input before observation
     */
    public function testRefusesUnscopedInputsBeforeObservation(): void
    {
        $observer = $this->createMock(CheckoutObserver::class);
        $observer->expects(self::never())->method('observe');
        $previewHandler = $this->previewHandler($observer);
        $cases = [
            [HostId::generate(), self::ROOT, self::PATH, 'host_unavailable'],
            [$this->host->getId(), 'invalid-root', self::PATH, 'invalid_location'],
            [$this->host->getId(), self::ROOT, '../checkout', 'invalid_location'],
            [$this->host->getId(), self::ROOT, '/checkout', 'invalid_location'],
            [$this->host->getId(), self::ROOT, "check\\out", 'invalid_location'],
            [$this->host->getId(), self::ROOT, "\xff", 'invalid_location']
        ];
        foreach ($cases as [$hostId, $root, $path, $reason]) {
            $view = $previewHandler->handle(QueryMessage::create(new PreviewCheckoutLink(
                $this->host->getWorkspaceId(),
                $this->project->getId(),
                $hostId,
                $root,
                $path
            )));
            self::assertSame($reason, $view->getReason());
            self::assertNull($view->getWorktree());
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
        $previewHandler = $this->previewHandler($observer);
        $view = $previewHandler->handle(QueryMessage::create(new PreviewCheckoutLink(
            $this->host->getWorkspaceId(),
            $this->project->getId(),
            $this->host->getId(),
            self::ROOT,
            self::PATH
        )));

        self::assertSame('unsupported_evidence', $view->getReason());
        self::assertNull($view->getRoot());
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
            $observer = $this->createStub(CheckoutObserver::class);
            $observer->method('observe')->willReturn($evidence);
            $projectRepository = $this->projectRepository($foreignClaim);
            $previewHandler = $this->previewHandler($observer, $projectRepository);
            $view = $previewHandler->handle(QueryMessage::create(new PreviewCheckoutLink(
                $this->host->getWorkspaceId(),
                $this->project->getId(),
                $this->host->getId(),
                self::ROOT,
                self::PATH
            )));
            self::assertSame($reason, $view->getReason());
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
        $linkConfirmation = new CheckoutLinkConfirmation($clock, str_repeat('a', 32));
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
        $checkoutRepository = $this->createStub(CheckoutRepository::class);
        if ($change === 'common-claim') {
            $claim = new Checkout(
                CheckoutId::generate(),
                $this->host->getWorkspaceId(),
                $this->project->getId(),
                $this->host->getId(),
                $continuity->getCommonPath(),
                str_repeat('e', 64)
            );
            $checkoutRepository->method('at')->willReturn(null, $claim, $claim);
        } elseif ($change === 'common-observation') {
            $claim = new Checkout(
                CheckoutId::generate(),
                $this->host->getWorkspaceId(),
                ProjectId::generate(),
                $this->host->getId(),
                '/host/another/.git',
                $continuity->getCommonIdentity()
            );
            $checkoutRepository->method('observed')->willReturn(null, $claim, $claim);
        }
        $worktreeRepository = $this->createStub(WorktreeRepository::class);
        if ($change === 'worktree-claim') {
            $claimant = WorktreeId::generate();
            $worktreeRepository->method('locationClaimant')->willReturn(null, $claimant, $claimant);
        } elseif ($change === 'worktree-observation') {
            $shared = new Checkout(
                CheckoutId::generate(),
                $this->host->getWorkspaceId(),
                $this->project->getId(),
                $this->host->getId(),
                $continuity->getCommonPath(),
                $continuity->getCommonIdentity()
            );
            $checkoutRepository->method('at')->willReturn($shared);
            $observed = WorktreeId::generate();
            $worktreeRepository->method('observed')->willReturn(null, $observed, $observed);
        }
        $reader = new InspectCheckoutLink($observer);
        $projectRepository = $this->projectRepository();
        $previewHandler = $this->previewHandler(
            $observer,
            $projectRepository,
            $linkConfirmation,
            $checkoutRepository,
            $worktreeRepository
        );
        $proposal = $previewHandler->handle(QueryMessage::create(new PreviewCheckoutLink(
            $this->host->getWorkspaceId(),
            $this->project->getId(),
            $this->host->getId(),
            self::ROOT,
            self::PATH,
            $this->actorId
        )));
        self::assertIsString($proposal->getConfirmation());
        $actor = $change === 'actor' ? UserId::generate() : $this->actorId;
        if ($change === 'expiry') {
            $clock->time = $this->now->modify('+10 minutes');
        }
        $command = new LinkCheckout(
            $this->host->getWorkspaceId(),
            $this->project->getId(),
            $this->host->getId(),
            CheckoutId::generate(),
            WorktreeId::generate(),
            $actor,
            self::ROOT,
            self::PATH,
            $proposal->getConfirmation()
        );
        self::assertEquals($command, LinkCheckout::fromArray($command->toArray()));
        $transactionalUnitOfWork = $this->createMock(TransactionalUnitOfWork::class);
        $transactionalUnitOfWork->expects($change === 'same' ? self::once() : self::never())
            ->method('commitTransactional')
            ->willReturnCallback(static fn(callable $write): mixed => $write());
        $audit = $this->createMock(CheckoutLinkAudit::class);
        $audit->expects($change === 'same' ? self::once() : self::never())->method('linked');
        $handler = new LinkCheckoutHandler(
            $reader,
            $projectRepository,
            $this->hostRepository(),
            $linkConfirmation,
            $checkoutRepository,
            $worktreeRepository,
            $audit,
            $transactionalUnitOfWork,
            $this->createStub(EventDispatcher::class),
            $clock
        );
        if (in_array($change, ['common-claim', 'worktree-claim', 'common-observation', 'worktree-observation'], true)) {
            try {
                $handler->handle(CommandMessage::create($command));
                self::fail('Consent cannot grant an already claimed location or object.');
            } catch (ProjectConflict $conflict) {
                self::assertSame('physical_claim_conflict', $conflict->getReason());
            }
            $withClaim = $previewHandler->handle(QueryMessage::create(new PreviewCheckoutLink(
                $this->host->getWorkspaceId(),
                $this->project->getId(),
                $this->host->getId(),
                self::ROOT,
                self::PATH,
                $this->actorId
            )));
            self::assertSame('physical_claim_conflict', $withClaim->getReason());
            self::assertNull($withClaim->getConfirmation());
            self::assertNull($withClaim->getWorktree());

            return;
        }
        if ($change !== 'same') {
            $this->expectException(ProjectConflict::class);
        }
        $handler->handle(CommandMessage::create($command));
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
            $this->host->getWorkspaceId(),
            $this->project->getId(),
            $this->host->getId(),
            $continuity->getCommonPath(),
            $continuity->getCommonIdentity()
        );
        $worktree = new Worktree(
            WorktreeId::generate(),
            $checkout,
            self::ROOT,
            self::PATH,
            $continuity->getWorktreePath(),
            $continuity->getWorktreeIdentity(),
            $first->getApprovalIdentity()
        );
        self::assertTrue($worktree->matches($first));
        $anotherMount = self::evidence([self::REMOTE], rootObservation: 'different mount', continuity: $continuity);
        self::assertFalse($worktree->matches($anotherMount));
        $replacement = new CheckoutContinuity(
            $continuity->getCommonPath(),
            $continuity->getWorktreePath(),
            $continuity->getCommonIdentity(),
            str_repeat('d', 64)
        );
        self::assertFalse($worktree->matches(self::evidence([self::REMOTE], continuity: $replacement)));
        self::assertFalse($worktree->matches(null));
        $checkout->requireMatches($this->project->getId(), $replacement);
        $this->expectException(ProjectConflict::class);
        $checkout->requireMatches(ProjectId::generate(), $replacement);
    }

    /**
     * Links and designates with audit inside the transaction and notification only afterwards
     */
    #[DataProvider('existingCheckoutCases')]
    public function testLinkThenDesignate(bool $existing, bool $publicationFails = false): void
    {
        $clock = new AccessClock();
        $clock->time = $this->now;
        $facts = self::continuity();
        $evidence = self::evidence([self::REMOTE], continuity: $facts);
        $projectRepository = $this->projectRepository();
        $observer = $this->createStub(CheckoutObserver::class);
        $observer->method('observe')->willReturn($evidence, $evidence, $evidence, $evidence, null);
        $reader = new InspectCheckoutLink($observer);
        $linkConfirmation = new CheckoutLinkConfirmation($clock, str_repeat('a', 32));
        $workspaceId = $this->host->getWorkspaceId();
        $projectId = $this->project->getId();
        $hostId = $this->host->getId();
        $checkoutId = CheckoutId::generate();
        $worktreeId = WorktreeId::generate();
        $saved = new Checkout(
            $checkoutId,
            $workspaceId,
            $projectId,
            $hostId,
            $facts->getCommonPath(),
            $facts->getCommonIdentity()
        );
        $checkout = new Checkout(
            $existing ? CheckoutId::generate() : $checkoutId,
            $workspaceId,
            $projectId,
            $hostId,
            $facts->getCommonPath(),
            $facts->getCommonIdentity()
        );
        $worktree = new Worktree(
            $worktreeId,
            $checkout,
            self::ROOT,
            self::PATH,
            $facts->getWorktreePath(),
            $facts->getWorktreeIdentity(),
            $evidence->getApprovalIdentity(),
            directoryIdentity: $facts->getDirectoryIdentity()
        );
        $checkoutRepository = $this->createMock(CheckoutRepository::class);
        $checkoutRepository->expects(self::exactly(2))->method('advanceProjectRevision')->with($this->project);
        $checkoutRepository->expects(self::exactly(3))->method('at')->with($hostId, $facts->getCommonPath())
            ->willReturn($existing ? $checkout : null);
        $checkoutRepository->expects($existing ? self::never() : self::once())->method('add')->with($saved);
        $worktreeRepository = $this->createMock(WorktreeRepository::class);
        $worktreeRepository->expects(self::once())->method('add')->with($worktree);
        $worktreeRepository->expects(self::once())->method('get')->with($projectId, $worktreeId)->willReturn($worktree);
        $worktreeRepository->expects(self::once())->method('designate')->with($worktree);
        $worktreeRepository->method('forProject')->with($projectId)->willReturn([$worktree]);
        $order = new ArrayObject();
        $transactionalUnitOfWork = $this->createMock(TransactionalUnitOfWork::class);
        $transactionalUnitOfWork->expects(self::exactly(2))->method('commitTransactional')->willReturnCallback(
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
        $eventDispatcher = $this->createMock(EventDispatcher::class);
        $expected = [
            new WorktreeLinked($checkout->getId(), $worktreeId),
            new WorktreeDesignated($projectId, $worktreeId)
        ];
        if (!$existing) {
            array_unshift($expected, new CheckoutLinked($projectId, $checkoutId));
        }
        $publicationFailure = new RuntimeException('Private delivery failure.');
        $failures = [];
        $expectedCount = count($expected) + ($publicationFails ? 2 : 0);
        $eventDispatcher->expects(
            self::exactly($expectedCount)
        )->method('trigger')->willReturnCallback(static function (
            CheckoutLinked|WorktreeLinked|WorktreeDesignated|CommandFailedEvent $event
        ) use (
            &$expected,
            &$failures,
            $order,
            $publicationFails,
            $publicationFailure
        ): void {
            $order->append($event::class);
            if ($event instanceof CommandFailedEvent) {
                $failures[] = $event;
                throw new RuntimeException('Report unavailable.');
            }
            self::assertEquals(array_shift($expected), $event);
            self::assertEquals($event, $event::fromArray($event->toArray()));
            if ($publicationFails && !$event instanceof CheckoutLinked) {
                throw $publicationFailure;
            }
        });

        $previewHandler = $this->previewHandler(
            $observer,
            $projectRepository,
            $linkConfirmation,
            $checkoutRepository,
            $worktreeRepository
        );
        $preview = $previewHandler->handle(QueryMessage::create(new PreviewCheckoutLink(
            $workspaceId,
            $projectId,
            $hostId,
            self::ROOT,
            self::PATH,
            $this->actorId
        )));
        self::assertNotNull($preview->getConfirmation());
        $link = new LinkCheckout(
            $workspaceId,
            $projectId,
            $hostId,
            $checkoutId,
            $worktreeId,
            $this->actorId,
            self::ROOT,
            self::PATH,
            $preview->getConfirmation()
        );
        self::assertSame(LinkCheckout::class, LinkCheckoutHandler::commandRegistration());
        $linkHandler = new LinkCheckoutHandler(
            $reader,
            $projectRepository,
            $this->hostRepository(),
            $linkConfirmation,
            $checkoutRepository,
            $worktreeRepository,
            $audit,
            $transactionalUnitOfWork,
            $eventDispatcher,
            $clock
        );
        try {
            $linkHandler->handle(CommandMessage::create($link));
            self::assertFalse($publicationFails);
        } catch (RuntimeException $failure) {
            self::assertTrue($publicationFails);
            self::assertSame($publicationFailure, $failure);
        }
        $query = new ListProjectCheckouts($workspaceId, $projectId);
        self::assertEquals($query, ListProjectCheckouts::fromArray($query->toArray()));
        self::assertSame(ListProjectCheckouts::class, ListProjectCheckoutsHandler::queryRegistration());
        $handler = new ListProjectCheckoutsHandler(
            $projectRepository,
            $worktreeRepository,
            $reader,
            $this->hostRepository(),
            $audit
        );
        $view = $handler->handle(QueryMessage::create($query));
        self::assertSame($checkout->getId(), $view->getWorktrees()[0]->getCheckoutId());
        self::assertTrue($view->getWorktrees()[0]->isAvailable());
        self::assertFalse($view->getWorktrees()[0]->isSuperseded());
        self::assertFalse($view->getWorktrees()[0]->isDesignated());
        $designate = new DesignateWorktree($workspaceId, $projectId, $worktreeId, $this->actorId, $view->getRevision());
        self::assertEquals($designate, DesignateWorktree::fromArray($designate->toArray()));
        self::assertSame(DesignateWorktree::class, DesignateWorktreeHandler::commandRegistration());
        $designationHandler = new DesignateWorktreeHandler(
            $projectRepository,
            $reader,
            $this->hostRepository(),
            $checkoutRepository,
            $worktreeRepository,
            $audit,
            $transactionalUnitOfWork,
            $eventDispatcher,
            $clock
        );
        try {
            $designationHandler->handle(CommandMessage::create($designate));
            self::assertFalse($publicationFails);
        } catch (RuntimeException $failure) {
            self::assertTrue($publicationFails);
            self::assertSame($publicationFailure, $failure);
        }
        $failureEvents = $publicationFails ? [CommandFailedEvent::class] : [];
        self::assertSame([
            'begin', 'link audit', 'commit', ...($existing ? [] : [CheckoutLinked::class]), WorktreeLinked::class,
            ...$failureEvents, 'begin', 'designation audit', 'commit', WorktreeDesignated::class, ...$failureEvents
        ], $order->getArrayCopy());
        if ($publicationFails) {
            self::assertSame(['operation' => 'link_checkout'], $failures[0]->getCommand()->toArray());
            self::assertSame('Checkout link committed; event delivery failed.', $failures[0]->getErrorMessage());
            self::assertSame($designate, $failures[1]->getCommand());
            self::assertSame('Worktree designation committed; event delivery failed.', $failures[1]->getErrorMessage());
        }
        $unavailable = $handler->handle(QueryMessage::create($query))->getWorktrees()[0];
        self::assertSame($worktreeId, $unavailable->getWorktreeId());
        self::assertFalse($unavailable->isAvailable());
    }

    /**
     * Exercises new and existing Checkouts, including committed writes with unavailable event delivery
     *
     * @return iterable<array{bool, 1?: bool}>
     */
    public static function existingCheckoutCases(): iterable
    {
        yield 'new' => [false];
        yield 'same common directory' => [true];
        yield 'committed writes with delivery failures' => [false, true];
    }

    /**
     * Refuses wrong messages, absent scope, stale revision or unavailable evidence before any write
     *
     * @phpstan-param class-string<Throwable> $exception
     */
    #[DataProvider('refusedOperations')]
    public function testRefusesCheckoutOperation(string $operation, string $reason, string $exception): void
    {
        $clock = new AccessClock();
        $clock->time = $this->now;
        $workspaceId = $this->project->getWorkspaceId();
        $projectId = $this->project->getId();
        $worktreeId = WorktreeId::generate();
        $projectRepository = $this->createStub(ProjectRepository::class);
        $projectRepository->method('getById')->willReturnOnConsecutiveCalls(
            $reason === 'missing project' ? null : $this->project,
            $reason === 'unavailable' ? $this->project : null
        );
        $observer = $this->createStub(CheckoutObserver::class);
        $reader = new InspectCheckoutLink($observer);
        $linkConfirmation = new CheckoutLinkConfirmation($clock, str_repeat('a', 32));
        $checkoutRepository = $this->createStub(CheckoutRepository::class);
        $worktreeRepository = $this->createStub(WorktreeRepository::class);
        if (in_array($reason, ['unavailable', 'superseded', 'project disappeared'], true)) {
            $facts = self::continuity();
            $checkout = new Checkout(
                CheckoutId::generate(),
                $workspaceId,
                $projectId,
                $this->host->getId(),
                $facts->getCommonPath(),
                $facts->getCommonIdentity(),
                superseded: $reason === 'superseded'
            );
            $worktreeRepository->method('get')->willReturn(new Worktree(
                $worktreeId,
                $checkout,
                self::ROOT,
                self::PATH,
                $facts->getWorktreePath(),
                $facts->getWorktreeIdentity(),
                str_repeat('a', 64)
            ));
        }
        $transactionalUnitOfWork = $this->createMock(TransactionalUnitOfWork::class);
        $transactionalUnitOfWork->expects(self::never())->method('commitTransactional');
        $audit = $this->createStub(CheckoutLinkAudit::class);
        $eventDispatcher = $this->createMock(EventDispatcher::class);
        $reportsFailure = $operation === 'designate' && $reason !== 'wrong message';
        $eventDispatcher->expects($reportsFailure ? self::once() : self::never())->method('trigger');
        $link = new LinkCheckout(
            $workspaceId,
            $projectId,
            $this->host->getId(),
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
            $handler = new ListProjectCheckoutsHandler(
                $projectRepository,
                $worktreeRepository,
                $reader,
                $this->hostRepository(),
                $audit
            );
            $handler->handle(QueryMessage::create($query));
        } elseif ($operation === 'explain') {
            new ExplainCheckoutMatchHandler(
                $reader,
                $projectRepository,
                $this->hostRepository(),
                $linkConfirmation,
                $checkoutRepository,
                $worktreeRepository
            )->handle(QueryMessage::create($query));
        } elseif ($operation === 'relink') {
            new RelinkCheckoutHandler(
                $reader,
                $projectRepository,
                $this->hostRepository(),
                $linkConfirmation,
                $checkoutRepository,
                $worktreeRepository,
                $audit,
                $transactionalUnitOfWork,
                $eventDispatcher,
                $clock
            )
                ->handle(CommandMessage::create($designate));
        } elseif ($operation === 'link') {
            new LinkCheckoutHandler(
                $reader,
                $projectRepository,
                $this->hostRepository(),
                $linkConfirmation,
                $checkoutRepository,
                $worktreeRepository,
                $audit,
                $transactionalUnitOfWork,
                $eventDispatcher,
                $clock
            )
                ->handle(CommandMessage::create($designate));
        } else {
            new DesignateWorktreeHandler(
                $projectRepository,
                $reader,
                $this->hostRepository(),
                $checkoutRepository,
                $worktreeRepository,
                $audit,
                $transactionalUnitOfWork,
                $eventDispatcher,
                $clock
            )
                ->handle(CommandMessage::create($reason === 'wrong message' ? $link : $designate));
        }
    }

    /**
     * Uses the current source for availability and the original Project for the write fence
     */
    #[DataProvider('designationSourceChanges')]
    public function testDesignationUsesCurrentSourceAndOriginalWriteFence(bool $stillSelected, string $reason): void
    {
        $project = $this->project;
        $other = SourceDescriptor::fromInput([
            'type' => 'github_repository_v1', 'locator' => 'https://github.com/example/other'
        ]);
        $updated = $project->changeSource(
            $stillSelected ? new ProjectSources($other, $project->getSources()->all()) : new ProjectSources($other),
            $project->getSourceRevision(),
            $project->getLifecycleRevision(),
            $this->actorId,
            $this->now
        );
        $workspaceId = $project->getWorkspaceId();
        $projectId = $project->getId();
        $current = $project;
        $projectRepository = $this->createStub(ProjectRepository::class);
        $projectRepository->method('getById')->willReturnCallback(static function () use (&$current): Project {
            return $current;
        });
        $facts = self::continuity();
        $evidence = self::evidence([self::REMOTE], continuity: $facts);
        $checkout = new Checkout(
            CheckoutId::generate(),
            $workspaceId,
            $projectId,
            $this->host->getId(),
            $facts->getCommonPath(),
            $facts->getCommonIdentity()
        );
        $worktree = new Worktree(
            WorktreeId::generate(),
            $checkout,
            self::ROOT,
            self::PATH,
            $facts->getWorktreePath(),
            $facts->getWorktreeIdentity(),
            $evidence->getApprovalIdentity()
        );
        $worktreeRepository = $this->createMock(WorktreeRepository::class);
        $worktreeRepository->expects(self::once())->method('get')->with($projectId, $worktree->getId())
            ->willReturnCallback(static function () use (&$current, $updated, $worktree): Worktree {
                $current = $updated;

                return $worktree;
            });
        $worktreeRepository->expects(self::never())->method('designate');
        $observer = $this->createStub(CheckoutObserver::class);
        $observer->method('observe')->willReturn($evidence);
        $checkoutRepository = $this->createStub(CheckoutRepository::class);
        $checkoutRepository->method('advanceProjectRevision')->willReturnCallback(
            static function (Project $expected) use (&$current): void {
                if ($expected->getSourceRevision() !== $current->getSourceRevision()) {
                    throw new ProjectConflict('checkout_revision');
                }
            }
        );
        $transactions = 0;
        $transactionalUnitOfWork = $this->createStub(TransactionalUnitOfWork::class);
        $transactionalUnitOfWork->method('commitTransactional')->willReturnCallback(
            static function (callable $write) use (&$transactions): mixed {
                ++$transactions;

                return $write();
            }
        );
        $audit = $this->createMock(CheckoutLinkAudit::class);
        $audit->expects(self::never())->method('designated');
        $eventDispatcher = $this->createMock(EventDispatcher::class);
        $reported = null;
        $eventDispatcher->expects(self::once())->method('trigger')->willReturnCallback(
            static function (CommandFailedEvent $event) use (&$reported): void {
                $reported = $event;
            }
        );
        $clock = new AccessClock();
        $clock->time = $this->now;
        $handler = new DesignateWorktreeHandler(
            $projectRepository,
            new InspectCheckoutLink($observer),
            $this->hostRepository(),
            $checkoutRepository,
            $worktreeRepository,
            $audit,
            $transactionalUnitOfWork,
            $eventDispatcher,
            $clock
        );

        try {
            $handler->handle(CommandMessage::create(new DesignateWorktree(
                $workspaceId,
                $projectId,
                $worktree->getId(),
                $this->actorId,
                $project->getCheckoutRevision()
            )));
            self::fail('Expected designation to refuse the competing source change.');
        } catch (ProjectConflict $conflict) {
            self::assertSame($reason, $conflict->getReason());
            self::assertSame($stillSelected ? 1 : 0, $transactions);
        }
        self::assertInstanceOf(CommandFailedEvent::class, $reported);
        self::assertSame('Worktree designation failed.', $reported->getErrorMessage());
    }

    /**
     * Supplies source changes that remove or retain the observed source
     *
     * @return iterable<array{bool,string}>
     */
    public static function designationSourceChanges(): iterable
    {
        yield 'source no longer selected' => [false, 'worktree_unavailable'];
        yield 'source still selected' => [true, 'checkout_revision'];
    }

    /**
     * Supplies refusal cases for physical-link handlers
     *
     * @return iterable<array{string,string,class-string<Throwable>}>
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
        yield 'superseded Checkout' => ['designate', 'superseded', ProjectConflict::class];
        yield 'Project gone after Worktree read' => ['designate', 'project disappeared', ResourceNotFound::class];
    }

    /**
     * Accepts unchanged, unexpired v1 consent issued before field encapsulation
     */
    public function testAcceptsOutstandingLinkAndRelinkConsent(): void
    {
        // Generated through the owning ID factories; proofs were issued by 053956cde1a2ab748e3d7b639eeeff98025b6177.
        $actor = UserId::fromString('01a267b7-dbb5-4896-8e67-ad59c7c0f148');
        $workspace = WorkspaceId::fromString('01a267b7-dbb5-4691-8502-b1ebab9765f5');
        $hostId = HostId::fromString('01a267b7-dbb5-44d1-9101-0591d5917286');
        $projectId = ProjectId::fromString('01a267b7-dbb6-4f76-af00-0efb0db2497d');
        $checkoutId = CheckoutId::fromString('01a267b7-dbb6-4737-bb54-9c319b14b895');
        $worktreeId = WorktreeId::fromString('01a267b7-dbb6-481e-b0b6-118af3ca8751');
        $clock = new AccessClock();
        $clock->time = $this->now;
        $project = Project::register(
            $projectId,
            $workspace,
            new ProjectMetadata('Project', 'project'),
            new ProjectSources(),
            $actor,
            $this->now
        );
        $host = new Host($hostId, $workspace, $this->now);
        $path = '/approved/checkout';
        $common = $path.'/.git';
        $commonIdentity = str_repeat('b', 64);
        $worktreeIdentity = str_repeat('c', 64);
        $evidence = new CheckoutEvidence(
            'root:approved',
            '/approved',
            $path,
            $common,
            $common,
            'mount',
            'objects',
            false,
            [],
            [],
            [],
            'branch',
            new CheckoutContinuity($common, $path, $commonIdentity, $worktreeIdentity)
        );
        $checkout = new Checkout($checkoutId, $workspace, $projectId, $hostId, $common, $commonIdentity);
        $worktree = new Worktree(
            $worktreeId,
            $checkout,
            'root:approved',
            'checkout',
            $path,
            $worktreeIdentity,
            str_repeat('a', 64)
        );
        $linkConfirmation = new CheckoutLinkConfirmation($clock, str_repeat('d', 32));
        self::assertSame(
            '1796130600.be06ddd97bf505f8dc96eb027a973ce198e679ac3ad5284fc2b322500a49c15c',
            $linkConfirmation->issue($actor, $project, $host, $evidence)
        );
        self::assertSame(
            '1796130600.f1f3437a5eb713ab06b5355890f70db672bc819e1217223419d49820b1bc0947',
            $linkConfirmation->issue($actor, $project, $host, $evidence, $worktree)
        );
    }

    /**
     * Refuses a malformed confirmation or matching observations without qualified guard facts
     */
    public function testUnusableConfirmation(): void
    {
        $clock = new AccessClock();
        $clock->time = $this->now;
        $evidence = self::evidence([self::REMOTE]);
        $observer = $this->createStub(CheckoutObserver::class);
        $observer->method('observe')->willReturn($evidence);
        $preview = $this->previewHandler($observer)->handle(QueryMessage::create(new PreviewCheckoutLink(
            $this->project->getWorkspaceId(),
            $this->project->getId(),
            $this->host->getId(),
            self::ROOT,
            self::PATH,
            $this->actorId
        )));
        self::assertSame('identity_unverified', $preview->getReason());
        self::assertNull($preview->getConfirmation());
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
            $this->host->getWorkspaceId(),
            $owner,
            $case === 'wrong-host' ? HostId::generate() : $this->host->getId(),
            $initial->getCommonPath(),
            $initial->getCommonIdentity(),
            str_starts_with($case, 'superseded'),
            $case === 'remount-legacy-common' ? null : str_repeat('9', 64)
        );
        $old = new Worktree(
            WorktreeId::generate(),
            $checkout,
            self::ROOT,
            self::PATH,
            $initial->getWorktreePath(),
            $initial->getWorktreeIdentity(),
            $oldEvidence->getApprovalIdentity(),
            directoryIdentity: $case === 'legacy-move' ? null : $initial->getDirectoryIdentity()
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
                    $initial->getCommonPath(),
                    '/host/sibling',
                    $initial->getCommonIdentity(),
                    str_repeat('d', 64)
                );
                $claim = $checkout;
                break;
            case 'wrong-selection':
                $target = WorktreeId::generate();
                break;
            case 'superseded-selected':
            case 'remount':
                $target = $old->getId();
                $claim = $checkout;
                break;
            case 'remount-unselected':
                $claim = $checkout;
                break;
            case 'remount-legacy-common':
            case 'remount-missing-common':
            case 'remount-observation-conflict-common':
            case 'remount-observation-after-preview':
            case 'remount-verified-common':
                $candidate = new CheckoutContinuity(
                    $initial->getCommonPath(),
                    $initial->getWorktreePath(),
                    str_repeat('8', 64),
                    $initial->getWorktreeIdentity(),
                    $initial->getDirectoryIdentity(),
                    $case === 'remount-missing-common' ? null : str_repeat('9', 64)
                );
                $target = $old->getId();
                $claim = $checkout;
                break;
            case 'move-unselected':
            case 'foreign-observation':
            case 'superseded':
            case 'old-still-visible':
            case 'archive-during-explain':
            case 'archive-during-relink':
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
                    $initial->getCommonIdentity(),
                    str_repeat('d', 64),
                    $case === 'different-directory' ? str_repeat('f', 64) : $initial->getDirectoryIdentity()
                );
                if (!in_array($case, ['move-unselected', 'foreign-observation', 'superseded'], true)) {
                    $target = $old->getId();
                }
                if (in_array($case, ['retained-claim-at-move-destination', 'common-claim-after-preview'], true)) {
                    $claim = new Checkout(
                        CheckoutId::generate(),
                        $this->host->getWorkspaceId(),
                        $this->project->getId(),
                        $this->host->getId(),
                        $candidate->getCommonPath(),
                        str_repeat('e', 64)
                    );
                    if ($case === 'retained-claim-at-move-destination') {
                        $worktrees[] = new Worktree(
                            WorktreeId::generate(),
                            $claim,
                            self::ROOT,
                            $path,
                            $candidate->getWorktreePath(),
                            str_repeat('8', 64),
                            $oldEvidence->getApprovalIdentity()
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
                    $initial->getCommonPath(),
                    $initial->getWorktreePath(),
                    $case === 'unverified-relink' ? $initial->getCommonIdentity() : str_repeat('e', 64),
                    str_repeat('d', 64)
                );
                $target = $case === 'retained' ? null : $old->getId();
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
                $this->host->getWorkspaceId(),
                new ProjectMetadata($this->project->getDisplayName(), $this->project->getSlug()),
                $sources,
                $this->actorId,
                $this->now
            );
            if ($case === 'fork') {
                $remotes[] = ['name' => 'upstream', 'kind' => 'url', 'locator' => 'https://example.test/upstream.git'];
            }
        }
        $projectRepository = $this->projectRepository($case === 'ambiguous');
        $mount = str_starts_with($case, 'remount') ? 'new approved activation' : 'approved mount revision 1, readonly';
        $evidence = $case === 'unavailable' ? null : self::evidence(
            $remotes,
            marker: $case === 'marker',
            path: '/approved/'.$path,
            rootObservation: $mount,
            continuity: $case === 'unverified' ? null : $candidate,
            linked: str_ends_with($case, '-common')
        );
        $archiveOnCandidate = $case === 'archive-during-explain';
        $observations = [];
        $observer = $this->createMock(CheckoutObserver::class);
        $observer->expects($case === 'archived' ? self::never() : self::atLeastOnce())->method('observe')
            ->willReturnCallback(function (
                HostId $host,
                string $root,
                string $location
            ) use (
                $case,
                $path,
                $evidence,
                $oldEvidence,
                &$archiveOnCandidate,
                &$observations
            ): ?CheckoutEvidence {
                $observations[] = $location;
                if ($location === $path && $archiveOnCandidate) {
                    $this->project = $this->project->archive(1, false, $this->actorId, $this->now);
                }

                return $location === $path ? $evidence : ($case === 'old-still-visible' ? $oldEvidence : null);
            });
        $checkoutRepository = $this->createStub(CheckoutRepository::class);
        if ($case === 'common-claim-after-preview') {
            $checkoutRepository->method('at')->willReturn(null, $claim);
        } else {
            $checkoutRepository->method('at')->willReturn($claim);
        }
        if (in_array($case, ['move-unselected', 'superseded', 'foreign-observation'], true)) {
            $checkoutRepository->method(
                'observed'
            )->willReturn($case !== 'foreign-observation' ? $checkout : new Checkout(
                CheckoutId::generate(),
                $this->host->getWorkspaceId(),
                ProjectId::generate(),
                $this->host->getId(),
                $initial->getCommonPath(),
                $initial->getCommonIdentity()
            ));
        }
        $otherCheckoutCases = [
            'replacement-observation-conflict', 'replacement-observation-after-preview',
            'remount-observation-conflict-common', 'remount-observation-after-preview'
        ];
        if (in_array($case, $otherCheckoutCases, true)) {
            $other = new Checkout(
                CheckoutId::generate(),
                $this->host->getWorkspaceId(),
                ProjectId::generate(),
                $this->host->getId(),
                '/host/separate/.git',
                $candidate->getCommonIdentity()
            );
            $checkoutRepository->method('observed')->willReturn(
                str_ends_with($case, 'after-preview') ? null : $other,
                $other
            );
        } elseif (in_array($case, ['move', 'remount'], true)) {
            $checkoutRepository->method('observed')->willReturn($checkout);
        }
        $worktreeRepository = $this->createStub(WorktreeRepository::class);
        if ($case === 'move-worktree-observation-conflict') {
            $worktreeRepository->method('observed')->willReturn(WorktreeId::generate());
        } elseif (in_array($case, ['remount', 'remount-verified-common'], true)) {
            $worktreeRepository->method('observed')->willReturn($old->getId());
        }
        if ($case === 'worktree-claim-after-preview') {
            $worktreeRepository->method('locationClaimant')->willReturn(null, WorktreeId::generate());
        } elseif ($case === 'sibling-worktree-claim') {
            $worktreeRepository->method('locationClaimant')->willReturn(WorktreeId::generate());
        } elseif (in_array($case, ['remount', 'remount-unselected'], true)) {
            $worktreeRepository->method('locationClaimant')->willReturn($old->getId());
        }
        if (in_array($case, ['move', 'changed-impact', 'changed-move-impact'], true)) {
            $sibling = new Worktree(
                WorktreeId::generate(),
                $checkout,
                self::ROOT,
                'sibling',
                '/host/sibling',
                str_repeat('f', 64),
                $oldEvidence->getApprovalIdentity(),
                designated: true
            );
            $withSibling = [...$worktrees, $sibling];
            if ($case === 'move') {
                $otherCheckout = new Checkout(
                    CheckoutId::generate(),
                    $this->host->getWorkspaceId(),
                    $this->project->getId(),
                    $this->host->getId(),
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
                    $oldEvidence->getApprovalIdentity()
                );
            }
            $worktreeRepository->method(
                'forProject'
            )->willReturn($case === 'move' ? $withSibling : $worktrees, $withSibling);
        } else {
            $worktreeRepository->method('forProject')->willReturn($worktrees);
        }
        $worktreeRepository->method('get')->willReturn($old);
        $clock = new AccessClock();
        $clock->time = $this->now;
        $reader = new InspectCheckoutLink($observer);
        $linkConfirmation = new CheckoutLinkConfirmation($clock, str_repeat('k', 32));
        $query = new ExplainCheckoutMatch(
            $this->host->getWorkspaceId(),
            $this->project->getId(),
            $this->host->getId(),
            self::ROOT,
            $path,
            $this->actorId,
            $target
        );
        self::assertEquals($query, ExplainCheckoutMatch::fromArray($query->toArray()));
        if ($case === 'superseded') {
            self::assertFalse($old->matches($evidence));
        }
        if ($case === 'unknown-selection') {
            $this->expectException(ResourceNotFound::class);
        }
        $queryRouter = new InMemoryQueryRouter();
        $queryRouter->registerHandler(
            ExplainCheckoutMatchHandler::queryRegistration(),
            new ExplainCheckoutMatchHandler(
                $reader,
                $projectRepository,
                $this->hostRepository(),
                $linkConfirmation,
                $checkoutRepository,
                $worktreeRepository
            )
        );
        $view = new RoutingQueryBus($queryRouter)->fetch($query);
        self::assertInstanceOf(CheckoutMatchView::class, $view);
        self::assertSame($outcome, $view->getOutcome());
        self::assertSame($reason, $view->getReason());
        if (in_array($case, ['foreign-claim', 'foreign-observation', 'marker'], true)) {
            self::assertNull($view->getCheckoutId());
            self::assertNull($view->getWorktreeId());
        }
        $conflictCases = [
            'retained-claim-at-move-destination', 'replacement-observation-conflict',
            'remount-observation-conflict-common', 'move-worktree-observation-conflict'
        ];
        if (in_array($case, $conflictCases, true)) {
            self::assertSame('inspect_registration', $view->getNextAction());
            self::assertNull($view->getCheckoutId());
            self::assertNull($view->getWorktreeId());
            self::assertNull($view->getCandidatePath());
            self::assertSame([], $view->getRelinkImpact());
            self::assertSame([], $view->getReplacementImpact());
        }
        if ($case === 'move') {
            $impact = $view->getRelinkImpact();
            self::assertCount(2, $impact);
            self::assertSame($old->getId(), $impact[0]->getWorktreeId());
            self::assertSame('moved', $impact[0]->getRelativePath());
            self::assertSame('available', $impact[0]->getAvailabilityAfter());
            self::assertFalse($impact[0]->isDesignated());
            self::assertSame('sibling', $impact[1]->getRelativePath());
            self::assertSame('unverified', $impact[1]->getAvailabilityAfter());
            self::assertTrue($impact[1]->isDesignated());
        }
        if ($case === 'archive-during-explain') {
            self::assertSame([$path], $observations);
        }
        $consentCases = [
            'archive-during-relink', 'move', 'replacement', 'remount', 'remount-verified-common', 'stale-relink',
            'changed-impact', 'changed-move-impact', 'common-claim-after-preview', 'worktree-claim-after-preview',
            'replacement-observation-after-preview', 'remount-observation-after-preview'
        ];
        if (!in_array($case, $consentCases, true)) {
            self::assertNull($view->getConfirmation());

            return;
        }
        self::assertNotNull($view->getConfirmation());
        $command = new RelinkCheckout(
            $this->host->getWorkspaceId(),
            $this->project->getId(),
            $this->host->getId(),
            $old->getId(),
            $this->actorId,
            self::ROOT,
            $path,
            $view->getConfirmation(),
            $case === 'stale-relink' ? $view->getRevision() + 1 : $view->getRevision(),
            CheckoutId::generate(),
            WorktreeId::generate()
        );
        self::assertEquals($command, RelinkCheckout::fromArray($command->toArray()));
        $order = new ArrayObject();
        $claimChanged = in_array($case, [
            'common-claim-after-preview', 'worktree-claim-after-preview', 'replacement-observation-after-preview',
            'remount-observation-after-preview'
        ], true);
        $archiveOnCandidate = $case === 'archive-during-relink';
        $observations = [];
        $stale = $claimChanged || $archiveOnCandidate
            || in_array($case, ['stale-relink', 'changed-impact', 'changed-move-impact'], true);
        $transactionalUnitOfWork = $this->createMock(TransactionalUnitOfWork::class);
        $transactionalUnitOfWork->expects($stale ? self::never() : self::once())
            ->method('commitTransactional')->willReturnCallback(
                static function (callable $effect) use ($order): void {
                    $effect();
                    $order->append('commit');
                }
            );
        $eventDispatcher = $this->createMock(EventDispatcher::class);
        $expected = new CheckoutRelinked(
            $this->project->getId(),
            $case === 'replacement' ? $command->getReplacementCheckoutId() : $old->getCheckout()->getId()
        );
        $reported = null;
        $eventDispatcher->expects(self::once())->method('trigger')->willReturnCallback(static function (
            CheckoutRelinked|CommandFailedEvent $event
        ) use (
            &$reported,
            $order,
            $expected
        ): void {
            $reported = $event;
            if ($event instanceof CommandFailedEvent) {
                throw new RuntimeException('Report unavailable.');
            }
            self::assertEquals($expected, $event);
            self::assertEquals($expected, CheckoutRelinked::fromArray($event->toArray()));
            self::assertSame(['commit'], $order->getArrayCopy());
        });
        if ($stale) {
            $this->expectException(ProjectConflict::class);
        }
        $handler = new RelinkCheckoutHandler(
            $reader,
            $projectRepository,
            $this->hostRepository(),
            $linkConfirmation,
            $checkoutRepository,
            $worktreeRepository,
            $this->createStub(CheckoutLinkAudit::class),
            $transactionalUnitOfWork,
            $eventDispatcher,
            $clock
        );
        $commandRouter = new InMemoryCommandRouter();
        $commandRouter->registerHandler($handler::commandRegistration(), $handler);
        try {
            new RoutingCommandBus($commandRouter)->execute($command);
        } catch (ProjectConflict $conflict) {
            if ($archiveOnCandidate) {
                self::assertSame('checkout_relink_refused', $conflict->getReason());
                self::assertSame([$path], $observations);
            }
            if ($claimChanged) {
                self::assertSame('physical_claim_conflict', $conflict->getReason());
            }
            self::assertInstanceOf(CommandFailedEvent::class, $reported);
            self::assertSame('Checkout relink failed.', $reported->getErrorMessage());
            $attempt = $reported->getCommand();
            $envelope = json_decode(CommandMessage::create($attempt)->toString(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame(['operation' => 'relink_checkout'], $envelope['payload']);
            self::assertEquals($attempt, CommandMessage::arrayDeserialize($envelope)->payload());
            throw $conflict;
        }
        self::assertInstanceOf(CheckoutRelinked::class, $reported);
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
        yield ['remount-observation-after-preview', 'confirmation_required', 'mount_reconfirmation_required'];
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
        yield 'archive-during-explain' => ['archive-during-explain', 'refused', 'relink_identity_unverified'];
        yield 'archive-during-relink' => ['archive-during-relink', 'confirmation_required', 'moved_link'];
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
        $repository->method('getById')->with($this->host->getWorkspaceId(), $this->project->getId())
            ->willReturnCallback(fn(): Project => $this->project);
        $repository->method('countActiveSourceOwners')->with($this->host->getWorkspaceId())
            ->willReturnCallback(
                static fn(WorkspaceId $scope, array $sources): int => $foreignClaim && $sources !== [] ? 2 : 0
            );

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
     * Composes the preview handler with a deterministic observation and claim facts
     */
    private function previewHandler(
        CheckoutObserver $observer,
        ?ProjectRepository $projectRepository = null,
        ?CheckoutLinkConfirmation $linkConfirmation = null,
        ?CheckoutRepository $checkoutRepository = null,
        ?WorktreeRepository $worktreeRepository = null
    ): PreviewCheckoutLinkHandler {
        $clock = new AccessClock();
        $clock->time = $this->now;

        return new PreviewCheckoutLinkHandler(
            new InspectCheckoutLink($observer),
            $projectRepository ?? $this->projectRepository(),
            $this->hostRepository(),
            $linkConfirmation ?? new CheckoutLinkConfirmation($clock, str_repeat('a', 32)),
            $checkoutRepository ?? $this->createStub(CheckoutRepository::class),
            $worktreeRepository ?? $this->createStub(WorktreeRepository::class)
        );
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
