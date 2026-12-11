<?php

declare(strict_types=1);

namespace Tests\Unit\Workspace;

use App\Application\Workspace\Project\ProjectArchiveReferences;
use App\Application\Workspace\Project\ProjectReferenceOwner;
use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\ProjectConflict;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Project\ProjectInputRejected;
use App\Domain\Workspace\Project\ProjectMetadata;
use App\Domain\Workspace\Project\ProjectSources;
use App\Domain\Workspace\Project\SourceDescriptor;
use App\Domain\Workspace\Workspace\WorkspaceId;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Exercises source and lifecycle decisions independently of persistence and HTTP admission
 */
final class ProjectLifecycleTest extends TestCase
{
    /**
     * Preserves associations and advances only the revision of the requested change
     */
    public function testRetainsIdentityAndIndependentRevisions(): void
    {
        $project = self::project();
        $actor = UserId::generate();
        $now = new DateTimeImmutable('2026-12-07T17:00:00+00:00');
        $archived = $project->archive(1, false, $actor, $now);
        $replacement = new ProjectSources(self::source('fork'), [self::source('mirror')], self::source('original'));
        $changed = $archived->changeSource($replacement, 1, 2, $actor, $now);
        $restored = $changed->restore(2, 2, $actor, $now);
        self::assertTrue($project->isActive());
        self::assertFalse($archived->isActive());
        self::assertFalse($changed->isActive());
        self::assertTrue($restored->isActive());
        self::assertSame($project->getId(), $restored->getId());
        self::assertSame($project->getDisplayName(), $restored->getDisplayName());
        self::assertSame($project->getSlug(), $restored->getSlug());
        self::assertSame($project->getCreatedBy(), $restored->getCreatedBy());
        self::assertSame($actor, $restored->getUpdatedBy());
        self::assertSame($project->getCheckoutRevision(), $restored->getCheckoutRevision());
        self::assertSame([1, 2, 3], [
            $restored->getMetadataRevision(), $restored->getSourceRevision(), $restored->getLifecycleRevision()
        ]);
        self::assertSame($replacement, $restored->getSources());
        self::assertEquals($replacement, ProjectSources::fromArray($replacement->toArray()));
        self::assertCount(2, $restored->getSources()->all());
        self::assertTrue($restored->claimsSource(self::source('mirror')));
        self::assertFalse($restored->claimsSource(self::source('original')));
        self::assertTrue($restored->matchesUpstream(self::source('original')));
    }

    /**
     * Rejects stale state, already applied transitions and nonterminal downstream work
     */
    #[DataProvider('conflicts')]
    public function testRefusesConflictingTransitions(string $operation, string $expected): void
    {
        $project = self::project();
        $actor = $project->getUpdatedBy();
        $now = $project->getUpdatedAt();
        try {
            match ($operation) {
                'archive with dependency'     => $project->archive(1, true, $actor, $now),
                'archive stale'               => $project->archive(2, false, $actor, $now),
                'restore active'              => $project->restore(1, 1, $actor, $now),
                'restore stale source'        => $project->restore(1, 2, $actor, $now),
                'change stale source'         => $project->changeSource(new ProjectSources(), 2, 1, $actor, $now),
                'change stale lifecycle'      => $project->changeSource(new ProjectSources(), 1, 2, $actor, $now),
                default => throw new LogicException('Unknown test operation')
            };
            self::fail('Expected a Project conflict');
        } catch (ProjectConflict $conflict) {
            self::assertSame($expected, $conflict->getReason());
        }
    }

    /**
     * Supplies independent lifecycle and source refusal reasons
     *
     * @return iterable<array{string, string}>
     */
    public static function conflicts(): iterable
    {
        yield ['archive with dependency', 'project_in_use'];
        yield ['archive stale', 'lifecycle_revision'];
        yield ['restore active', 'lifecycle_revision'];
        yield ['restore stale source', 'source_revision'];
        yield ['change stale source', 'source_revision'];
        yield ['change stale lifecycle', 'source_revision'];
    }

    /**
     * Disallows using the same descriptor as both an equivalent claim and an upstream relationship
     */
    public function testRejectsAnUpstreamClaimedAsEquivalent(): void
    {
        $this->expectException(ProjectInputRejected::class);
        new ProjectSources(self::source('fork'), [self::source('same')], self::source('same'));
    }

    /**
     * Checks real downstream owners only and reports any nonterminal reference
     */
    public function testArchiveReferencesUseInstalledOwners(): void
    {
        $project = self::project();
        $empty = $this->createMock(ProjectReferenceOwner::class);
        $empty->expects(self::exactly(2))->method('hasNonterminalReferences')->with($project->getId())
            ->willReturn(false);
        $open = $this->createMock(ProjectReferenceOwner::class);
        $open->expects(self::once())->method('hasNonterminalReferences')->with($project->getId())->willReturn(true);
        self::assertFalse(new ProjectArchiveReferences([$empty])->hasOpen($project->getId()));
        self::assertTrue(new ProjectArchiveReferences([$empty, $open])->hasOpen($project->getId()));
    }

    /**
     * Creates an active Project for the decisions under test
     */
    private static function project(): Project
    {
        return Project::register(
            ProjectId::generate(),
            WorkspaceId::generate(),
            new ProjectMetadata('Sample Project', 'sample-project'),
            new ProjectSources(self::source('original')),
            UserId::generate(),
            new DateTimeImmutable('2026-12-07T16:00:00+00:00')
        );
    }

    /**
     * Normalizes one invented network descriptor
     */
    private static function source(string $name): SourceDescriptor
    {
        return SourceDescriptor::fromInput(['type' => 'git_network_v1', 'locator' => 'https://example.test/'.$name]);
    }
}
