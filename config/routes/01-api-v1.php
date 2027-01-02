<?php

declare(strict_types=1);

use App\Adapter\Http\Action\Api\V1\Auth\ActivateInvitationAction;
use App\Adapter\Http\Action\Api\V1\Auth\ChangePasswordAction;
use App\Adapter\Http\Action\Api\V1\Auth\CompletePasswordResetAction;
use App\Adapter\Http\Action\Api\V1\Auth\CsrfBootstrapAction;
use App\Adapter\Http\Action\Api\V1\Auth\LoginAction;
use App\Adapter\Http\Action\Api\V1\Auth\LogoutAction;
use App\Adapter\Http\Action\Api\V1\Auth\RefreshAction;
use App\Adapter\Http\Action\Api\V1\Auth\RequestPasswordResetAction;
use App\Adapter\Http\Action\Api\V1\Authority\CreateRoleAction;
use App\Adapter\Http\Action\Api\V1\Authority\GetPermissionAction;
use App\Adapter\Http\Action\Api\V1\Authority\GetRoleAction;
use App\Adapter\Http\Action\Api\V1\Authority\GetRoleMembershipAction;
use App\Adapter\Http\Action\Api\V1\Authority\GrantRolePermissionAction;
use App\Adapter\Http\Action\Api\V1\Authority\ListPermissionsAction;
use App\Adapter\Http\Action\Api\V1\Authority\ListRolesAction;
use App\Adapter\Http\Action\Api\V1\Authority\RemoveRoleAction;
use App\Adapter\Http\Action\Api\V1\Authority\RenameRoleAction;
use App\Adapter\Http\Action\Api\V1\Authority\RevokeRolePermissionAction;
use App\Adapter\Http\Action\Api\V1\Installation\GetInstallationCapabilitiesAction;
use App\Adapter\Http\Action\Api\V1\Invitations\CorrectInvitationAction;
use App\Adapter\Http\Action\Api\V1\Invitations\IssueInvitationAction;
use App\Adapter\Http\Action\Api\V1\Invitations\IssueOrdinaryInvitationAction;
use App\Adapter\Http\Action\Api\V1\Invitations\ReadInvitationStatusAction;
use App\Adapter\Http\Action\Api\V1\Invitations\ResendInvitationAction;
use App\Adapter\Http\Action\Api\V1\Invitations\RetryInvitationAction;
use App\Adapter\Http\Action\Api\V1\Me\ReadCurrentPrincipalAction;
use App\Adapter\Http\Action\Api\V1\Projects\ArchiveProjectAction;
use App\Adapter\Http\Action\Api\V1\Projects\ChangeProjectSourceAction;
use App\Adapter\Http\Action\Api\V1\Projects\DesignateWorktreeAction;
use App\Adapter\Http\Action\Api\V1\Projects\ExplainCheckoutMatchAction;
use App\Adapter\Http\Action\Api\V1\Projects\GetProjectAction;
use App\Adapter\Http\Action\Api\V1\Projects\LinkCheckoutAction;
use App\Adapter\Http\Action\Api\V1\Projects\ListProjectCheckoutsAction;
use App\Adapter\Http\Action\Api\V1\Projects\ListProjectHistoryAction;
use App\Adapter\Http\Action\Api\V1\Projects\ListProjectsAction;
use App\Adapter\Http\Action\Api\V1\Projects\PreviewCheckoutLinkAction;
use App\Adapter\Http\Action\Api\V1\Projects\PreviewProjectConflictsAction;
use App\Adapter\Http\Action\Api\V1\Projects\PreviewProjectSourceChangeAction;
use App\Adapter\Http\Action\Api\V1\Projects\RegisterProjectAction;
use App\Adapter\Http\Action\Api\V1\Projects\RelinkCheckoutAction;
use App\Adapter\Http\Action\Api\V1\Projects\RestoreProjectAction;
use App\Adapter\Http\Action\Api\V1\References\GenerateExceptionalReferenceAction;
use App\Adapter\Http\Action\Api\V1\Sessions\ListOwnedSessionsAction;
use App\Adapter\Http\Action\Api\V1\Sessions\ListUserSessionsAction;
use App\Adapter\Http\Action\Api\V1\Sessions\RevokeOwnedSessionAction;
use App\Adapter\Http\Action\Api\V1\Sessions\RevokeUserSessionAction;
use App\Adapter\Http\Action\Api\V1\Users\AssignUserRoleAction;
use App\Adapter\Http\Action\Api\V1\Users\DeleteUserAction;
use App\Adapter\Http\Action\Api\V1\Users\DisableUserAction;
use App\Adapter\Http\Action\Api\V1\Users\EnableUserAction;
use App\Adapter\Http\Action\Api\V1\Users\GetUserAction;
use App\Adapter\Http\Action\Api\V1\Users\ListUsersAction;
use App\Adapter\Http\Action\Api\V1\Users\RemoveUserRoleAction;
use App\Adapter\Http\Action\Api\V1\Users\RestoreUserAction;
use App\Adapter\Http\Action\Api\V1\Validations\ReadValidationAction;
use App\Adapter\Http\Action\Api\V1\Wayfinder\CreateWayfinderMapAction;
use App\Adapter\Http\Action\Api\V1\Wayfinder\CreateWayfinderTicketAction;
use App\Adapter\Http\Action\Api\V1\Wayfinder\GetWayfinderMapAction;
use App\Adapter\Http\Action\Api\V1\Wayfinder\GetWayfinderTicketAction;
use App\Adapter\Http\Action\Api\V1\Wayfinder\ListWayfinderMapsAction;
use App\Adapter\Http\Action\Api\V1\Wayfinder\PreviewWayfinderMapCreationAction;
use App\Adapter\Http\Action\Api\V1\Wayfinder\PreviewWayfinderTicketCreationAction;
use App\Adapter\Http\Action\Documentation\ReadPrivateOpenApiAction;
use App\Adapter\Http\Action\Documentation\ReadSwaggerBootstrapAction;
use App\Adapter\Http\Middleware\Api\Auth\ActivationAdmission;
use App\Adapter\Http\Middleware\Api\Auth\ApiActionSecurity;
use App\Adapter\Http\Middleware\Api\Auth\BrowserMutationGuard;
use App\Adapter\Http\Middleware\Api\Auth\CsrfBootstrapGuard;
use App\Adapter\Http\Middleware\Api\Auth\PasswordChangeGuard;
use App\Adapter\Http\Middleware\Api\Auth\ResetCompletionGuard;
use App\Adapter\Http\Middleware\Api\Auth\ResetRequestGuard;
use App\Adapter\Http\Middleware\Api\Validation\ApiInputValidation;
use Psr\Container\ContainerInterface;
use Slim\App;
use Slim\Routing\RouteCollectorProxy;

