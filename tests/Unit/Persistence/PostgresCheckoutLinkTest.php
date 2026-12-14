<?php

declare(strict_types=1);

namespace Tests\Unit\Persistence;

use App\Adapter\Persistence\Workspace\Checkout\PostgresCheckoutLinkAudit;
use App\Adapter\Persistence\Workspace\Checkout\PostgresCheckoutRepository;
use App\Adapter\Persistence\Workspace\Worktree\PostgresWorktreeRepository;
use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Project\Project;
use App\Domain\Workspace\Project\ProjectConflict;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Project\ProjectMetadata;
use App\Domain\Workspace\Project\ProjectSources;
use App\Domain\Workspace\Workspace\WorkspaceId;
use App\Domain\Workspace\Worktree\WorktreeId;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\PDO\Exception as PgSqlException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * Exercises the physical-link persistence mapping and recognized write conflicts
 */
final class PostgresCheckoutLinkTest extends TestCase
{
    /**
     * Retains shared Checkout IDs and distinct Worktree and designation facts
     */
    public function testReadLinks(): void
    {
        $row = $this->row();
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAssociative')->willReturnOnConsecutiveCalls(
            false,
            $row,
            false,
            array_replace($row, ['common_path_key' => null]),
            false,
            $row
        );
        $connection->method('fetchAllAssociative')->willReturn([$row, array_replace($row, ['designated' => false])]);
        $checkoutRepository = new PostgresCheckoutRepository($connection);
        $worktreeRepository = new PostgresWorktreeRepository($connection);
        $host = HostId::fromString($row['host_id']);
        $project = ProjectId::fromString($row['project_id']);
        $worktree = WorktreeId::fromString($row['worktree_id']);
        $absentCheckout = $checkoutRepository->at($host, $row['common_path']);
        self::assertNull($absentCheckout);
        $checkout = $checkoutRepository->at($host, $row['common_path']);
        self::assertNotNull($checkout);
        self::assertSame($row['id'], $checkout->getId()->toString());
        self::assertSame($row['common_identity'], $checkout->getCommonIdentity());
        self::assertSame($row['common_directory_identity'], $checkout->getCommonDirectoryIdentity());
        self::assertNull($checkoutRepository->observed($host, str_repeat('c', 64)));
        $retained = $checkoutRepository->observed($host, $row['common_identity']);
        self::assertNotNull($retained);
        self::assertTrue($retained->isSuperseded());
        self::assertEquals($checkout->getId(), $retained->getId());
        $absentWorktree = $worktreeRepository->get($project, $worktree);
        self::assertNull($absentWorktree);
        $linked = $worktreeRepository->get($project, $worktree);
        self::assertNotNull($linked);
        self::assertSame($row['worktree_id'], $linked->getId()->toString());
        self::assertEquals($checkout, $linked->getCheckout());
        self::assertSame($row['approval_identity'], $linked->getApprovalIdentity());
        self::assertTrue($linked->isDesignated());
        self::assertFalse($worktreeRepository->forProject($project)[1]->isDesignated());
    }

    /**
     * Surfaces claim, revision and missing selection conflicts without inventing successful writes
     *
     * @phpstan-param list<int> $counts
     */
    #[DataProvider('writeOutcomes')]
    public function testWrites(string $effect, array $counts, bool $conflicts): void
    {
        $row = $this->row();
        $connection = $this->createMock(Connection::class);
        $connection->method('fetchAssociative')->willReturn($row);
        $parameters = [];
        $connection->expects(self::exactly(count($counts)))->method('executeStatement')->willReturnCallback(
            static function (string $sql, array $values) use (&$counts, &$parameters): int {
                $parameters[] = $values;

                return array_shift($counts);
            }
        );
        $checkoutRepository = new PostgresCheckoutRepository($connection);
        $worktreeRepository = new PostgresWorktreeRepository($connection);
        $id = ProjectId::fromString($row['project_id']);
        $worktree = $worktreeRepository->get($id, WorktreeId::fromString($row['worktree_id']));
        self::assertNotNull($worktree);
        $project = Project::register(
            $id,
            WorkspaceId::fromString($row['workspace_id']),
            new ProjectMetadata('Project', 'project'),
            new ProjectSources(null),
            UserId::generate(),
            new DateTimeImmutable()
        );
        if ($conflicts) {
            $this->expectException(ProjectConflict::class);
        }
        match ($effect) {
            'checkout' => $checkoutRepository->add($worktree->getCheckout()),
            'worktree' => $worktreeRepository->add($worktree),
            'designation' => $worktreeRepository->designate($worktree),
            'supersede' => $checkoutRepository->supersede($worktree->getCheckout()),
            default => $checkoutRepository->advanceProjectRevision($project)
        };
        self::assertSame(match ($effect) {
            'checkout' => [[
                $row['id'], $row['workspace_id'], $row['project_id'], $row['host_id'],
                $row['common_path'], hash('sha256', $row['common_path']), $row['common_identity'],
                $row['common_directory_identity']
            ]],
            'worktree' => [[
                $row['worktree_id'], $row['project_id'], $row['host_id'], $row['id'], $row['root_locator'],
                $row['relative_path'], $row['worktree_path'], hash('sha256', $row['worktree_path']),
                $row['worktree_identity'], $row['approval_identity'], $row['directory_identity'],
                $row['id'], $row['worktree_identity']
            ]],
            'designation' => [[$row['project_id']], [$row['project_id'], $row['worktree_id']]],
            'supersede' => [[$row['id']]],
            default => [[
                $row['workspace_id'], $row['project_id'], $project->getCheckoutRevision(),
                $project->getMetadataRevision(), $project->getSourceRevision(), $project->getLifecycleRevision()
            ]]
        }, $parameters);
    }

    /**
     * Supplies winning and losing writes for each persisted effect
     *
     * @return iterable<array{string,list<int>,bool}>
     */
    public static function writeOutcomes(): iterable
    {
        foreach (['checkout', 'worktree', 'designation', 'revision', 'supersede'] as $effect) {
            yield $effect.' wins' => [$effect, $effect === 'designation' ? [1, 1] : [1], false];
            yield $effect.' loses' => [$effect, $effect === 'designation' ? [1, 0] : [0], true];
        }
    }

    /**
     * Maps observation conflicts without masking unrelated uniqueness failures
     *
     * @phpstan-param class-string<Throwable> $expected
     */
    #[DataProvider('checkoutClaimConstraints')]
    public function testCheckoutClaimFailure(string $constraint, string $expected): void
    {
        $connection = $this->createMock(Connection::class);
        $driver = new PgSqlException('duplicate key value violates unique constraint "'.$constraint.'"', '23505');
        $connection->expects(self::once())->method('executeStatement')->willThrowException(
            new UniqueConstraintViolationException($driver, null)
        );

        $this->expectException($expected);
        (new PostgresCheckoutRepository($connection))->add(PostgresCheckoutRepository::restore($this->row()));
    }

    /**
     * Distinguishes the common-directory claim from an unrelated identity collision
     *
     * @return iterable<array{string, class-string<Throwable>}>
     */
    public static function checkoutClaimConstraints(): iterable
    {
        yield ['uq_checkout_host_observation', ProjectConflict::class];
        yield ['checkouts_pkey', UniqueConstraintViolationException::class];
    }

    /**
     * Returns the typed holder of a Worktree location or observation, or no claim
     */
    public function testReadWorktreeClaims(): void
    {
        $host = HostId::generate();
        $claimant = WorktreeId::generate();
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchOne')->willReturn($claimant->toString(), false, $claimant->toString(), false);
        $worktreeRepository = new PostgresWorktreeRepository($connection);

        self::assertEquals($claimant, $worktreeRepository->locationClaimant($host, '/approved/claimed'));
        self::assertNull($worktreeRepository->locationClaimant($host, '/approved/unclaimed'));
        $checkout = CheckoutId::generate();
        self::assertEquals($claimant, $worktreeRepository->observed($checkout, str_repeat('a', 64)));
        self::assertNull($worktreeRepository->observed($checkout, str_repeat('b', 64)));
    }

    /**
     * Audits initial locators once, sibling links independently, and designation with actor attribution
     */
    public function testRequiredAudit(): void
    {
        $row = $this->row();
        $connection = $this->createMock(Connection::class);
        $connection->method('fetchAssociative')->willReturn($row);
        $worktree = new PostgresWorktreeRepository($connection)->get(
            ProjectId::fromString($row['project_id']),
            WorktreeId::fromString($row['worktree_id'])
        );
        self::assertNotNull($worktree);
        $actor = UserId::generate();
        $now = new DateTimeImmutable('2026-11-07T12:00:00.654321+00:00');
        $expected = [
            'checkout_linked', 'worktree_linked', 'worktree_linked', 'worktree_designated',
            'checkout_relinked', 'worktree_relinked', 'checkout_superseded'
        ];
        $connection->expects(self::exactly(count($expected)))->method('insert')->willReturnCallback(
            static function (string $table, array $record) use (&$expected, $row, $actor, $now): int {
                $action = array_shift($expected);
                $common = str_starts_with($action, 'checkout_');
                self::assertSame('checkout_link_history', $table);
                self::assertSame([
                    'worktree_id'     => $row['worktree_id'],
                    'actor_id'        => $actor->toString(),
                    'action'          => $action,
                    'locator'         => $row[$common ? 'common_path' : 'worktree_path'],
                    'evidence_digest' => $row[$common ? 'common_identity' : 'worktree_identity'],
                    'root_locator'    => $row['root_locator'],
                    'relative_path'   => $row['relative_path'],
                    'occurred_at'     => $now->format('Y-m-d H:i:s.uP')
                ], $record);

                return 1;
            }
        );
        $audit = new PostgresCheckoutLinkAudit($connection);
        $audit->linked($worktree, true, $actor, $now);
        $audit->linked($worktree, false, $actor, $now);
        $audit->designated($worktree, $actor, $now);
        $audit->relinked($worktree, $actor, $now);
        $audit->superseded($worktree, $actor, $now);
    }

    /**
     * Reads recent history for one Project without returning private locators or fingerprints
     */
    public function testRecentAuditReturnsSafeHistory(): void
    {
        $row = $this->row();
        $at = new DateTimeImmutable('2026-11-07T12:00:00.654321+00:00');
        $actor = UserId::generate();
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('fetchAllAssociative')
            ->with(self::stringContains('WHERE w.project_id = ?'), [$row['project_id']])
            ->willReturn([array_replace($row, [
                'checkout_id' => $row['id'],
                'actor_id'    => $actor->toString(),
                'action'      => 'checkout_superseded',
                'occurred_at' => $at->format('Y-m-d H:i:s.uP')
            ])]);
        $history = new PostgresCheckoutLinkAudit($connection)->recent(ProjectId::fromString($row['project_id']));

        self::assertCount(1, $history);
        self::assertEquals([
            CheckoutId::fromString($row['id']), WorktreeId::fromString($row['worktree_id']), $actor,
            'checkout_superseded', $at, $row['root_locator'], $row['relative_path']
        ], [
            $history[0]->getCheckoutId(),
            $history[0]->getWorktreeId(),
            $history[0]->getActorId(),
            $history[0]->getAction(),
            $history[0]->getOccurredAt(),
            $history[0]->getRootLocator(),
            $history[0]->getRelativePath()
        ]);
    }

    /**
     * Moves only scoped locators and reports lost claims instead of a successful relink
     */
    #[DataProvider('relinkOutcomes')]
    public function testRelinkWrites(bool $checkout, string $outcome): void
    {
        $row = $this->row();
        $connection = $this->createMock(Connection::class);
        $repository = new PostgresWorktreeRepository($connection);
        $connection->method('fetchAssociative')->willReturn($row);
        $worktree = $repository->get(
            ProjectId::fromString($row['project_id']),
            WorktreeId::fromString($row['worktree_id'])
        );
        self::assertNotNull($worktree);
        if ($checkout) {
            $statement = $connection->expects(self::once())->method('update')->with('checkouts', [
                'common_path'               => $row['common_path'],
                'common_path_key'           => hash('sha256', $row['common_path']),
                'common_identity'           => $row['common_identity'],
                'common_directory_identity' => $row['common_directory_identity']
            ], ['id' => $row['id'], 'project_id' => $row['project_id']]);
        } else {
            $statement = $connection->expects(self::once())->method('executeStatement')->with(
                self::stringContains('WHERE id = ? AND checkout_id = ?'),
                [
                    $row['root_locator'], $row['relative_path'], $row['worktree_path'],
                    hash('sha256', $row['worktree_path']), $row['worktree_identity'], $row['approval_identity'],
                    $row['directory_identity'], $row['worktree_id'], $row['id'], $row['id'], $row['worktree_id'],
                    $row['worktree_identity']
                ]
            );
        }
        if ($outcome === 'duplicate') {
            $statement->willThrowException(new UniqueConstraintViolationException(
                new PgSqlException('claim', '23505'),
                null
            ));
        } else {
            $statement->willReturn($outcome === 'applied' ? 1 : 0);
        }
        if ($outcome !== 'applied') {
            $this->expectException(ProjectConflict::class);
        }
        if ($checkout) {
            new PostgresCheckoutRepository($connection)->relink($worktree->getCheckout());
        } else {
            $repository->relink($worktree);
        }
    }

    /**
     * Supplies the conditional write and uniqueness outcomes for both physical claims
     *
     * @return iterable<array{bool,string}>
     */
    public static function relinkOutcomes(): iterable
    {
        foreach ([true, false] as $checkout) {
            foreach (['applied', 'absent', 'duplicate'] as $outcome) {
                yield [$checkout, $outcome];
            }
        }
    }

    /**
     * Releases a superseded Checkout's path claims without changing Worktree history or designation
     */
    public function testReleaseLocationsClearsOnlyClaims(): void
    {
        $checkoutId = CheckoutId::generate();
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('update')->with(
            'worktrees',
            ['worktree_path_key' => null],
            ['checkout_id' => $checkoutId->toString()]
        )->willReturn(2);

        new PostgresWorktreeRepository($connection)->releaseLocations($checkoutId);
    }

    /**
     * Supplies one private physical-link record
     *
     * @return array{id: string, workspace_id: string, project_id: string, host_id: string, common_path: string,
     *     common_identity: string, common_directory_identity: string, common_path_key: string,
     *     worktree_id: string, root_locator: string,
     *     relative_path: string,
     *     worktree_path: string, worktree_identity: string, approval_identity: string, directory_identity: string,
     *     designated: bool}
     */
    private function row(): array
    {
        return [
            'id'                        => CheckoutId::generate()->toString(),
            'workspace_id'              => WorkspaceId::generate()->toString(),
            'project_id'                => ProjectId::generate()->toString(),
            'host_id'                   => HostId::generate()->toString(),
            'common_path'               => '/approved/primary/.git',
            'common_identity'           => str_repeat('a', 64),
            'common_directory_identity' => str_repeat('e', 64),
            'common_path_key'           => hash('sha256', '/host/project/.git'),
            'worktree_id'               => WorktreeId::generate()->toString(),
            'root_locator'              => 'root:approved',
            'relative_path'             => 'linked',
            'worktree_path'             => '/approved/linked',
            'worktree_identity'         => str_repeat('b', 64),
            'approval_identity'         => str_repeat('c', 64),
            'directory_identity'        => str_repeat('d', 64),
            'designated'                => true
        ];
    }
}
