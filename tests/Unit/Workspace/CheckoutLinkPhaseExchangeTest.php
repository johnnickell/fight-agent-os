<?php

declare(strict_types=1);

namespace Tests\Unit\Workspace;

use App\Adapter\Console\CheckoutExecutorAdmission;
use App\Adapter\Console\CheckoutLinkPhaseCommand;
use App\Adapter\Console\CheckoutLinkPhaseExchange;
use App\Adapter\Http\Api\V1\Projects\ProjectWorkspaceAdmission;
use App\Adapter\Security\AccessToken\AuthenticateAccessToken;
use App\Application\Authorization\PermissionGuard;
use App\Application\Workspace\Checkout\View\CheckoutLinkConfirmationView;
use App\Application\Workspace\Checkout\View\CheckoutLinkStatus;
use App\Application\Workspace\Workspace\View\WorkspaceView;
use App\Domain\Authorization\InstallationManagedPolicy;
use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Checkout\CheckoutLinkConflict;
use App\Domain\Workspace\Checkout\CheckoutLinkJournal;
use App\Domain\Workspace\Checkout\CheckoutLinkOperationId;
use App\Domain\Workspace\Checkout\CheckoutLinkProposalId;
use App\Domain\Workspace\Checkout\CheckoutLinkRequest;
use App\Domain\Workspace\Checkout\CheckoutLinkReservation;
use App\Domain\Workspace\Checkout\CheckoutLinkResult;
use App\Domain\Workspace\Checkout\CheckoutSourceMatch;
use App\Domain\Workspace\Checkout\Command\PrepareCheckoutLink;
use App\Domain\Workspace\Checkout\Query\GetCheckoutLinkConfirmation;
use App\Domain\Workspace\Checkout\Query\GetCheckoutLinkResult;
use App\Domain\Workspace\Checkout\RetainedCheckoutLink;
use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Workspace\Query\FindInitialWorkspace;
use App\Domain\Workspace\Workspace\WorkspaceId;
use App\Domain\Workspace\Worktree\WorktreeId;
use Fight\AccessControl\Application\AccessControl\Authorization\Service\AuthoritativePrincipalResolver;
use Fight\AccessControl\Domain\AccessControl\Permission\Permission;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionId;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionName;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionRepository;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionTier;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshCredential;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSession;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionRepository;
use Fight\AccessControl\Domain\AccessControl\Role\Role;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRepository;
use Fight\AccessControl\Domain\AccessControl\User\PasswordHash;
use Fight\AccessControl\Domain\AccessControl\User\User;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserRepository;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Fight\Common\Application\Error\Exception\PermissionDenied;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\Support\AccessTokens;

/**
 * Checks the independently current authorities and exact subject of the private link exchange
 */
final class CheckoutLinkPhaseExchangeTest extends TestCase
{
    private string $file;
    /** @var non-empty-string */
    private string $secretKey;
    private string $revision;
    private string $enrollmentRevision;
    private string $challenge;
    private string $token;
    private CheckoutLinkRequest $request;
    private CheckoutLinkPhaseExchange $exchange;
    private string $publicKey;
    private ?PrepareCheckoutLink $prepared = null;
    private ?RetainedCheckoutLink $nativeProposal = null;
    private bool $link = true;
    private bool $revoked = false;
    private ?CheckoutLinkResult $result = null;
    private int $lookups = 0;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $fixture = new AccessTokens();
        $now = $fixture->clock->now();
        $this->challenge = bin2hex(random_bytes(32));
        $this->revision = bin2hex(random_bytes(16));
        $this->enrollmentRevision = bin2hex(random_bytes(16));
        $this->request = $request = new CheckoutLinkRequest(
            WorkspaceId::generate(),
            ProjectId::generate(),
            HostId::generate(),
            UserId::generate(),
            'root:fixtures',
            'private-worktree',
            'key',
            CheckoutLinkProposalId::generate(),
            CheckoutLinkOperationId::generate(),
            CheckoutId::generate(),
            WorktreeId::generate(),
            $now
        );
        $file = tempnam(sys_get_temp_dir(), 'checkout-executor-');
        self::assertIsString($file);
        $this->file = $file;
        $keys = sodium_crypto_sign_keypair();
        $this->secretKey = sodium_crypto_sign_secretkey($keys);
        $this->publicKey = bin2hex(sodium_crypto_sign_publickey($keys));
        $this->storeGrant();