/** @var App<ContainerInterface|null> $app */
// Resolve middleware when dispatching so build commands can read route metadata without booting services.
// Execution order: security -> validation -> endpoint controls -> Action.
$app->group('/api/v1', function (RouteCollectorProxy $api): void {
    $api->get('/documentation/bootstrap', ReadSwaggerBootstrapAction::class.':handle');
    $api->get('/documentation/openapi', ReadPrivateOpenApiAction::class.':handle');
    $api->get('/auth/csrf', CsrfBootstrapAction::class.':handle')
        ->add(CsrfBootstrapGuard::class)
        ->setName('api.v1.auth.csrf');
    $api->post('/auth/login', LoginAction::class.':handle')
        ->add('auth.guard.login')
        ->setName('api.v1.auth.login');
    $api->post('/auth/password-reset', RequestPasswordResetAction::class.':handle')
        ->add(ResetRequestGuard::class)
        ->setName('api.v1.auth.password-reset');
    $api->post('/auth/password-reset/complete', CompletePasswordResetAction::class.':handle')
        ->add(ResetCompletionGuard::class)
        ->setName('api.v1.auth.password-reset.complete');
    $api->post('/auth/password/change', ChangePasswordAction::class.':handle')
        ->add(PasswordChangeGuard::class)
        ->setName('api.v1.auth.password.change');
    $api->post('/auth/refresh', RefreshAction::class.':handle')
        ->add('auth.guard.refresh')
        ->setName('api.v1.auth.refresh');
    $api->post('/auth/logout', LogoutAction::class.':handle')
        ->add('auth.guard.logout')
        ->setName('api.v1.auth.logout');
    $api->post('/auth/activate', ActivateInvitationAction::class.':handle')
        ->add(ActivationAdmission::class)
        ->add(BrowserMutationGuard::class)
        ->setName('api.v1.auth.activate');
    $api->post('/invitations', IssueOrdinaryInvitationAction::class.':handle')->setName('api.v1.invitations.issue');
    $api->post('/invitations/super-admin', IssueInvitationAction::class.':handle')
        ->setName('api.v1.invitations.issue-super-admin');
    $api->post('/invitations/{user_id}/retry', RetryInvitationAction::class.':handle')
        ->setName('api.v1.invitations.retry');
    $api->post('/invitations/{user_id}/resend', ResendInvitationAction::class.':handle')
        ->setName('api.v1.invitations.resend');
    $api->patch('/invitations/{user_id}/email', CorrectInvitationAction::class.':handle')
        ->setName('api.v1.invitations.correct');
    $api->get('/invitations/{user_id}', ReadInvitationStatusAction::class.':handle')
        ->setName('api.v1.invitations.status');
    $api->post('/workspaces/{workspace_id}/projects', RegisterProjectAction::class.':handle')
        ->setName('api.v1.projects.register');
    $api->post('/workspaces/{workspace_id}/projects/conflict-preview', PreviewProjectConflictsAction::class.':handle')
        ->setName('api.v1.projects.preview');
    $api->post(
        '/workspaces/{workspace_id}/projects/{project_id}/checkout-preview',
        PreviewCheckoutLinkAction::class.':handle'
    )->setName('api.v1.projects.checkout-preview');
    $api->post(
        '/workspaces/{workspace_id}/projects/{project_id}/checkout-match',
        ExplainCheckoutMatchAction::class.':handle'
    )->setName('api.v1.projects.checkout-match');
    $api->post(
        '/workspaces/{workspace_id}/projects/{project_id}/checkout-relinks',
        RelinkCheckoutAction::class.':handle'
    )->setName('api.v1.projects.checkout-relinks');
    $api->get('/workspaces/{workspace_id}/projects/{project_id}/checkouts', ListProjectCheckoutsAction::class.':handle')
        ->setName('api.v1.projects.checkouts.list');
    $api->post('/workspaces/{workspace_id}/projects/{project_id}/checkouts', LinkCheckoutAction::class.':handle')
        ->setName('api.v1.projects.checkouts.link');
    $api->put(
        '/workspaces/{workspace_id}/projects/{project_id}/designated-worktree',
        DesignateWorktreeAction::class.':handle'
    )->setName('api.v1.projects.checkouts.designate');
    $api->post('/workspaces/{workspace_id}/projects/{project_id}/archives', ArchiveProjectAction::class.':handle')
        ->setName('api.v1.projects.archive');
    $api->post('/workspaces/{workspace_id}/projects/{project_id}/restores', RestoreProjectAction::class.':handle')
        ->setName('api.v1.projects.restore');
    $api->put('/workspaces/{workspace_id}/projects/{project_id}/source', ChangeProjectSourceAction::class.':handle')
        ->setName('api.v1.projects.source');
    $api->post(
        '/workspaces/{workspace_id}/projects/{project_id}/source-preview',
        PreviewProjectSourceChangeAction::class.':handle'
    )->setName('api.v1.projects.source-preview');
    $api->get(
        '/workspaces/{workspace_id}/projects/{project_id}/history',
        ListProjectHistoryAction::class.':handle'
    )->setName('api.v1.projects.history');
    $wayfinder = '/workspaces/{workspace_id}/projects/{project_id}/wayfinder';
    $api->post($wayfinder.'/maps', CreateWayfinderMapAction::class.':handle')
        ->setName('api.v1.wayfinder.maps.create');
    $api->get($wayfinder.'/maps', ListWayfinderMapsAction::class.':handle')->setName('api.v1.wayfinder.maps.list');
    $api->get($wayfinder.'/maps/{map_id}', GetWayfinderMapAction::class.':handle')
        ->setName('api.v1.wayfinder.maps.get');
    $api->post($wayfinder.'/maps/{map_id}/tickets', CreateWayfinderTicketAction::class.':handle')
        ->setName('api.v1.wayfinder.tickets.create');
    $api->post($wayfinder.'/maps/creation-preview', PreviewWayfinderMapCreationAction::class.':handle')
        ->setName('api.v1.wayfinder.maps.preview');
    $api->post(
        $wayfinder.'/maps/{map_id}/tickets/creation-preview',
        PreviewWayfinderTicketCreationAction::class.':handle'
    )->setName('api.v1.wayfinder.tickets.preview');
    $api->get($wayfinder.'/tickets/{ticket_id}', GetWayfinderTicketAction::class.':handle')
        ->setName('api.v1.wayfinder.tickets.get');
    $api->get('/workspaces/{workspace_id}/projects/{project_id}', GetProjectAction::class.':handle')
        ->setName('api.v1.projects.get');
    $api->get('/workspaces/{workspace_id}/projects', ListProjectsAction::class.':handle')
        ->setName('api.v1.projects.list');
    $api->post('/workspaces/{workspace_id}/references', GenerateExceptionalReferenceAction::class.':handle')
        ->setName('api.v1.references.generate');
    $api->put(
        '/roles/{roleId}/permissions/{permissionId}',
        GrantRolePermissionAction::class.':handle'
    )->setName('api.v1.roles.permissions.grant');
    $api->delete(
        '/roles/{roleId}/permissions/{permissionId}',
        RevokeRolePermissionAction::class.':handle'
    )->setName('api.v1.roles.permissions.revoke');
    $api->post('/roles', CreateRoleAction::class.':handle')->setName('api.v1.roles.create');
    $api->patch('/roles/{roleId}', RenameRoleAction::class.':handle')->setName('api.v1.roles.rename');
    $api->delete('/roles/{roleId}', RemoveRoleAction::class.':handle')->setName('api.v1.roles.remove');
    $api->get('/roles', ListRolesAction::class.':handle')->setName('api.v1.roles.list');
    $api->get('/roles/{roleId}', GetRoleAction::class.':handle')->setName('api.v1.roles.get');
    $api->get('/roles/{roleId}/permissions', GetRoleMembershipAction::class.':handle')
        ->setName('api.v1.roles.permissions');
    $api->get('/permissions', ListPermissionsAction::class.':handle')->setName('api.v1.permissions.list');
    $api->get('/permissions/{permissionId}', GetPermissionAction::class.':handle')->setName('api.v1.permissions.get');
    $api->delete(
        '/me/sessions/{sessionId}',
        RevokeOwnedSessionAction::class.':handle'
    )->setName('api.v1.me.sessions.revoke');
    $api->get('/me/sessions', ListOwnedSessionsAction::class.':handle')
        ->setName('api.v1.me.sessions');
    $api->get(
        '/users/{userId}/sessions',
        ListUserSessionsAction::class.':handle'
    )->setName('api.v1.users.sessions.list');
    $api->delete(
        '/users/{userId}/sessions/{sessionId}',
        RevokeUserSessionAction::class.':handle'
    )->setName('api.v1.users.sessions.revoke');
    $api->get('/users', ListUsersAction::class.':handle')->setName('api.v1.users.list');
    $api->put(
        '/users/{userId}/roles/{roleId}',
        AssignUserRoleAction::class.':handle'
    )->setName('api.v1.users.roles.assign');
    $api->delete(
        '/users/{userId}/roles/{roleId}',
        RemoveUserRoleAction::class.':handle'
    )->setName('api.v1.users.roles.remove');
    $api->get('/installation/capabilities', GetInstallationCapabilitiesAction::class.':handle')
        ->setName('api.v1.installation.capabilities');
    $api->get('/users/{userId}', GetUserAction::class.':handle')->setName('api.v1.users.get');
    $api->delete('/users/{userId}', DeleteUserAction::class.':handle')->setName('api.v1.users.delete');
    $api->post('/users/{userId}/restore', RestoreUserAction::class.':handle')->setName('api.v1.users.restore');
    $api->post('/users/{userId}/disable', DisableUserAction::class.':handle')->setName('api.v1.users.disable');
    $api->post('/users/{userId}/enable', EnableUserAction::class.':handle')->setName('api.v1.users.enable');
    $api->get('/me', ReadCurrentPrincipalAction::class.':handle')
        ->setName('api.v1.me');
    $api->get('/validations/{form_name}', ReadValidationAction::class.':handle')
        ->setName('api.v1.validations.read');
})
    ->add(ApiInputValidation::class)
    ->add(ApiActionSecurity::class);
