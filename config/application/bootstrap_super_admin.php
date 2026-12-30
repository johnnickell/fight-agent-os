<?php

declare(strict_types=1);

use App\Adapter\Console\BootstrapInvitationCommand;
use App\Adapter\Console\BootstrapSuperAdminCommand;
use App\Adapter\Persistence\Bootstrap\PostgresBootstrapEvidenceRepository;
use App\Adapter\Persistence\Locking\AuthorizationReferenceFences;
use App\Application\Bootstrap\BootstrapEvidenceLookup;
use App\Application\Bootstrap\QueryHandler\FindBootstrapRecordHandler;
use App\Domain\Authorization\InstallationManagedPolicy;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Application\AccessControl\ActivationGrant\Service\ActivationCredentialGenerator;
use Fight\AccessControl\Application\AccessControl\ActivationGrant\Service\InvitationDeliveryCipher;
use Fight\AccessControl\Application\AccessControl\Bootstrap\CommandHandler\BootstrapSuperAdminHandler;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrantRepository;
use Fight\AccessControl\Domain\AccessControl\Audit\SystemId;
use Fight\AccessControl\Domain\AccessControl\ManagedPolicy\ManagedPolicy;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionRepository;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRepository;
use Fight\AccessControl\Domain\AccessControl\User\UserRepository;
use Fight\Common\Application\Messaging\Command\SynchronousCommandBus;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Application\Service\Container;

return static function (Container $container): void {
    $container->set(SystemId::class, static fn(): SystemId => SystemId::generate());
    $container->set(PostgresBootstrapEvidenceRepository::class, static fn(Container $container) =>
        new PostgresBootstrapEvidenceRepository(
            $container->get(Connection::class),
            $container->get(AuthorizationReferenceFences::class),
            RoleId::fromString(InstallationManagedPolicy::SUPER_ADMIN_ROLE_ID),
            getenv('APP_BOOTSTRAP_PROVENANCE') === 'verified-unbootstrapped'
        ));
    $container->set(BootstrapEvidenceLookup::class, static fn(Container $container): BootstrapEvidenceLookup =>
        $container->get(PostgresBootstrapEvidenceRepository::class));
    $container->set(FindBootstrapRecordHandler::class, static fn(Container $container): FindBootstrapRecordHandler =>
        new FindBootstrapRecordHandler($container->get(BootstrapEvidenceLookup::class)));
    $container->get('messaging.query.router')->registerHandlers([
        FindBootstrapRecordHandler::queryRegistration() => FindBootstrapRecordHandler::class
    ]);
    $container->set(BootstrapSuperAdminHandler::class, static fn(Container $container) =>
        new BootstrapSuperAdminHandler(
            $container->get(ManagedPolicy::class),
            $container->get(PostgresBootstrapEvidenceRepository::class),
            $container->get(UserRepository::class),
            $container->get(RoleRepository::class),
            $container->get(PermissionRepository::class),
            $container->get(ActivationGrantRepository::class),
            $container->get(TransactionalUnitOfWork::class),
            $container->get(ActivationCredentialGenerator::class),
            $container->get(InvitationDeliveryCipher::class),
            $container->get(Clock::class)
        ));
    $container->get('messaging.command.router')->registerHandlers([
        BootstrapSuperAdminHandler::commandRegistration() => BootstrapSuperAdminHandler::class
    ]);
    $container->set(BootstrapSuperAdminCommand::class, static fn(Container $container) =>
        new BootstrapSuperAdminCommand(
            $container->get(SynchronousCommandBus::class),
            $container->get(SystemId::class)
        ));
    $container->set(BootstrapInvitationCommand::class, static fn(Container $container) =>
        new BootstrapInvitationCommand(
            $container->get(QueryBus::class),
            $container->get(SynchronousCommandBus::class),
            $container->get(SystemId::class)
        ));
};
