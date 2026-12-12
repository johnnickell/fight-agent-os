<?php

declare(strict_types=1);

use Fight\AccessControl\Application\AccessControl\ActivationGrant\CommandHandler\DeliverUserInvitationHandler;
use Fight\AccessControl\Application\AccessControl\ActivationGrant\CommandHandler\ExpireInvitationDeliveryHandler;
use Fight\AccessControl\Application\AccessControl\ActivationGrant\CommandHandler\ResendInvitationDeliveryHandler;
use Fight\AccessControl\Application\AccessControl\ActivationGrant\CommandHandler\RetryInvitationDeliveryHandler;
use Fight\AccessControl\Application\AccessControl\ActivationGrant\Service\ActivationCredentialGenerator;
use Fight\AccessControl\Application\AccessControl\ActivationGrant\Service\InvitationDeliveryCipher;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryProvider;
use Fight\AccessControl\Application\AccessControl\EmailChangeGrant\CommandHandler\ExpireEmailChangeHandler;
use Fight\AccessControl\Application\AccessControl\ManagedPolicy\CommandHandler\ReconcileManagedPolicyHandler;
use Fight\AccessControl\Application\AccessControl\ManagedPolicy\ManagedPolicyUnitOfWork;
use Fight\AccessControl\Application\AccessControl\ManagedPolicy\Service\ManagedPolicyPlanner;
use Fight\AccessControl\Application\AccessControl\PasswordResetGrant\CommandHandler\DeliverPasswordResetHandler;
use Fight\AccessControl\Application\AccessControl\PasswordResetGrant\CommandHandler\ExpirePasswordResetDeliveryHandler;
use Fight\AccessControl\Application\AccessControl\PasswordResetGrant\Service\PasswordResetDeliveryCipher;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Application\AccessControl\User\CommandHandler\AssignRoleToUserHandler;
use Fight\AccessControl\Application\AccessControl\User\CommandHandler\CorrectPendingInvitationHandler;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrantRepository;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\DeliverUserInvitation;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\ExpireInvitationDelivery;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\ResendInvitationDelivery;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\RetryInvitationDelivery;
use Fight\AccessControl\Domain\AccessControl\Audit\AuditEvidenceRepository;
use Fight\AccessControl\Domain\AccessControl\EmailChangeGrant\Command\ExpireEmailChange;
use Fight\AccessControl\Domain\AccessControl\EmailChangeGrant\EmailChangeGrantRepository;
use Fight\AccessControl\Domain\AccessControl\ManagedPolicy\Command\ReconcileManagedPolicy;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\Command\DeliverPasswordReset;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\Command\ExpirePasswordResetDelivery;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetGrantRepository;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionRepository;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRepository;
use Fight\AccessControl\Domain\AccessControl\User\Command\AssignRoleToUser;
use Fight\AccessControl\Domain\AccessControl\User\Command\CorrectPendingInvitation;
use Fight\AccessControl\Domain\AccessControl\User\UserRepository;
use Fight\Common\Adapter\Messaging\Command\Sync\CommandPipeline;
use Fight\Common\Adapter\Messaging\Command\Sync\Routing\ServiceAwareCommandRouter;
use Fight\Common\Adapter\Messaging\Command\Sync\RoutingCommandBus;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Command\SynchronousCommandBus;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Application\Service\Container;

