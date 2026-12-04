<?php

declare(strict_types=1);

namespace App\Adapter\Console;

use App\Adapter\Http\Api\V1\Projects\ProjectWorkspaceAdmission;
use App\Adapter\Security\AccessToken\AuthenticateAccessToken;
use App\Application\Authorization\PermissionGuard;
use App\Domain\Workspace\Checkout\CheckoutLinkConflict;
use App\Domain\Workspace\Checkout\CheckoutLinkJournal;
use App\Domain\Workspace\Checkout\CheckoutLinkOperationId;
use App\Domain\Workspace\Checkout\Query\GetCheckoutLinkResult;
use App\Domain\Workspace\Workspace\WorkspaceId;
use Fight\AccessControl\Application\AccessControl\Authorization\Service\AuthoritativePrincipalResolver;
use Fight\AccessControl\Application\AccessControl\Authorization\Service\SecurityContext;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionName;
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
        private QueryBus $queries
    ) {
    }

    /**
     * Returns only held or the authorized original status; never acknowledges a physical effect
     *
     * @return array<string, int|string>
     */
    public function respond(string $challenge, #[SensitiveParameter] string $line): array
    {
        $frame = json_decode($line, true, 4, JSON_THROW_ON_ERROR);
        if (!is_array($frame) || !array_is_list($frame) || count($frame) !== 10) {
            throw new CheckoutLinkConflict();
        }
        [$phase, $workspace, $project, $host, $operation, $generation, $root, $revision, $token, $signature] = $frame;
        if (
            !in_array($phase, ['publish', 'finalize', 'status'], true)
            || !is_string($workspace) || !is_string($project) || !is_string($host) || !is_string($operation)
            || $generation !== 1 || !is_string($root) || preg_match('/\Aroot:[a-z][a-z0-9-]{0,31}\z/', $root) !== 1
            || !is_string($revision) || preg_match('/\A[a-f0-9]{32}\z/', $revision) !== 1
            || !is_string($token) || strlen($token) > 4096 || !is_string($signature)
        ) {
            throw new CheckoutLinkConflict();
        }
        $workspaceId = WorkspaceId::fromString(TrustedOperatorInput::uuid($workspace));
        $operationId = CheckoutLinkOperationId::fromString(TrustedOperatorInput::uuid($operation));
        $this->executor->require(
            [$phase, $workspace, $project, $host, $operation, $generation, $root, $revision],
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
            // Identity admission does not prove the retained native objects and actual FPM objects correspond.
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