        $roleId = RoleId::fromString(InstallationManagedPolicy::SUPER_ADMIN_ROLE_ID);
        $user = User::invite($request->actorId, EmailAddress::fromString('phase@example.test'), $now);
        $user->activate(PasswordHash::fromString(password_hash('test-only', PASSWORD_BCRYPT)), $now);
        $user->assignRole($roleId, $now);
        $session = RefreshSession::start(
            RefreshSessionId::generate(),
            $user->getId(),
            RefreshCredential::fromString(bin2hex(random_bytes(32))),
            $now,
            $now->modify('+1 day'),
            $now->modify('+2 days'),
            1,
            false
        );
        $claims = $fixture->claims();
        $claims['sub'] = $user->getId()->toString();
        $claims['sid'] = $session->getId()->toString();
        $this->token = $fixture->signed(json_encode($claims, JSON_THROW_ON_ERROR));
        $users = $this->createStub(UserRepository::class);
        $users->method('getById')->willReturn($user);
        $sessions = $this->createStub(RefreshSessionRepository::class);
        $sessions->method('getById')->willReturnCallback(fn() => $this->revoked ? $session->revoke() : $session);
        $read = Permission::defineManaged(
            PermissionId::generate(),
            PermissionName::fromString('READ_PROJECTS'),
            PermissionTier::ADMIN_SAFE,
            $now
        );
        $link = Permission::defineManaged(
            PermissionId::generate(),
            PermissionName::fromString('LINK_PROJECT_CHECKOUTS'),
            PermissionTier::SUPER_ADMIN_ONLY,
            $now
        );
        $without = Role::defineManaged($roleId, RoleName::fromString(Role::SUPER_ADMIN_NAME), [$read->getId()], $now);
        $with = Role::defineManaged(
            $roleId,
            RoleName::fromString(Role::SUPER_ADMIN_NAME),
            [$read->getId(), $link->getId()],
            $now
        );
        $roles = $this->createStub(RoleRepository::class);
        $roles->method('getById')->willReturnCallback(fn() => $this->link ? $with : $without);
        $roles->method('getByName')->willReturnCallback(fn() => $this->link ? $with : $without);
        $roles->method('getByIds')->willReturnCallback(fn() => [$this->link ? $with : $without]);
        $permissions = $this->createStub(PermissionRepository::class);
        $permissions->method('getByIds')->willReturnCallback(fn() => $this->link ? [$read, $link] : [$read]);
        $queries = $this->createStub(QueryBus::class);
        $queries->method('fetch')->willReturnCallback(function (object $query) use ($request, $now) {
            if ($query instanceof FindInitialWorkspace) {
                return new WorkspaceView($request->workspaceId, $now);
            }
            if ($query instanceof GetCheckoutLinkConfirmation) {
                self::assertEquals($request->operationId, $query->subject->operation);
                self::assertNotNull($this->nativeProposal);

                return new CheckoutLinkConfirmationView(
                    $request->operationId,
                    $request->hostId,
                    $this->nativeProposal->fingerprint(),
                    $this->nativeProposal->expiresAt,
                    $this->nativeProposal->confirmedAt,
                    $request->rootLocator,
                    $request->relativePath,
                    'private-worktree/.git',
                    'branch',
                    CheckoutSourceMatch::NO_MATCH,
                    0,
                    0
                );
            }
            self::assertInstanceOf(GetCheckoutLinkResult::class, $query);
            self::assertSame($request, $query->request);

            return new CheckoutLinkStatus($request->operationId, $this->result);
        });
        $journal = $this->createStub(CheckoutLinkJournal::class);
        $journal->method('findNativeProposal')->willReturnCallback(fn() => $this->nativeProposal);
        $journal->method('findAdmittedOperation')->willReturnCallback(function (
            WorkspaceId $workspace,
            UserId $actor,
            CheckoutLinkOperationId $operation
        ) use (
            $request,
            $now
): ?RetainedCheckoutLink {
            ++$this->lookups;
            if (
                !$workspace->equals($request->workspaceId) || !$actor->equals($request->actorId)
                || !$operation->equals($request->operationId)
            ) {
                return null;
            }

            return new RetainedCheckoutLink(
                $request,
                $now,
                $now->modify('+10 minutes'),
                'binding',
                $this->result === null,
                new CheckoutLinkReservation(
                    $operation,
                    $request->checkoutId,
                    $request->worktreeId,
                    '/private/.git',
                    '/private',
                    1,
                    'marker'
                ),
                $this->result
            );
        });
        $commands = $this->createStub(CommandBus::class);
        $commands->method('execute')->willReturnCallback(function (PrepareCheckoutLink $command): void {
            $this->prepared = $command;
        });
        $this->exchange = new CheckoutLinkPhaseExchange(
            new CheckoutExecutorAdmission($file),
            new AuthenticateAccessToken($fixture->jwt, $users, $sessions, $fixture->clock),
            new AuthoritativePrincipalResolver($users, $sessions, $roles, $permissions, $fixture->clock),
            new PermissionGuard(),
            new ProjectWorkspaceAdmission($queries, $users, $roles),
            $journal,
            $queries,
            $commands,
            $fixture->clock
        );
    }

    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        if (isset($this->file) && is_file($this->file)) {
            unlink($this->file);
        }
    }

    /**
     * Holds both authorized physical phases and returns only the same safe original result after a lost response
     */
    public function testOriginalStatusAfterInterruptedPhase(): void
    {
        foreach (['publish', 'finalize'] as $phase) {
            self::assertSame(
                ['status' => 'held', 'reason' => 'physical_boundary_unqualified'],
                $this->exchange->respond($this->challenge, $this->frame($phase))
            );
        }
        $request = $this->request;
        self::assertSame(
            ['operation_id' => $request->operationId->toString(), 'status' => 'pending'],
            $this->exchange->respond($this->challenge, $this->frame('status'))
        );
        $this->result = new CheckoutLinkResult(
            $request->operationId,
            $request->projectId,
            $request->hostId,
            $request->checkoutId,
            $request->worktreeId,
            1
        );
        $this->exchange->respond($this->challenge, $this->frame('status')); // Acknowledgement discarded.
        $this->challenge = bin2hex(random_bytes(32));
        self::assertSame([
            'operation_id' => $request->operationId->toString(),
            'status'       => 'complete',
            'checkout_id'  => $request->checkoutId->toString(),
            'worktree_id'  => $request->worktreeId->toString(),
            'generation'   => 1
        ], $this->exchange->respond($this->challenge, $this->frame('status')));
    }

    /**
     * Rechecks the native enrollment, original human credentials and link permission independently
     *
     * @phpstan-param class-string<\Throwable> $failure
     */
    #[DataProvider('refusals')]
    public function testRefusesSubstitution(string $case, string $failure, int $lookups): void
    {
        self::assertSame('held', $this->exchange->respond($this->challenge, $this->frame('publish'))['status']);
        $frame = match ($case) {
            'phase' => str_replace('"publish"', '"finalize"', $this->frame('publish')),
            'project' => $this->frame('finalize', [2 => ProjectId::generate()->toString()]),
            'operation' => $this->frame('finalize', [4 => CheckoutLinkOperationId::generate()->toString()]),
            'generation' => $this->frame('finalize', [5 => 2]),
            'root' => $this->frame('finalize', [6 => 'root:copied']),
            'revision' => $this->frame('finalize', [7 => bin2hex(random_bytes(16))]),
            'actor' => $this->frame('finalize', [8 => 'substituted-human-token']),
            'extra-evidence' => '["finalize",{"marker":"claim"}]',
            'bad-signature' => substr($this->frame('finalize'), 0, -4).'q"]',
            default => $this->frame('finalize')
        };
        match ($case) {
            'challenge' => $this->challenge = bin2hex(random_bytes(32)),
            'enrollment' => unlink($this->file),
            'withdrawn' => $this->storeGrant('withdrawn'),
            'reapproved' => $this->storeGrant('reapproved'),
            'reenrolled' => $this->storeGrant('reenrolled'),
            'legacy-config' => $this->storeGrant('legacy-config'),
            'ambiguous' => $this->storeGrant('ambiguous'),
            'bad-key' => $this->storeGrant('bad-key'),
            'wrong-key' => $this->storeGrant('wrong-key'),
            'oversized-grants' => file_put_contents($this->file, str_repeat('x', 65537)),
            'bad-signature' => null,
            'session' => $this->revoked = true,
            'permission' => $this->link = false,
            default => null
        };
        try {
            $this->exchange->respond($this->challenge, $frame);
            self::fail('Invalid phase admitted.');
        } catch (CheckoutLinkConflict | AuthenticationRequired | PermissionDenied $error) {
            self::assertInstanceOf($failure, $error);
            self::assertSame($lookups, $this->lookups);
        }
    }

    /**
     * Lists independent admission failures and which reach the exact journal lookup
     *
     * @return iterable<string, array{string, class-string<\Throwable>, int}>
     */
    public static function refusals(): iterable
    {
        $conflicts = [
            'phase', 'challenge', 'enrollment', 'withdrawn', 'reapproved', 'reenrolled', 'legacy-config', 'ambiguous',
            'bad-key', 'wrong-key', 'oversized-grants', 'bad-signature', 'generation', 'root', 'revision',
            'extra-evidence'
        ];
        foreach ($conflicts as $case) {
            yield $case => [$case, CheckoutLinkConflict::class, 1];
        }
        foreach (['project', 'operation'] as $case) {
            yield $case => [$case, CheckoutLinkConflict::class, 2];
        }
        yield 'actor' => ['actor', AuthenticationRequired::class, 1];
        yield 'session' => ['session', AuthenticationRequired::class, 1];
        yield 'permission' => ['permission', PermissionDenied::class, 1];
    }

    /**
     * Prepares one exact operation using independently verified human attribution and signed observations
     */
    public function testObserveBindsCurrentRootAndOriginalOperation(): void
    {
        $request = $this->request;
        $facts = $this->nativeFacts();
        $reply = $this->exchange->respond($this->challenge, $this->frame('observe', [], $facts), $request->operationId);
        self::assertSame('prepared', $reply['status']);
        self::assertNotNull($this->prepared);
        self::assertEquals($request->actorId, $this->prepared->request->actorId);
        self::assertEquals($request->operationId, $this->prepared->request->operationId);
        self::assertSame($facts, $this->prepared->request->native?->facts());
    }

    /**
     * Requires the operation generated for this observation challenge
     */
    public function testObserveRejectsUnissuedOperation(): void
    {
        $this->expectException(CheckoutLinkConflict::class);
        $this->exchange->respond(
            $this->challenge,
            $this->frame('observe', [], []),
            CheckoutLinkOperationId::generate()
        );
    }

    /**
     * Reads current native proposal consent without enabling a writer or accepting a different grant
     */
    public function testPublishHoldsEvenAfterNativeConfirmation(): void
    {
        $request = $this->request;
        $facts = $this->nativeFacts();
        $this->exchange->respond($this->challenge, $this->frame('observe', [], $facts), $request->operationId);
        self::assertNotNull($this->prepared);
        $prepared = $this->prepared->request;
        foreach ([null, $request->issuedAt] as $approved) {
            $this->nativeProposal = new RetainedCheckoutLink(
                $prepared,
                $request->issuedAt,
                $request->issuedAt->modify('+10 minutes'),
                'binding',
                false,
                confirmedAt: $approved
            );
            $reply = $this->exchange->respond($this->challenge, $this->frame('publish'));
            self::assertSame('held', $reply['status']);
            self::assertSame(
                $approved === null ? 'human_confirmation_required' : 'physical_boundary_unqualified',
                $reply['reason']
            );
        }
        $this->nativeProposal = new RetainedCheckoutLink(
            CheckoutLinkRequest::fromArray(array_replace($prepared->toArray(), [
                'native' => array_replace($facts, [3 => [2, 3, 4]])
            ])),
            $request->issuedAt,
            $request->issuedAt->modify('+10 minutes'),
            'different binding',
            false
        );
        $this->expectException(CheckoutLinkConflict::class);
        $this->exchange->respond($this->challenge, $this->frame('publish'));
    }

    /**
     * Rejects a valid signature over evidence from the wrong physical root
     */
    public function testObserveRejectsDifferentRootIdentity(): void
    {
        $facts = $this->nativeFacts();
        $facts[3] = [2, 3, 4];
        $this->expectException(CheckoutLinkConflict::class);
        try {
            $this->exchange->respond(
                $this->challenge,
                $this->frame('observe', [], array_values($facts)),
                $this->request->operationId
            );
        } finally {
            self::assertNull($this->prepared);
        }
    }

    /**
     * Treats EOF and a malformed foreground frame as safe refusals without echoing input
     */
    public function testInterruptedOrMalformedStdin(): void
    {
        foreach ([[], ['["private-value"'], [str_repeat('x', 32769)]] as $lines) {
            $tester = new CommandTester(new CheckoutLinkPhaseCommand($this->exchange));
            $tester->setInputs($lines);
            self::assertSame(1, $tester->execute([], ['verbosity' => OutputInterface::VERBOSITY_DEBUG]));
            [$opening, $reply] = explode("\n", $tester->getDisplay(true));
            self::assertMatchesRegularExpression(
                '/\A\{"challenge":"[a-f0-9]{64}","observation_operation_id":"[a-f0-9-]{36}"\}\z/',
                $opening
            );
            self::assertSame('{"status":"refused"}', $reply);
        }
        self::assertSame(0, $this->lookups);
    }

    /**
     * Replaces the public grant settings used for the next invocation
     */
    private function storeGrant(string $case = 'active'): void
    {
        $revision = $case === 'reapproved' ? bin2hex(random_bytes(16)) : $this->revision;
        $key = match ($case) {
            'bad-key' => 'invalid',
            'wrong-key' => bin2hex(sodium_crypto_sign_publickey(sodium_crypto_sign_keypair())),
            default => $this->publicKey
        };
        $host = $this->request->hostId->toString();
        $root = [
            'access'          => 'native-marker',
            'marker_revision' => $revision,
            'path'            => '/private',
            'identity'        => [1, 2, 3]
        ];
        if ($case !== 'withdrawn') {
            $root['executor'] = [$host, $key,
                $case === 'reenrolled' ? bin2hex(random_bytes(16)) : $this->enrollmentRevision];
        }
        $roots = ['fixtures' => $root, 'advisory' => ['access' => 'ro']];
        if ($case === 'ambiguous') {
            $roots['other'] = $root;
        }
        file_put_contents($this->file, json_encode([
            'APP_CHECKOUT_LINK_EXECUTOR' => json_encode([$host, 'root:fixtures', $this->revision, $this->publicKey]),
            'x-fight-approved-roots'     => ['version' => 1, 'roots' => $case === 'legacy-config' ? [] : $roots]
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * Supplies one observation matching the active fixture grant
     *
     * @return list<mixed>
     */
    private function nativeFacts(): array
    {
        $worktree = '/private/private-worktree';

        return [$this->revision, $this->enrollmentRevision, '/private', [1, 2, 3], $worktree, $worktree.'/.git',
            $worktree.'/.git', str_repeat('c', 64), str_repeat('d', 64), 'branch', [], [], []];
    }

    /**
     * Signs one foreground frame for this challenge with a disposable key kept in memory
     *
     * @param string $phase
     * @param array<int, int|string> $changes
     * @param list<mixed>|null       $facts
     */
    private function frame(string $phase, array $changes = [], ?array $facts = null): string
    {
        $request = $this->request;
        $fields = array_replace([$phase, $request->workspaceId->toString(), $request->projectId->toString(),
            $request->hostId->toString(), $request->operationId->toString(), 1, $request->rootLocator,
            $this->revision, $this->token], $changes);
        $subject = array_slice($fields, 0, 8);
        if ($facts !== null) {
            $subject[] = hash('sha256', json_encode($facts, JSON_THROW_ON_ERROR));
        }
        $message = json_encode(
            ['fight-checkout-link-console-v2', $this->challenge, $subject,
                hash('sha256', (string) $fields[8]), $this->enrollmentRevision],
            JSON_THROW_ON_ERROR
        );
        $signature = sodium_crypto_sign_detached($message, $this->secretKey);

        $frame = [...$fields, bin2hex($signature), ...($facts === null ? [] : [$facts])];

        return json_encode($frame, JSON_THROW_ON_ERROR);
    }
}
