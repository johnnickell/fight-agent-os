<?php

declare(strict_types=1);

use App\Adapter\Http\Action\Api\V1\Wayfinder\CreateWayfinderMapAction;
use App\Adapter\Http\Action\Api\V1\Wayfinder\CreateWayfinderTicketAction;
use App\Adapter\Http\Action\Api\V1\Wayfinder\GetWayfinderMapAction;
use App\Adapter\Http\Action\Api\V1\Wayfinder\GetWayfinderTicketAction;
use App\Adapter\Http\Action\Api\V1\Wayfinder\ListWayfinderMapsAction;
use App\Adapter\Http\Action\Api\V1\Wayfinder\PreviewWayfinderMapCreationAction;
use App\Adapter\Http\Action\Api\V1\Wayfinder\PreviewWayfinderTicketCreationAction;
use App\Adapter\Http\Api\V1\Projects\ProjectWorkspaceAdmission;
use App\Adapter\Http\Api\V1\Wayfinder\WayfinderAdmission;
use App\Adapter\Http\Responder\Api\V1\Wayfinder\WayfinderResponder;
use App\Adapter\Persistence\Planning\PostgresWayfinderCreationAudit;
use App\Adapter\Persistence\Planning\PostgresWayfinderRepository;
use App\Adapter\Persistence\Planning\PostgresWayfinderViews;
use App\Application\Planning\WayfinderCreationAudit;
use App\Application\Planning\WayfinderMap\CommandHandler\CreateWayfinderMapHandler;
use App\Application\Planning\WayfinderMap\QueryHandler\GetWayfinderMapHandler;
use App\Application\Planning\WayfinderMap\QueryHandler\ListWayfinderMapsHandler;
use App\Application\Planning\WayfinderMap\QueryHandler\PreviewWayfinderMapCreationHandler;
use App\Application\Planning\WayfinderTicket\CommandHandler\CreateWayfinderTicketHandler;
use App\Application\Planning\WayfinderTicket\QueryHandler\GetWayfinderTicketHandler;
use App\Application\Planning\WayfinderTicket\QueryHandler\PreviewWayfinderTicketCreationHandler;
use App\Application\Planning\WayfinderViews;
use App\Domain\Planning\WayfinderMap\Command\CreateWayfinderMap;
use App\Domain\Planning\WayfinderMap\Event\WayfinderMapCreated;
use App\Domain\Planning\WayfinderMap\Query\GetWayfinderMap;
use App\Domain\Planning\WayfinderMap\Query\ListWayfinderMaps;
use App\Domain\Planning\WayfinderMap\Query\PreviewWayfinderMapCreation;
use App\Domain\Planning\WayfinderMap\WayfinderMapRepository;
use App\Domain\Planning\WayfinderTicket\Command\CreateWayfinderTicket;
use App\Domain\Planning\WayfinderTicket\Event\WayfinderTicketCreated;
use App\Domain\Planning\WayfinderTicket\Query\GetWayfinderTicket;
use App\Domain\Planning\WayfinderTicket\Query\PreviewWayfinderTicketCreation;
use App\Domain\Planning\WayfinderTicket\WayfinderTicketRepository;
use App\Domain\Workspace\Project\ProjectRepository;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\Common\Adapter\EventSourcing\Dbal\DbalEventStore;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Application\Service\Container;
use Fight\Common\Domain\EventSourcing\EventMapper;
use Fight\Common\Domain\EventSourcing\EventMapping;
use Fight\Common\Domain\EventSourcing\EventStore;

