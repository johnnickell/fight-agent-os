<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\AccessControl\User\Query\ListDirectoryUsers;
use App\Domain\Authorization\Command\AddUserRole;
use App\Domain\Authorization\Permission\Query\GetPermissionByName;
use App\Domain\Authorization\Role\Query\GetRoleByName;
use App\Domain\Authorization\TrustedOperator;
use App\Domain\Bootstrap\Command\BootstrapSuperAdmin;
use App\Domain\Installation\Query\GetInstallationCapabilities;
use App\Domain\Invitation\Command\InviteOrdinaryUser;
use App\Domain\Invitation\Command\IssueInvitation;
use App\Domain\Invitation\InvitationMode;
use App\Domain\Invitation\Query\IsInvitationEmailInUse;
use App\Domain\Messaging\RedactedCommandAttempt;
use App\Domain\Planning\PlanningActor;
use App\Domain\Planning\WayfinderCreationAttempt;
use App\Domain\Planning\WayfinderMap\Command\CreateWayfinderMap;
use App\Domain\Planning\WayfinderMap\Event\WayfinderMapCreated;
use App\Domain\Planning\WayfinderMap\Query\GetWayfinderMap;
use App\Domain\Planning\WayfinderMap\Query\ListWayfinderMaps;
use App\Domain\Planning\WayfinderMap\Query\PreviewWayfinderMapCreation;
use App\Domain\Planning\WayfinderMap\WayfinderMapContent;
use App\Domain\Planning\WayfinderMap\WayfinderMapId;
use App\Domain\Planning\WayfinderMap\WayfinderMapSlug;
use App\Domain\Planning\WayfinderTicket\Command\CreateWayfinderTicket;
use App\Domain\Planning\WayfinderTicket\Event\WayfinderTicketCreated;
use App\Domain\Planning\WayfinderTicket\Query\GetWayfinderTicket;
use App\Domain\Planning\WayfinderTicket\Query\PreviewWayfinderTicketCreation;
use App\Domain\Planning\WayfinderTicket\WayfinderReference;
use App\Domain\Planning\WayfinderTicket\WayfinderTicketContent;
use App\Domain\Planning\WayfinderTicket\WayfinderTicketId;
use App\Domain\Security\Csrf\Query\GetCsrfProof;
use App\Domain\Security\Session\Query\CheckAccessSession;
use App\Domain\Security\Session\Query\GetSessionOwner;
use App\Domain\Security\Session\Query\ListOwnedSessions;
use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Checkout\Command\LinkCheckout;
use App\Domain\Workspace\Checkout\Command\RelinkCheckout;
use App\Domain\Workspace\Checkout\Event\CheckoutLinked;
use App\Domain\Workspace\Checkout\Event\CheckoutRelinked;
use App\Domain\Workspace\Checkout\Query\ExplainCheckoutMatch;
use App\Domain\Workspace\Checkout\Query\ListProjectCheckouts;
use App\Domain\Workspace\Checkout\Query\PreviewCheckoutLink;
use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Workspace\WorkspaceId;
use App\Domain\Workspace\Worktree\Command\DesignateWorktree;
use App\Domain\Workspace\Worktree\Event\WorktreeDesignated;
use App\Domain\Workspace\Worktree\Event\WorktreeLinked;
use App\Domain\Workspace\Worktree\WorktreeId;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionName;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Messaging\Command\CommandMessage;
use Fight\Common\Domain\Messaging\Event\EventMessage;
use Fight\Common\Domain\Messaging\MessageId;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use Fight\Common\Domain\Repository\Pagination;
use Fight\Common\Domain\Value\Identifier\Uuid;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Protects message values and explicit field names across the supported JSON boundary
 */
