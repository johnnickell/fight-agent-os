<?php

declare(strict_types=1);

namespace Tests\Unit\Workspace;

use App\Application\Workspace\Checkout\CheckoutObserver;
use App\Application\Workspace\Checkout\InspectCheckoutLink;
use App\Application\Workspace\Checkout\QueryHandler\PreviewCheckoutLinkHandler;
use App\Domain\Workspace\Checkout\CheckoutEvidence;
use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Checkout\CheckoutLinkOperationId;
use App\Domain\Workspace\Checkout\CheckoutSourceMatch;
use App\Domain\Workspace\Checkout\FirstLinkConfirmation;
use App\Domain\Workspace\Checkout\Query\PreviewCheckoutLink;
use App\Domain\Workspace\Host\Host;
use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Host\HostRepository;
use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Project\ProjectInputRejected;
use App\Domain\Workspace\Project\ProjectMetadata;
use App\Domain\Workspace\Project\ProjectRepository;
use App\Domain\Workspace\Project\ProjectSources;
use App\Domain\Workspace\Project\Query\GetProjectById;
use App\Domain\Workspace\Project\SourceDescriptor;
use App\Domain\Workspace\Workspace\WorkspaceId;
use App\Domain\Workspace\Worktree\WorktreeId;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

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
            'headKind'                   => 'branch'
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
        self::assertNull($this->prepare($reader));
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
            [null, false, 'observation_unavailable', false],
            [self::evidence(path: '/approved/other'), false, 'observation_unavailable', false],
            [self::evidence([self::REMOTE], marker: true), false, 'existing_marker_requires_reconciliation', false],
            [self::evidence(), false, 'no_approved_source_match', true],
            [self::evidence([self::REMOTE, $otherRemote]), true, 'other_project_source_requires_resolution', false]
        ];
        foreach ($cases as [$evidence, $foreignClaim, $reason, $canBind]) {
            $reader = $this->reader($evidence, $foreignClaim);
            $view = $reader->preview(
                $this->host->workspaceId,
                $this->project->id,
                $this->host->id,
                self::ROOT,
                self::PATH
            );
            self::assertSame($reason, $view->reason);
            self::assertSame($canBind, $this->prepare($reader) !== null);
        }
    }

    /**
     * Re-observes the same checkout and refuses drift, a changed actor, expiry and a changed retry key
     */
    public function testExactBindingAndFreshObservation(): void
    {
        $otherRemote = ['name' => 'upstream', 'kind' => 'url', 'locator' => 'https://example.test/fork'];
        $operationId = CheckoutLinkOperationId::generate();
        $checkoutId = CheckoutId::generate();
        $worktreeId = WorktreeId::generate();
        $confirmation = $this->reader(self::evidence([self::REMOTE, $otherRemote]))->prepareBinding(
            $this->host->workspaceId,
            $this->project->id,
            $this->host->id,
            self::ROOT,
            self::PATH,
            $this->actorId,
            $operationId,
            $checkoutId,
            $worktreeId,
            'one-request',
            $this->now
        );
        self::assertNotNull($confirmation);
        self::assertSame($operationId, $confirmation->operationId);
        self::assertSame($checkoutId, $confirmation->checkoutId);
        self::assertSame($worktreeId, $confirmation->worktreeId);
        self::assertSame('13:10:00', $confirmation->expiresAt->format('H:i:s'));
        $remotes = [$otherRemote, self::REMOTE];
        $sameFacts = self::evidence($remotes);
        $driftedEvidence = [
            self::evidence($remotes, marker: true),
            self::evidence($remotes, rootObservation: 'mount drift'),
            self::evidence($remotes, objectObservation: 'object drift')
        ];
        $cases = [
            [$sameFacts, $this->actorId, 'one-request', '+599 seconds', false, true],
            [$sameFacts, $this->actorId, 'one-request', '+600 seconds', false, false],
            [$sameFacts, $this->actorId, 'one-request', '-1 second', false, false],
            [$sameFacts, $this->actorId, 'different-request', '+1 second', false, false],
            [$sameFacts, UserId::generate(), 'one-request', '+1 second', false, false],
            [$sameFacts, $this->actorId, 'one-request', '+1 second', true, false],
            [self::evidence([self::REMOTE]), $this->actorId, 'one-request', '+1 second', false, false],
            [null, $this->actorId, 'one-request', '+1 second', false, false]
        ];
        foreach ($driftedEvidence as $drifted) {
            $cases[] = [$drifted, $this->actorId, 'one-request', '+1 second', false, false];
        }
        foreach ($cases as [$evidence, $actor, $key, $time, $foreignClaim, $matches]) {
            self::assertSame($matches, $this->reader($evidence, $foreignClaim)->matchesBinding(
                $confirmation,
                $this->host->workspaceId,
                $this->project->id,
                $this->host->id,
                self::ROOT,
                self::PATH,
                $actor,
                $key,
                $this->now->modify($time)
            ));
        }
        $project = $this->project;
        $revised = Project::reconstitute(
            $project->id,
            $project->workspaceId,
            $project->metadata,
            $project->sources,
            $project->createdBy,
            $project->updatedBy,
            $project->createdAt,
            $project->updatedAt,
            $project->metadataRevision,
            $project->sourceRevision + 1,
            $project->lifecycleRevision
        );
        self::assertFalse($confirmation->matches(
            $this->actorId,
            $revised,
            $this->host,
            $sameFacts,
            CheckoutSourceMatch::SELECTED_PROJECT,
            'one-request',
            $this->now
        ));
    }

    /**
     * Refuses binding for an invalid private operation subject
     */
    public function testInvalidIdempotencyKeyRefusesBinding(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->prepare($this->reader(self::evidence()), '');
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
     * Prepares a private comparison under trusted in-process admission for this test
     */
    private function prepare(InspectCheckoutLink $reader, string $key = 'one-request'): ?FirstLinkConfirmation
    {
        return $reader->prepareBinding(
            $this->host->workspaceId,
            $this->project->id,
            $this->host->id,
            self::ROOT,
            self::PATH,
            $this->actorId,
            CheckoutLinkOperationId::generate(),
            CheckoutId::generate(),
            WorktreeId::generate(),
            $key,
            $this->now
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
        string $objectObservation = 'observed objects and owners'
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
            'branch'
        );
    }
}
