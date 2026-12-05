<?php

declare(strict_types=1);

namespace Tests\Unit\Workspace;

use App\Application\Workspace\Checkout\CheckoutLinkConfirmation;
use App\Application\Workspace\Checkout\CheckoutObserver;
use App\Application\Workspace\Checkout\InspectCheckoutLink;
use App\Application\Workspace\Checkout\QueryHandler\PreviewCheckoutLinkHandler;
use App\Domain\Workspace\Checkout\Checkout;
use App\Domain\Workspace\Checkout\CheckoutContinuity;
use App\Domain\Workspace\Checkout\CheckoutEvidence;
use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Checkout\Command\LinkCheckout;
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
use App\Domain\Workspace\Worktree\Worktree;
use App\Domain\Workspace\Worktree\WorktreeId;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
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
            $this->project->id,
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
            new GetProjectById($this->host->workspaceId, $this->project->id)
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
        $projects->expects(self::once())->method('getById')->with($wrongScope, $this->project->id)->willReturn(null);
        $reader = new InspectCheckoutLink($projects, $this->hostRepository(), $observer);

        $this->expectException(ResourceNotFound::class);
        $reader->preview($wrongScope, $this->project->id, $this->host->id, self::ROOT, self::PATH);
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
            $view = $reader->preview($this->host->workspaceId, $this->project->id, $hostId, $root, $path);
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
        $view = $reader->preview($this->host->workspaceId, $this->project->id, $this->host->id, self::ROOT, self::PATH);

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
                $this->project->id,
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
        $observer->method('observe')->willReturnOnConsecutiveCalls($original, $after);
        $reader = new InspectCheckoutLink($this->projectRepository(), $this->hostRepository(), $observer, $proofs);
        $proposal = $reader->preview(
            $this->host->workspaceId,
            $this->project->id,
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
            $this->project->id,
            $this->host->id,
            CheckoutId::generate(),
            WorktreeId::generate(),
            $actor,
            self::ROOT,
            self::PATH,
            $proposal->confirmation
        );
        self::assertEquals($command, LinkCheckout::fromArray($command->toArray()));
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
        foreach (['same', 'actor', 'remount', 'replacement', 'marker', 'source', 'unverified', 'expiry'] as $change) {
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
            $this->project->id,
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
        $checkout->requireMatches($this->project->id, $replacement);
        $this->expectException(ProjectConflict::class);
        $checkout->requireMatches(ProjectId::generate(), $replacement);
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
            str_repeat('c', 64)
        );
    }

    /**
     * Supplies a scoped Project repository with unexpected writes forbidden
     */
    private function projectRepository(bool $foreignClaim = false): ProjectRepository
    {
        $repository = $this->createMock(ProjectRepository::class);
        $repository->expects(self::never())->method('add');
        $repository->method('getById')->with($this->host->workspaceId, $this->project->id)->willReturn($this->project);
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
        ?CheckoutContinuity $continuity = null
    ): CheckoutEvidence {
        return new CheckoutEvidence(
            self::ROOT,
            '/approved',
            $path,
            '/approved/checkout/.git',
            '/approved/checkout/.git',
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
