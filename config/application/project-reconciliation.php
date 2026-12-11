<?php

declare(strict_types=1);

use App\Adapter\Http\Action\Api\V1\Projects\ArchiveProjectAction;
use App\Adapter\Http\Action\Api\V1\Projects\ChangeProjectSourceAction;
use App\Adapter\Http\Action\Api\V1\Projects\ListProjectHistoryAction;
use App\Adapter\Http\Action\Api\V1\Projects\PreviewProjectSourceChangeAction;
use App\Adapter\Http\Action\Api\V1\Projects\RestoreProjectAction;
use App\Adapter\Http\Api\V1\Projects\ProjectWorkspaceAdmission;
use App\Adapter\Http\Responder\Api\V1\Projects\ProjectMutationResponder;
use App\Adapter\Http\Responder\Api\V1\Projects\ProjectReconciliationReadsResponder;
use App\Adapter\Persistence\Workspace\Project\PostgresProjectChangeAudit;
use App\Application\Workspace\CommandHandler\Project\ArchiveProjectHandler;
use App\Application\Workspace\CommandHandler\Project\ChangeProjectSourceHandler;
use App\Application\Workspace\CommandHandler\Project\RestoreProjectHandler;
use App\Application\Workspace\Project\ProjectArchiveReferences;
use App\Application\Workspace\Project\ProjectChangeAudit;
use App\Application\Workspace\Project\QueryHandler\ListProjectHistoryHandler;
use App\Application\Workspace\Project\QueryHandler\PreviewProjectSourceChangeHandler;
use App\Domain\Workspace\Project\Command\ArchiveProject;
use App\Domain\Workspace\Project\Command\ChangeProjectSource;
use App\Domain\Workspace\Project\Command\RestoreProject;
use App\Domain\Workspace\Project\ProjectRepository;
use App\Domain\Workspace\Project\Query\ListProjectHistory;
use App\Domain\Workspace\Project\Query\PreviewProjectSourceChange;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Application\Service\Container;

return static function (Container $container): void {
    // No installed Planning or Execution owner creates references yet.
    $container->set(ProjectArchiveReferences::class, static fn(): ProjectArchiveReferences =>
        new ProjectArchiveReferences([]));
    $container->set(ProjectChangeAudit::class, static fn(Container $container): ProjectChangeAudit =>
        new PostgresProjectChangeAudit($container->get(Connection::class)));
    $container->set(ArchiveProjectHandler::class, static fn(Container $container): ArchiveProjectHandler =>
        new ArchiveProjectHandler(
            $container->get(ProjectRepository::class),
            $container->get(ProjectChangeAudit::class),
            $container->get(TransactionalUnitOfWork::class),
            $container->get(Clock::class),
            $container->get(EventDispatcher::class),
            $container->get(ProjectArchiveReferences::class)
        ));
    foreach ([RestoreProjectHandler::class, ChangeProjectSourceHandler::class] as $handler) {
        $container->set($handler, static fn(Container $container) => new $handler(
            $container->get(ProjectRepository::class),
            $container->get(ProjectChangeAudit::class),
            $container->get(TransactionalUnitOfWork::class),
            $container->get(Clock::class),
            $container->get(EventDispatcher::class)
        ));
    }
    $container->get('messaging.command.router')->registerHandlers([
        ArchiveProject::class      => ArchiveProjectHandler::class,
        RestoreProject::class      => RestoreProjectHandler::class,
        ChangeProjectSource::class => ChangeProjectSourceHandler::class
    ]);
    $container->set(ListProjectHistoryHandler::class, static fn(Container $container): ListProjectHistoryHandler =>
        new ListProjectHistoryHandler(
            $container->get(ProjectRepository::class),
            $container->get(ProjectChangeAudit::class)
        ));
    $container->set(
        PreviewProjectSourceChangeHandler::class,
        static fn(Container $container): PreviewProjectSourceChangeHandler =>
            new PreviewProjectSourceChangeHandler($container->get(ProjectRepository::class))
    );
    $container->get('messaging.query.router')->registerHandlers([
        ListProjectHistory::class         => ListProjectHistoryHandler::class,
        PreviewProjectSourceChange::class => PreviewProjectSourceChangeHandler::class
    ]);
    $container->set(
        ProjectReconciliationReadsResponder::class,
        static fn(Container $container): ProjectReconciliationReadsResponder =>
            new ProjectReconciliationReadsResponder($container->get(JSendResponseFactory::class))
    );
    foreach ([ListProjectHistoryAction::class, PreviewProjectSourceChangeAction::class] as $action) {
        $container->set($action, static fn(Container $container) => new $action(
            $container->get(QueryBus::class),
            $container->get(ProjectWorkspaceAdmission::class),
            $container->get(ProjectReconciliationReadsResponder::class)
        ));
    }
    $container->set(ProjectMutationResponder::class, static fn(Container $container): ProjectMutationResponder =>
        new ProjectMutationResponder($container->get(JSendResponseFactory::class)));
    foreach ([ArchiveProjectAction::class, RestoreProjectAction::class, ChangeProjectSourceAction::class] as $action) {
        $container->set($action, static fn(Container $container) => new $action(
            $container->get(CommandBus::class),
            $container->get(ProjectWorkspaceAdmission::class),
            $container->get(ProjectMutationResponder::class)
        ));
    }
};
