<?php

declare(strict_types=1);

namespace App\Adapter\Console;

use App\Adapter\Http\Api\V1\Projects\ProjectWorkspaceAdmission;
use App\Adapter\Security\AccessToken\AuthenticateAccessToken;
use App\Application\Authorization\PermissionGuard;
use App\Domain\Workspace\Checkout\CheckoutId;
use App\Domain\Workspace\Checkout\CheckoutLinkConfirmationSubject;
use App\Domain\Workspace\Checkout\CheckoutLinkConflict;
use App\Domain\Workspace\Checkout\CheckoutLinkJournal;
use App\Domain\Workspace\Checkout\CheckoutLinkOperationId;
use App\Domain\Workspace\Checkout\CheckoutLinkProposalId;
use App\Domain\Workspace\Checkout\CheckoutLinkRequest;
use App\Domain\Workspace\Checkout\Command\PrepareCheckoutLink;
use App\Domain\Workspace\Checkout\NativeCheckoutObservation;
use App\Domain\Workspace\Checkout\Query\GetCheckoutLinkConfirmation;
use App\Domain\Workspace\Checkout\Query\GetCheckoutLinkResult;
use App\Domain\Workspace\Host\HostId;
use App\Domain\Workspace\Project\ProjectId;
use App\Domain\Workspace\Workspace\WorkspaceId;
use App\Domain\Workspace\Worktree\WorktreeId;
use Fight\AccessControl\Application\AccessControl\Authorization\Service\AuthoritativePrincipalResolver;
use Fight\AccessControl\Application\AccessControl\Authorization\Service\SecurityContext;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionName;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Query\QueryBus;
use SensitiveParameter;

/**
 * Class CheckoutLinkPhaseExchange
 *
 * Re-admits the native executor and original human for one private phase
 */
