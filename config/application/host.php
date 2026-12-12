<?php

declare(strict_types=1);

use App\Adapter\Console\InitialHostCommand;
use App\Adapter\Persistence\Workspace\Host\PostgresHostEnrollmentAudit;
use App\Adapter\Persistence\Workspace\Host\PostgresHostRepository;
use App\Application\Workspace\Host\CommandHandler\EnrollInitialHostHandler;
use App\Application\Workspace\Host\HostEnrollmentAudit;
use App\Application\Workspace\Host\QueryHandler\FindInitialHostHandler;
use App\Domain\Workspace\Host\HostRepository;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Application\Service\Container;

return static function (Container $container): void {
    $container->set(HostRepository::class, static fn(Container $container): HostRepository =>
        new PostgresHostRepository($container->get(Connection::class)));
    $container->set(HostEnrollmentAudit::class, static fn(Container $container): HostEnrollmentAudit =>
        new PostgresHostEnrollmentAudit($container->get(Connection::class)));
    $container->set(EnrollInitialHostHandler::class, static fn(Container $container): EnrollInitialHostHandler =>
        new EnrollInitialHostHandler(
            $container->get(HostRepository::class),
            $container->get(HostEnrollmentAudit::class),
            $container->get(TransactionalUnitOfWork::class),
            $container->get(Clock::class),
            $container->get(EventDispatcher::class)
        ));
    $container->set(FindInitialHostHandler::class, static fn(Container $container): FindInitialHostHandler =>
        new FindInitialHostHandler($container->get(HostRepository::class)));
    $container->set(InitialHostCommand::class, static fn(Container $container): InitialHostCommand =>
        new InitialHostCommand($container->get(CommandBus::class), $container->get(QueryBus::class)));
    $container->get('messaging.command.router')->registerHandlers([
        EnrollInitialHostHandler::commandRegistration() => EnrollInitialHostHandler::class
    ]);
    $container->get('messaging.query.router')->registerHandlers([
        FindInitialHostHandler::queryRegistration() => FindInitialHostHandler::class
    ]);
};