return static function (Container $container): void {
    $services = [
        'messaging.command.router'                => static function (Container $container): ServiceAwareCommandRouter {
            return new ServiceAwareCommandRouter($container);
        },
        'messaging.command.routing'               => static function (Container $container): RoutingCommandBus {
            return new RoutingCommandBus($container->get('messaging.command.router'));
        },
        'messaging.command.bus'                   => static fn(Container $container): CommandPipeline =>
            new CommandPipeline($container->get('messaging.command.routing')),
        CommandBus::class                         => static function (Container $container): CommandBus {
            return $container->get('messaging.command.bus');
        },
        SynchronousCommandBus::class              => static function (Container $container): SynchronousCommandBus {
            return $container->get('messaging.command.bus');
        },
        RetryInvitationDeliveryHandler::class     => static fn(Container $container): RetryInvitationDeliveryHandler =>
            new RetryInvitationDeliveryHandler(
                $container->get(ActivationGrantRepository::class),
                $container->get(TransactionalUnitOfWork::class),
                $container->get(Clock::class),
                $container->get(EventDispatcher::class),
                $container->get(AuditEvidenceRepository::class)
            ),
        ResendInvitationDeliveryHandler::class    => static fn(Container $container): ResendInvitationDeliveryHandler =>
            new ResendInvitationDeliveryHandler(
                $container->get(ActivationGrantRepository::class),
                $container->get(TransactionalUnitOfWork::class),
                $container->get(ActivationCredentialGenerator::class),
                $container->get(InvitationDeliveryCipher::class),
                $container->get(Clock::class),
                $container->get(EventDispatcher::class),
                $container->get(AuditEvidenceRepository::class)
            ),
        CorrectPendingInvitationHandler::class    => static fn(Container $container): CorrectPendingInvitationHandler =>
            new CorrectPendingInvitationHandler(
                $container->get(UserRepository::class),
                $container->get(ActivationGrantRepository::class),
                $container->get(TransactionalUnitOfWork::class),
                $container->get(ActivationCredentialGenerator::class),
                $container->get(InvitationDeliveryCipher::class),
                $container->get(Clock::class),
                $container->get(EventDispatcher::class),
                $container->get(AuditEvidenceRepository::class)
            ),
        AssignRoleToUserHandler::class            => static fn(Container $container): AssignRoleToUserHandler =>
            new AssignRoleToUserHandler(
                $container->get(UserRepository::class),
                $container->get(RoleRepository::class),
                $container->get(Clock::class),
                $container->get(TransactionalUnitOfWork::class),
                $container->get(EventDispatcher::class),
                $container->get(AuditEvidenceRepository::class)
            ),
        ReconcileManagedPolicyHandler::class      => static function (
            Container $container
        ): ReconcileManagedPolicyHandler {
            return new ReconcileManagedPolicyHandler(
                $container->get(PermissionRepository::class),
                $container->get(RoleRepository::class),
                $container->get(ManagedPolicyPlanner::class),
                $container->get(ManagedPolicyUnitOfWork::class),
                $container->get(EventDispatcher::class),
                $container->get(Clock::class)
            );
        },
        ExpireInvitationDeliveryHandler::class    => static function (
            Container $container
        ): ExpireInvitationDeliveryHandler {
            return new ExpireInvitationDeliveryHandler(
                $container->get(ActivationGrantRepository::class),
                $container->get(TransactionalUnitOfWork::class),
                $container->get(EventDispatcher::class),
                $container->get(AuditEvidenceRepository::class)
            );
        },
        ExpirePasswordResetDeliveryHandler::class => static function (
            Container $container
        ): ExpirePasswordResetDeliveryHandler {
            return new ExpirePasswordResetDeliveryHandler(
                $container->get(PasswordResetGrantRepository::class),
                $container->get(TransactionalUnitOfWork::class),
                $container->get(EventDispatcher::class),
                $container->get(AuditEvidenceRepository::class)
            );
        },
        ExpireEmailChangeHandler::class           => static function (Container $container): ExpireEmailChangeHandler {
            return new ExpireEmailChangeHandler(
                $container->get(UserRepository::class),
                $container->get(EmailChangeGrantRepository::class),
                $container->get(TransactionalUnitOfWork::class),
                $container->get(EventDispatcher::class),
                $container->get(AuditEvidenceRepository::class)
            );
        },
        DeliverUserInvitationHandler::class       => static function (
            Container $container
        ): DeliverUserInvitationHandler {
            return new DeliverUserInvitationHandler(
                $container->get(ActivationGrantRepository::class),
                $container->get(TransactionalUnitOfWork::class),
                $container->get(InvitationDeliveryCipher::class),
                $container->get(CredentialDeliveryProvider::class),
                $container->get(Clock::class),
                $container->get(EventDispatcher::class),
                $container->get(AuditEvidenceRepository::class)
            );
        },
        DeliverPasswordResetHandler::class        => static function (
            Container $container
        ): DeliverPasswordResetHandler {
            return new DeliverPasswordResetHandler(
                $container->get(PasswordResetGrantRepository::class),
                $container->get(TransactionalUnitOfWork::class),
                $container->get(PasswordResetDeliveryCipher::class),
                $container->get(CredentialDeliveryProvider::class),
                $container->get(Clock::class),
                $container->get(EventDispatcher::class),
                $container->get(UserRepository::class),
                $container->get(AuditEvidenceRepository::class)
            );
        }
    ];
    foreach ($services as $id => $factory) {
        $container->set($id, $factory);
    }
    $container->get('messaging.command.router')->registerHandlers([
        RetryInvitationDelivery::class     => RetryInvitationDeliveryHandler::class,
        ResendInvitationDelivery::class    => ResendInvitationDeliveryHandler::class,
        CorrectPendingInvitation::class    => CorrectPendingInvitationHandler::class,
        AssignRoleToUser::class            => AssignRoleToUserHandler::class,
        ReconcileManagedPolicy::class      => ReconcileManagedPolicyHandler::class,
        ExpireInvitationDelivery::class    => ExpireInvitationDeliveryHandler::class,
        ExpirePasswordResetDelivery::class => ExpirePasswordResetDeliveryHandler::class,
        ExpireEmailChange::class           => ExpireEmailChangeHandler::class,
        DeliverUserInvitation::class       => DeliverUserInvitationHandler::class,
        DeliverPasswordReset::class        => DeliverPasswordResetHandler::class
    ]);
};