final readonly class CheckoutLinkPhaseExchange
{
    /**
     * Constructs CheckoutLinkPhaseExchange
     */
    public function __construct(
        private CheckoutExecutorAdmission $executor,
        private AuthenticateAccessToken $authentication,
        private AuthoritativePrincipalResolver $principals,
        private PermissionGuard $permissions,
        private ProjectWorkspaceAdmission $workspaceAdmission,
        private CheckoutLinkJournal $journal,
        private QueryBus $queries,
        private CommandBus $commands,
        private Clock $clock
    ) {
    }

    /**
     * Handles signed evidence and phase status without acknowledging a physical effect
     *
     * @return array<string, int|string>
     */
    public function respond(
        string $challenge,
        #[SensitiveParameter] string $line,
        ?CheckoutLinkOperationId $observationOperation = null
    ): array {
        $frame = json_decode($line, true, 6, JSON_THROW_ON_ERROR);
        if (!is_array($frame) || !array_is_list($frame) || count($frame) < 10) {
            throw new CheckoutLinkConflict();
        }
        [$phase, $workspace, $project, $host, $operation, $generation, $root, $revision, $token, $signature] = $frame;
        if (
            !in_array($phase, ['observe', 'publish', 'finalize', 'status'], true)
            || count($frame) !== ($phase === 'observe' ? 11 : 10)
            || !is_string($workspace) || !is_string($project) || !is_string($host) || !is_string($operation)
            || $generation !== 1 || !is_string($root) || preg_match('/\Aroot:[a-z][a-z0-9-]{0,31}\z/', $root) !== 1
            || !is_string($revision) || preg_match('/\A[a-f0-9]{32}\z/', $revision) !== 1
            || !is_string($token) || strlen($token) > 4096 || !is_string($signature)
        ) {
            throw new CheckoutLinkConflict();
        }
        $workspaceId = WorkspaceId::fromString(TrustedOperatorInput::uuid($workspace));
        $operationId = CheckoutLinkOperationId::fromString(TrustedOperatorInput::uuid($operation));
        $subject = [$phase, $workspace, $project, $host, $operation, $generation, $root, $revision];
        if ($phase === 'observe') {
            if ($observationOperation === null || $observationOperation->toString() !== $operation) {
                throw new CheckoutLinkConflict();
            }
            $subject[] = hash('sha256', json_encode($frame[10], JSON_THROW_ON_ERROR));
        }
        [$enrollment, $rootPath, $rootIdentity] = $this->executor->require(
            $subject,
            $challenge,
            hash('sha256', $token),
            $signature
        );
        $authentication = $this->authentication->authenticate($token);
        $permissions = [PermissionName::fromString('READ_PROJECTS')];
        if ($phase !== 'status') {
            $permissions[] = PermissionName::fromString('LINK_PROJECT_CHECKOUTS');
        }
        $security = new SecurityContext($this->principals->resolve($authentication));
        $this->permissions->assertAllowed($security, $permissions);
        $actor = $this->workspaceAdmission->require($authentication, $workspaceId);
        if ($phase === 'observe') {
            $native = NativeCheckoutObservation::decode($root, $frame[10]);
            if (!$native->matchesGrant($revision, $enrollment, $rootPath, $rootIdentity)) {
                throw new CheckoutLinkConflict();
            }
            $this->commands->execute(new PrepareCheckoutLink(new CheckoutLinkRequest(
                $workspaceId,
                ProjectId::fromString(TrustedOperatorInput::uuid($project)),
                HostId::fromString(TrustedOperatorInput::uuid($host)),
                $actor,
                $root,
                $native->evidence->worktree,
                $operation,
                CheckoutLinkProposalId::generate(),
                $operationId,
                CheckoutId::generate(),
                WorktreeId::generate(),
                $this->clock->now(),
                $native
            )));

            return ['status' => 'prepared', 'operation_id' => $operation];
        }
        if ($phase === 'publish') {
            $subject = new CheckoutLinkConfirmationSubject(
                $workspaceId,
                ProjectId::fromString(TrustedOperatorInput::uuid($project)),
                $actor,
                $operationId
            );
            $proposal = $this->journal->findNativeProposal($subject);
            if ($proposal !== null) {
                $native = $proposal->request->native;
                if (
                    $proposal->request->hostId->toString() !== $host || $proposal->request->rootLocator !== $root
                    || $native?->matchesGrant($revision, $enrollment, $rootPath, $rootIdentity) !== true
                ) {
                    throw new CheckoutLinkConflict();
                }
                $view = $this->queries->fetch(new GetCheckoutLinkConfirmation($subject));

                $reason = $view->confirmedAt === null ? 'human_confirmation_required' : 'physical_boundary_unqualified';

                return ['status' => 'held', 'reason' => $reason];
            }
        }
        $retained = $this->journal->findAdmittedOperation($workspaceId, $actor, $operationId);
        $reservation = $retained?->reservation;
        if (
            $retained === null || $reservation === null || !$retained->admitted()
            || !$retained->request->workspaceId->equals($workspaceId) || !$retained->request->actorId->equals($actor)
            || !$retained->request->operationId->equals($operationId)
            || !$reservation->operationId->equals($operationId)
            || $reservation->generation !== $generation || $retained->request->projectId->toString() !== $project
            || $retained->request->hostId->toString() !== $host || $retained->request->rootLocator !== $root
        ) {
            throw new CheckoutLinkConflict();
        }
        if ($phase !== 'status') {
            // A signed phase alone does not establish complete native observations or a qualified writer.
            return ['status' => 'held', 'reason' => 'physical_boundary_unqualified'];
        }
        $status = $this->queries->fetch(new GetCheckoutLinkResult($retained->request));
        $result = $status->result;
        $response = ['operation_id' => $status->operationId->toString()];

        return $result === null ? $response + ['status' => 'pending'] : $response + [
            'status'      => 'complete',
            'checkout_id' => $result->checkoutId->toString(),
            'worktree_id' => $result->worktreeId->toString(),
            'generation'  => $result->generation
        ];
    }
}
