<?php

declare(strict_types=1);

use App\Adapter\Http\Action\Api\V1\Invitations\CorrectInvitationAction;
use App\Adapter\Http\Action\Api\V1\Invitations\IssueInvitationAction;
use App\Adapter\Http\Action\Api\V1\Invitations\IssueOrdinaryInvitationAction;
use App\Adapter\Http\Action\Api\V1\Invitations\ReadInvitationStatusAction;
use App\Adapter\Http\Action\Api\V1\Invitations\ResendInvitationAction;
use App\Adapter\Http\Action\Api\V1\Invitations\RetryInvitationAction;
use App\Adapter\Http\Api\Invitation\InvitationRateLimiter;
use App\Adapter\Http\Api\Invitation\InvitationRatePolicy;
use App\Adapter\Http\Responder\Api\V1\Invitations\InvitationMutationResponder;
use App\Adapter\Http\Responder\Api\V1\Invitations\IssueInvitationResponder;
use App\Adapter\Http\Responder\Api\V1\Invitations\IssueOrdinaryInvitationResponder;
use App\Adapter\Http\Responder\Api\V1\Invitations\ReadInvitationStatusResponder;
use App\Adapter\Persistence\Invitation\PostgresInvitationRateLimiter;
use App\Application\Authorization\InstallationAssignmentPolicy;
use App\Application\Authorization\PermissionGuard;
use App\Application\Invitation\CommandHandler\IssueInvitationHandler;
use App\Application\Invitation\QueryHandler\IsInvitationEmailInUseHandler;
use App\Domain\Authorization\MembershipEvidenceRepository;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Application\AccessControl\ActivationGrant\QueryHandler\FindInvitationDeliveryStatusHandler;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrantRepository;
use Fight\AccessControl\Domain\AccessControl\User\UserRepository;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Application\Service\Container;

return static function (Container $container): void {
    $container->set(FindInvitationDeliveryStatusHandler::class, static fn(Container $container) =>
        new FindInvitationDeliveryStatusHandler($container->get(ActivationGrantRepository::class)));
    $container->set(IsInvitationEmailInUseHandler::class, static fn(Container $container) =>
        new IsInvitationEmailInUseHandler($container->get(UserRepository::class)));
    $container->get('messaging.query.router')->registerHandlers([
        FindInvitationDeliveryStatusHandler::queryRegistration() => FindInvitationDeliveryStatusHandler::class,
        IsInvitationEmailInUseHandler::queryRegistration()       => IsInvitationEmailInUseHandler::class
    ]);
    $container->set(PermissionGuard::class, static fn(): PermissionGuard => new PermissionGuard());
    $container->set(InvitationRatePolicy::class, static function (): InvitationRatePolicy {
        $integer = static function (string $name, int $default): int {
            $raw = getenv($name);
            if ($raw === false || $raw === '') {
                return $default;
            }
            if (!preg_match('/\A[1-9][0-9]{0,5}\z/D', $raw)) {
                throw new InvalidArgumentException('Invalid invitation rate configuration.');
            }

            return (int) $raw;
        };

        return new InvitationRatePolicy(
            $integer('APP_INVITATION_RATE_WINDOW', 60),
            $integer('APP_INVITATION_RATE_ISSUE_LIMIT', 10),
            $integer('APP_INVITATION_RATE_STATUS_LIMIT', 60),
            $integer('APP_INVITATION_RATE_CAPACITY', 10000),
            $integer('APP_INVITATION_RATE_RETRY_LIMIT', 5),
            $integer('APP_INVITATION_RATE_RESEND_LIMIT', 3),
            $integer('APP_INVITATION_RATE_CORRECT_LIMIT', 3)
        );
    });
    $container->set(InvitationRateLimiter::class, static fn(Container $container): InvitationRateLimiter =>
        new PostgresInvitationRateLimiter(
            $container->get(Connection::class),
            $container->get(Clock::class),
            $container->get(InvitationRatePolicy::class)
        ));
    $container->set(InvitationMutationResponder::class, static fn(Container $container): InvitationMutationResponder =>
        new InvitationMutationResponder($container->get(JSendResponseFactory::class)));
    foreach ([RetryInvitationAction::class, ResendInvitationAction::class, CorrectInvitationAction::class] as $action) {
        $container->set($action, static fn(Container $container) => new $action(
            $container->get(CommandBus::class),
            $container->get(QueryBus::class),
            $container->get(InvitationRateLimiter::class),
            $container->get(InvitationMutationResponder::class)
        ));
    }
    $container->set(IssueInvitationHandler::class, static fn(Container $container): IssueInvitationHandler =>
        new IssueInvitationHandler(
            $container->get(CommandBus::class),
            $container->get(QueryBus::class),
            $container->get(TransactionalUnitOfWork::class),
            $container->get(MembershipEvidenceRepository::class),
            $container->get(EventDispatcher::class)
        ));
    $container->get('messaging.command.router')->registerHandlers([
        IssueInvitationHandler::commandRegistration() => IssueInvitationHandler::class
    ]);
    $container->set(IssueInvitationResponder::class, static fn(Container $container): IssueInvitationResponder =>
        new IssueInvitationResponder($container->get(JSendResponseFactory::class)));
    $container->set(ReadInvitationStatusResponder::class, static fn(
        Container $container
    ): ReadInvitationStatusResponder =>
        new ReadInvitationStatusResponder($container->get(JSendResponseFactory::class)));
    $container->set(IssueInvitationAction::class, static fn(Container $container): IssueInvitationAction =>
        new IssueInvitationAction(
            $container->get(PermissionGuard::class),
            $container->get(InvitationRateLimiter::class),
            $container->get(InstallationAssignmentPolicy::class),
            $container->get(CommandBus::class),
            $container->get(QueryBus::class),
            $container->get(IssueInvitationResponder::class)
        ));
    $container->set(IssueOrdinaryInvitationResponder::class, static fn(Container $container) =>
        new IssueOrdinaryInvitationResponder($container->get(JSendResponseFactory::class)));
    $container->set(IssueOrdinaryInvitationAction::class, static fn(Container $container) =>
        new IssueOrdinaryInvitationAction(
            $container->get(InvitationRateLimiter::class),
            $container->get(CommandBus::class),
            $container->get(IssueOrdinaryInvitationResponder::class)
        ));
    $container->set(ReadInvitationStatusAction::class, static fn(Container $container): ReadInvitationStatusAction =>
        new ReadInvitationStatusAction(
            $container->get(QueryBus::class),
            $container->get(InvitationRateLimiter::class),
            $container->get(ReadInvitationStatusResponder::class)
        ));
};