final class MessageContractTest extends TestCase
{
    /**
     * Preserves each payload's expected wire values and reconstructs its typed values
     *
     * @param CommandMessage|QueryMessage|EventMessage $message
     * @param array<string, mixed>                     $expectedPayload
     */
    #[DataProvider('accessMessages')]
    #[DataProvider('checkoutMessages')]
    #[DataProvider('wayfinderMessages')]
    public function testMessageIsFullySerializable(
        CommandMessage|QueryMessage|EventMessage $message,
        array $expectedPayload
    ): void {
        $envelope = json_decode($message->toString(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame($expectedPayload, $envelope['payload']);
        self::assertEquals($message->payload(), $message::arrayDeserialize($envelope)->payload());
    }

    /**
     * Supplies authentication, directory and operator message contracts without real credentials
     *
     * @return iterable<string, array{CommandMessage|QueryMessage, array<string, mixed>}>
     */
    public static function accessMessages(): iterable
    {
        $operatorId = UserId::generate();
        $auditActorId = 'console:'.$operatorId->toString();
        $operator = new TrustedOperator($operatorId, $auditActorId);
        $userId = UserId::generate();
        $roleId = RoleId::generate();
        $invocationId = Uuid::comb();
        $email = EmailAddress::fromString('person@example.test');
        $operatorFields = ['operator_id' => $operatorId->toString(), 'audit_actor_id' => $auditActorId];
        $emailFields = ['email' => 'person@example.test', 'user_id' => $userId->toString()];
        yield 'bootstrap super admin' => [
            CommandMessage::create(new BootstrapSuperAdmin($operator, $email, $userId)),
            [...$operatorFields, ...$emailFields]
        ];
        yield 'invite ordinary user' => [
            CommandMessage::create(new InviteOrdinaryUser($operator, $email, $userId, $invocationId)),
            [...$operatorFields, ...$emailFields, 'invocation_id' => $invocationId->toString()]
        ];
        yield 'add user role' => [
            CommandMessage::create(new AddUserRole($operator, $userId, $roleId, $invocationId)),
            [
                ...$operatorFields,
                'user_id'       => $userId->toString(),
                'role_id'       => $roleId->toString(),
                'invocation_id' => $invocationId->toString()
            ]
        ];
        yield 'issue invitation' => [
            CommandMessage::create(new IssueInvitation($operatorId, $userId, $email, InvitationMode::SUPER_ADMIN)),
            [
                'actor_id' => $operatorId->toString(),
                'user_id'  => $userId->toString(),
                'email'    => 'person@example.test',
                'mode'     => 'super_admin'
            ]
        ];
        yield 'invitation lookup' => [
            QueryMessage::create(new IsInvitationEmailInUse($email)),
            ['email' => 'person@example.test']
        ];
        yield 'redacted command attempt' => [
            CommandMessage::create(new RedactedCommandAttempt('issue_invitation')),
            ['operation' => 'issue_invitation']
        ];
        yield 'role by name' => [
            QueryMessage::create(new GetRoleByName(RoleName::fromString('ROLE_USER'))),
            ['name' => 'ROLE_USER']
        ];
        yield 'permission by name' => [
            QueryMessage::create(new GetPermissionByName(PermissionName::fromString('READ_USERS'))),
            ['name' => 'READ_USERS']
        ];
        yield 'directory default ordering' => [QueryMessage::create(new ListDirectoryUsers(1, 20)), [
            'page' => 1, 'per_page' => 20
        ]];
        yield 'directory explicit ordering' => [
            QueryMessage::create(new ListDirectoryUsers(2, 10, ['email' => 'asc'])),
            ['page' => 2, 'per_page' => 10, 'orderings' => ['email' => 'asc']]
        ];
        yield 'installation capabilities' => [QueryMessage::create(new GetInstallationCapabilities()), []];
        yield 'CSRF without nonce' => [QueryMessage::create(new GetCsrfProof(null)), ['nonce' => null]];
        $nonce = str_repeat('a', 64);
        yield 'CSRF with nonce' => [QueryMessage::create(new GetCsrfProof($nonce)), ['nonce' => $nonce]];
        $sessionId = RefreshSessionId::generate();
        yield 'session owner' => [QueryMessage::create(new GetSessionOwner($sessionId)), [
            'session_id' => $sessionId->toString()
        ]];
        yield 'session check' => [QueryMessage::create(new CheckAccessSession($userId, $sessionId, 2, 1000, 1060)), [
            'user_id'                => $userId->toString(),
            'session_id'             => $sessionId->toString(),
            'authentication_version' => 2,
            'issued_at'              => 1000,
            'expires_at'             => 1060
        ]];
        yield 'owned sessions' => [QueryMessage::create(new ListOwnedSessions($userId, $sessionId, 2, 10)), [
            'userId'           => $userId->toString(),
            'currentSessionId' => $sessionId->toString(),
            'page'             => 2,
            'perPage'          => 10
        ]];
    }

    /**
     * Supplies checkout and Worktree message contracts, including optional identity and revision fields
     *
     * @return iterable<string, array{CommandMessage|QueryMessage|EventMessage, array<string, mixed>}>
     */
    public static function checkoutMessages(): iterable
    {
        $workspaceId = WorkspaceId::generate();
        $projectId = ProjectId::generate();
        $hostId = HostId::generate();
        $checkoutId = CheckoutId::generate();
        $worktreeId = WorktreeId::generate();
        $actorId = UserId::generate();
        $rootLocator = 'approved-root';
        $relativePath = 'workspace/checkout';
        $confirmation = 'not-a-real-confirmation';
        $projectFields = ['workspace_id' => $workspaceId->toString(), 'project_id' => $projectId->toString()];
        $hostFields = [...$projectFields, 'host_id' => $hostId->toString()];
        $pathFields = ['root_locator' => $rootLocator, 'relative_path' => $relativePath];
        $actorFields = ['actor_id' => $actorId->toString()];
        $worktreeFields = ['worktree_id' => $worktreeId->toString()];
        $checkoutFields = ['checkout_id' => $checkoutId->toString()];
        yield 'link checkout' => [CommandMessage::create(new LinkCheckout(
            $workspaceId,
            $projectId,
            $hostId,
            $checkoutId,
            $worktreeId,
            $actorId,
            $rootLocator,
            $relativePath,
            $confirmation
        )), [...$hostFields, ...$checkoutFields, ...$worktreeFields, ...$actorFields, ...$pathFields,
            'confirmation' => $confirmation]];
        $replacementCheckoutId = CheckoutId::generate();
        $replacementWorktreeId = WorktreeId::generate();
        yield 'relink checkout' => [CommandMessage::create(new RelinkCheckout(
            $workspaceId,
            $projectId,
            $hostId,
            $worktreeId,
            $actorId,
            $rootLocator,
            $relativePath,
            $confirmation,
            2,
            $replacementCheckoutId,
            $replacementWorktreeId
        )), [...$hostFields, ...$worktreeFields, ...$actorFields, ...$pathFields,
            'confirmation'            => $confirmation,
            'expected_revision'       => 2,
            'replacement_checkout_id' => $replacementCheckoutId->toString(),
            'replacement_worktree_id' => $replacementWorktreeId->toString()]];
        yield 'designate worktree' => [
            CommandMessage::create(new DesignateWorktree($workspaceId, $projectId, $worktreeId, $actorId, 2)),
            [...$projectFields, ...$worktreeFields, ...$actorFields, 'expected_revision' => 2]
        ];
        yield 'list project checkouts' => [
            QueryMessage::create(new ListProjectCheckouts($workspaceId, $projectId)),
            $projectFields
        ];
        yield 'preview initial link' => [
            QueryMessage::create(new PreviewCheckoutLink(
                $workspaceId,
                $projectId,
                $hostId,
                $rootLocator,
                $relativePath
            )),
            [...$hostFields, ...$pathFields, 'actor_id' => null]
        ];
        foreach ([null, $worktreeId] as $previousWorktreeId) {
            yield 'explain '.($previousWorktreeId === null ? 'new' : 'existing').' checkout' => [
                QueryMessage::create(new ExplainCheckoutMatch(
                    $workspaceId,
                    $projectId,
                    $hostId,
                    $rootLocator,
                    $relativePath,
                    $actorId,
                    $previousWorktreeId
                )),
                [...$hostFields, ...$pathFields, ...$actorFields, 'worktree_id' => $previousWorktreeId?->toString()]
            ];
        }
        $checkoutEventFields = ['project_id' => $projectId->toString(), ...$checkoutFields];
        yield 'checkout linked' => [
            EventMessage::create(new CheckoutLinked($projectId, $checkoutId)), $checkoutEventFields
        ];
        yield 'checkout relinked' => [
            EventMessage::create(new CheckoutRelinked($projectId, $checkoutId)), $checkoutEventFields
        ];
        yield 'worktree linked' => [EventMessage::create(new WorktreeLinked($checkoutId, $worktreeId)), [
            ...$checkoutFields, ...$worktreeFields
        ]];
        yield 'worktree designated' => [EventMessage::create(new WorktreeDesignated($projectId, $worktreeId)), [
            'project_id' => $projectId->toString(), ...$worktreeFields
        ]];
    }

    /**
     * Supplies Wayfinder message contracts with actor and correlation, paginated reads, and safe event facts
     *
     * @return iterable<string, array{CommandMessage|QueryMessage|EventMessage, array<string, mixed>}>
     */
    public static function wayfinderMessages(): iterable
    {
        $workspaceId = WorkspaceId::generate();
        $projectId = ProjectId::generate();
        $mapId = WayfinderMapId::generate();
        $ticketId = WayfinderTicketId::generate();
        $actorId = UserId::generate();
        $actor = new PlanningActor($actorId);
        $correlationId = MessageId::generate();
        $requestCorrelationId = str_repeat('c', 32);
        $slug = new WayfinderMapSlug('approach');
        $mapContent = new WayfinderMapContent('Decide', 'One answer');
        $ticketContent = new WayfinderTicketContent('Which approach?', 'This Project');
        $digest = str_repeat('a', 64);
        $pagination = Pagination::strict(2, 5, ['slug' => 'asc']);
        $projectFields = ['workspace_id' => $workspaceId->toString(), 'project_id' => $projectId->toString()];
        $mapFields = ['map_id' => $mapId->toString()];
        $ticketFields = ['ticket_id' => $ticketId->toString()];
        $actorFields = ['actor_kind' => 'user', 'actor_id' => $actorId->toString()];
        $destinationFields = ['slug' => 'approach', 'destination' => 'Decide', 'done_condition' => 'One answer'];
        $questionFields = ['question' => 'Which approach?', 'boundary' => 'This Project'];
        $pageFields = ['page' => 2, 'per_page' => 5, 'orderings' => ['slug' => 'ASC']];
        yield 'create map with default correlation' => [
            CommandMessage::create(new CreateWayfinderMap(
                $workspaceId,
                $projectId,
                $mapId,
                $actor,
                $slug,
                $mapContent
            )),
            [...$actorFields, ...$projectFields, ...$mapFields, ...$destinationFields,
                'correlation_id' => null, 'request_correlation_id' => null]
        ];
        yield 'create ticket with correlation' => [CommandMessage::create(new CreateWayfinderTicket(
            $workspaceId,
            $projectId,
            $mapId,
            $ticketId,
            $actor,
            $ticketContent,
            $correlationId,
            $requestCorrelationId
        )), [...$actorFields, ...$projectFields, ...$mapFields, ...$ticketFields, ...$questionFields,
            'correlation_id' => $correlationId->toString(), 'request_correlation_id' => $requestCorrelationId]];
        yield 'redacted Wayfinder attempt' => [
            CommandMessage::create(new WayfinderCreationAttempt('create_wayfinder_map')),
            ['operation' => 'create_wayfinder_map']
        ];
        yield 'list maps' => [QueryMessage::create(new ListWayfinderMaps($workspaceId, $projectId, $pagination)),
            [...$projectFields, ...$pageFields]];
        yield 'map detail' => [QueryMessage::create(new GetWayfinderMap($workspaceId, $projectId, $mapId, $pagination)),
            [...$projectFields, ...$mapFields, ...$pageFields]];
        yield 'ticket detail' => [QueryMessage::create(new GetWayfinderTicket($workspaceId, $projectId, $ticketId)),
            [...$projectFields, ...$ticketFields]];
        yield 'preview map' => [
            QueryMessage::create(new PreviewWayfinderMapCreation($workspaceId, $projectId, $slug, $mapContent)),
            [...$projectFields, ...$destinationFields]
        ];
        yield 'preview ticket' => [
            QueryMessage::create(new PreviewWayfinderTicketCreation($workspaceId, $projectId, $mapId, $ticketContent)),
            [...$projectFields, ...$mapFields, ...$questionFields]
        ];
        yield 'map created' => [EventMessage::create(new WayfinderMapCreated($mapId, $projectId, $slug, $digest)), [
            ...$mapFields, 'project_id' => $projectId->toString(), 'slug' => 'approach', 'content_digest' => $digest
        ]];
        yield 'ticket created' => [EventMessage::create(new WayfinderTicketCreated(
            $ticketId,
            $projectId,
            $mapId,
            new WayfinderReference(42),
            $digest
        )), [
            ...$ticketFields,
            'project_id'       => $projectId->toString(),
            ...$mapFields,
            'reference_number' => 42,
            'content_digest'   => $digest
        ]];
    }
}