return static function (Container $container): void {
    $container->set(EventMapper::class, static function (): EventMapper {
        $mapper = new EventMapper([]);
        $mapper->register('planning', new EventMapping('wayfinder_map_created', WayfinderMapCreated::class, 1));
        $mapper->register('planning', new EventMapping('wayfinder_ticket_created', WayfinderTicketCreated::class, 1));

        return $mapper;
    });
    $container->set(EventStore::class, static fn(Container $container): EventStore =>
        new DbalEventStore($container->get(Connection::class), $container->get(EventMapper::class)));
    $container->set('wayfinder.committed-event-store', static fn(Container $container): EventStore =>
        new DbalEventStore(
            DriverManager::getConnection($container->get(Connection::class)->getParams()),
            $container->get(EventMapper::class)
        ));
    $container->set(PostgresWayfinderRepository::class, static fn(Container $container): PostgresWayfinderRepository =>
        new PostgresWayfinderRepository(
            $container->get(Connection::class),
            $container->get(EventStore::class),
            $container->get('wayfinder.committed-event-store')
        ));
    $container->set(WayfinderMapRepository::class, static fn(Container $container): WayfinderMapRepository =>
        $container->get(PostgresWayfinderRepository::class));
    $container->set(WayfinderTicketRepository::class, static fn(Container $container): WayfinderTicketRepository =>
        $container->get(PostgresWayfinderRepository::class));
    $container->set(WayfinderCreationAudit::class, static fn(Container $container): WayfinderCreationAudit =>
        new PostgresWayfinderCreationAudit($container->get(Connection::class)));
    $container->set(CreateWayfinderMapHandler::class, static fn(Container $container): CreateWayfinderMapHandler =>
        new CreateWayfinderMapHandler(
            $container->get(ProjectRepository::class),
            $container->get(WayfinderMapRepository::class),
            $container->get(WayfinderCreationAudit::class),
            $container->get(TransactionalUnitOfWork::class),
            $container->get(Clock::class),
            $container->get(EventDispatcher::class)
        ));
    $container->set(CreateWayfinderTicketHandler::class, static fn(Container $container) =>
        new CreateWayfinderTicketHandler(
            $container->get(ProjectRepository::class),
            $container->get(WayfinderMapRepository::class),
            $container->get(WayfinderTicketRepository::class),
            $container->get(WayfinderCreationAudit::class),
            $container->get(TransactionalUnitOfWork::class),
            $container->get(Clock::class),
            $container->get(EventDispatcher::class)
        ));
    $container->get('messaging.command.router')->registerHandlers([
        CreateWayfinderMap::class    => CreateWayfinderMapHandler::class,
        CreateWayfinderTicket::class => CreateWayfinderTicketHandler::class
    ]);
    $container->set(WayfinderViews::class, static fn(Container $container): WayfinderViews =>
        new PostgresWayfinderViews($container->get(Connection::class), $container->get(EventStore::class)));
    $queryHandlers = [
        GetWayfinderMap::class                => GetWayfinderMapHandler::class,
        ListWayfinderMaps::class              => ListWayfinderMapsHandler::class,
        GetWayfinderTicket::class             => GetWayfinderTicketHandler::class,
        PreviewWayfinderMapCreation::class    => PreviewWayfinderMapCreationHandler::class,
        PreviewWayfinderTicketCreation::class => PreviewWayfinderTicketCreationHandler::class
    ];
    foreach ($queryHandlers as $handler) {
        $container->set($handler, static fn(Container $container) =>
            new $handler($container->get(WayfinderViews::class)));
    }
    $container->get('messaging.query.router')->registerHandlers($queryHandlers);
    $container->set(WayfinderAdmission::class, static fn(Container $container): WayfinderAdmission =>
        new WayfinderAdmission(
            $container->get(ProjectWorkspaceAdmission::class),
            $container->get(QueryBus::class)
        ));
    $container->set(WayfinderResponder::class, static fn(Container $container): WayfinderResponder =>
        new WayfinderResponder($container->get(JSendResponseFactory::class)));
    foreach ([CreateWayfinderMapAction::class, CreateWayfinderTicketAction::class] as $action) {
        $container->set($action, static fn(Container $container) => new $action(
            $container->get(CommandBus::class),
            $container->get(WayfinderAdmission::class),
            $container->get(WayfinderResponder::class)
        ));
    }
    $readActions = [
        GetWayfinderMapAction::class,
        GetWayfinderTicketAction::class,
        ListWayfinderMapsAction::class,
        PreviewWayfinderMapCreationAction::class,
        PreviewWayfinderTicketCreationAction::class
    ];
    foreach ($readActions as $action) {
        $container->set($action, static fn(Container $container) => new $action(
            $container->get(QueryBus::class),
            $container->get(WayfinderAdmission::class),
            $container->get(WayfinderResponder::class)
        ));
    }
};
