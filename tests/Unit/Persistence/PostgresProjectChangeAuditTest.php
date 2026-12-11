<?php

declare(strict_types=1);

namespace Tests\Unit\Persistence;

use App\Adapter\Persistence\Workspace\Project\PostgresProjectChangeAudit;
use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Project\ProjectLifecycle;
use App\Domain\Workspace\Project\ProjectMetadata;
use App\Domain\Workspace\Project\ProjectSources;
use App\Domain\Workspace\Project\SourceChangeReason;
use App\Domain\Workspace\Project\SourceDescriptor;
use App\Domain\Workspace\Workspace\WorkspaceId;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Query\QueryBuilder;
use Doctrine\DBAL\Result;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use LogicException;
use PHPUnit\Framework\TestCase;

/**
 * Protects retained Project transition attribution and safe facts
 */
final class PostgresProjectChangeAuditTest extends TestCase
{
    /**
     * Records exact transition facts and projects them back from PostgreSQL's unordered JSON objects
     */
    public function testAuditRoundTrip(): void
    {
        $actor = UserId::generate();
        $at = new DateTimeImmutable('2026-12-07T15:00:00.123456Z');
        $before = $this->project($actor, $at);
        $sources = new ProjectSources(SourceDescriptor::fromInput([
            'type' => 'github_repository_v1', 'locator' => 'https://github.com/Team/Project.git'
        ]));
        $sourceChanged = $before->changeSource($sources, 1, 1, $actor, $at->modify('+1 second'));
        $archived = $sourceChanged->archive(1, false, $actor, $at->modify('+2 seconds'));
        $restored = $archived->restore(2, 2, $actor, $at->modify('+3 seconds'));
        $rows = [];
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->expects(self::exactly(3))->method('insert')->willReturnCallback(
            static function (string $table, array $row) use ($before, $actor, &$rows): int {
                self::assertSame('workspace_audit', $table);
                self::assertSame($before->getId()->toString(), $row['project_id']);
                self::assertSame($before->getWorkspaceId()->toString(), $row['workspace_id']);
                self::assertSame($actor->toString(), $row['actor_id']);
                self::assertSame('user', $row['actor_type']);
                $change = json_decode($row['project_change'], true, flags: JSON_THROW_ON_ERROR);
                if ($row['action'] === 'project_source_changed') {
                    $change['after']['primary'] = array_reverse($change['after']['primary'], true);
                }
                $rows[] = [...$row, 'project_change' => json_encode($change, JSON_THROW_ON_ERROR)];

                return 1;
            }
        );
        $connection->method('getDatabasePlatform')->willReturn(new PostgreSQLPlatform());
        $connection->method('createQueryBuilder')->willReturn(new QueryBuilder($connection));
        $connection->expects(self::once())->method('executeQuery')->with(
            self::stringContains('workspace_id = :workspace AND project_id = :project'),
            ['workspace' => $before->getWorkspaceId()->toString(), 'project' => $before->getId()->toString()]
        )->willReturnCallback(function () use (&$rows): Result {
            $result = $this->createStub(Result::class);
            $result->method('fetchAllAssociative')->willReturn(array_reverse($rows));

            return $result;
        });
        $audit = new PostgresProjectChangeAudit($connection);
        $audit->record($before, $sourceChanged, SourceChangeReason::LOCATOR_CHANGED);
        $audit->record($sourceChanged, $archived);
        $audit->record($archived, $restored);

        self::assertSame(
            ['project_source_changed', 'project_archived', 'project_restored'],
            array_column($rows, 'action')
        );
        [$restore, $archive, $change] = $audit->slice($before->getWorkspaceId(), $before->getId(), 0, 10);
        self::assertSame(
            [ProjectLifecycle::ARCHIVED, ProjectLifecycle::ACTIVE],
            [$restore->getBefore(), $restore->getAfter()]
        );
        self::assertSame(
            [ProjectLifecycle::ACTIVE, ProjectLifecycle::ARCHIVED],
            [$archive->getBefore(), $archive->getAfter()]
        );
        self::assertSame([1, 2], [$archive->getBeforeRevision(), $archive->getAfterRevision()]);
        self::assertSame([2, 3], [$restore->getBeforeRevision(), $restore->getAfterRevision()]);
        self::assertEquals($before->getSources(), $change->getBefore());
        self::assertEquals($sources, $change->getAfter());
        self::assertEquals($actor, $change->getActorId());
        self::assertEquals($sourceChanged->getUpdatedAt(), $change->getAt());
        self::assertSame(SourceChangeReason::LOCATOR_CHANGED, $change->getReason());
        self::assertNull($archive->getReason());
    }

    /**
     * Refuses to leave a success audit outside the Project transaction
     */
    public function testDetachedAuditDoesNotWrite(): void
    {
        $actor = UserId::generate();
        $at = new DateTimeImmutable('2026-12-07T15:00:00.123456Z');
        $before = $this->project($actor, $at);
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(false);
        $connection->expects(self::never())->method('insert');
        $this->expectException(LogicException::class);
        new PostgresProjectChangeAudit($connection)->record($before, $before->archive(1, false, $actor, $at));
    }

    /**
     * Supplies the original authoritative Project snapshot
     */
    private function project(UserId $actor, DateTimeImmutable $at): Project
    {
        return Project::register(
            ProjectId::generate(),
            WorkspaceId::generate(),
            new ProjectMetadata('Project', 'project'),
            new ProjectSources(),
            $actor,
            $at
        );
    }
}
