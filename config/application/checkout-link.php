<?php

declare(strict_types=1);

use App\Adapter\Http\Action\Api\V1\Projects\DesignateWorktreeAction;
use App\Adapter\Http\Action\Api\V1\Projects\ExplainCheckoutMatchAction;
use App\Adapter\Http\Action\Api\V1\Projects\LinkCheckoutAction;
use App\Adapter\Http\Action\Api\V1\Projects\ListProjectCheckoutsAction;
use App\Adapter\Http\Action\Api\V1\Projects\PreviewCheckoutLinkAction;
use App\Adapter\Http\Action\Api\V1\Projects\RelinkCheckoutAction;
use App\Adapter\Http\Api\V1\Projects\ProjectWorkspaceAdmission;
use App\Adapter\Http\Responder\Api\V1\Projects\CheckoutMatchResponder;
use App\Adapter\Http\Responder\Api\V1\Projects\PreviewCheckoutLinkResponder;
use App\Adapter\Http\Responder\Api\V1\Projects\ProjectCheckoutsResponder;
use App\Adapter\Http\Responder\Api\V1\Projects\ProjectMutationResponder;
use App\Adapter\Installation\ApprovedRootAccess;
use App\Adapter\Installation\ApprovedRootCheckoutObserver;
use App\Adapter\Installation\ReadOnlyGitConfig;
use App\Adapter\Persistence\Workspace\Checkout\PostgresCheckoutLinkAudit;
use App\Adapter\Persistence\Workspace\Checkout\PostgresCheckoutRepository;
use App\Adapter\Persistence\Workspace\Worktree\PostgresWorktreeRepository;
use App\Application\Workspace\Checkout\CheckoutLinkAudit;
use App\Application\Workspace\Checkout\CheckoutLinkConfirmation;
use App\Application\Workspace\Checkout\CheckoutObserver;
use App\Application\Workspace\Checkout\CommandHandler\LinkCheckoutHandler;
use App\Application\Workspace\Checkout\CommandHandler\RelinkCheckoutHandler;
use App\Application\Workspace\Checkout\InspectCheckoutLink;
use App\Application\Workspace\Checkout\QueryHandler\ExplainCheckoutMatchHandler;
use App\Application\Workspace\Checkout\QueryHandler\ListProjectCheckoutsHandler;
use App\Application\Workspace\Checkout\QueryHandler\PreviewCheckoutLinkHandler;
use App\Application\Workspace\Worktree\CommandHandler\DesignateWorktreeHandler;
use App\Domain\Workspace\Checkout\CheckoutRepository;
use App\Domain\Workspace\Checkout\Query\ExplainCheckoutMatch;
use App\Domain\Workspace\Checkout\Query\ListProjectCheckouts;
use App\Domain\Workspace\Checkout\Query\PreviewCheckoutLink;
use App\Domain\Workspace\Host\HostRepository;
use App\Domain\Workspace\Project\ProjectRepository;
use App\Domain\Workspace\Worktree\WorktreeRepository;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Application\Service\Container;

return static function (Container $container): void {
    $container->set(ReadOnlyGitConfig::class, static fn(): ReadOnlyGitConfig => new ReadOnlyGitConfig());
    $container->set(CheckoutObserver::class, static fn(Container $container): CheckoutObserver =>
        new ApprovedRootCheckoutObserver(
            $container->get(ApprovedRootAccess::class),
            $container->get(ReadOnlyGitConfig::class)
        ));
    $container->set(CheckoutLinkConfirmation::class, static fn(Container $container): CheckoutLinkConfirmation =>
        new CheckoutLinkConfirmation(
            $container->get(Clock::class),
            hash_hkdf('sha256', (string) getenv('APP_CSRF_MAC_KEY'), 32, 'agent-os-checkout-link-v1')
        ));
    $container->set(InspectCheckoutLink::class, static fn(Container $container): InspectCheckoutLink =>
        new InspectCheckoutLink($container->get(CheckoutObserver::class)));
    $container->set(PreviewCheckoutLinkHandler::class, static fn(Container $container): PreviewCheckoutLinkHandler =>
        new PreviewCheckoutLinkHandler(
            $container->get(InspectCheckoutLink::class),
            $container->get(ProjectRepository::class),
            $container->get(HostRepository::class),
            $container->get(CheckoutLinkConfirmation::class),
            $container->get(CheckoutRepository::class),
            $container->get(WorktreeRepository::class)
        ));
    $container->set(CheckoutRepository::class, static fn(Container $container): CheckoutRepository =>
        new PostgresCheckoutRepository($container->get(Connection::class)));
    $container->set(WorktreeRepository::class, static fn(Container $container): WorktreeRepository =>
        new PostgresWorktreeRepository($container->get(Connection::class)));
    $container->set(CheckoutLinkAudit::class, static fn(Container $container): CheckoutLinkAudit =>
        new PostgresCheckoutLinkAudit($container->get(Connection::class)));
    $container->set(ListProjectCheckoutsHandler::class, static fn(Container $container): ListProjectCheckoutsHandler =>
        new ListProjectCheckoutsHandler(
            $container->get(ProjectRepository::class),
            $container->get(WorktreeRepository::class),
            $container->get(InspectCheckoutLink::class),
            $container->get(HostRepository::class),
            $container->get(CheckoutLinkAudit::class)
        ));
    $container->set(ExplainCheckoutMatchHandler::class, static fn(Container $container): ExplainCheckoutMatchHandler =>
        new ExplainCheckoutMatchHandler(
            $container->get(InspectCheckoutLink::class),
            $container->get(ProjectRepository::class),
            $container->get(HostRepository::class),
            $container->get(CheckoutLinkConfirmation::class),
            $container->get(CheckoutRepository::class),
            $container->get(WorktreeRepository::class)
        ));
    $container->get('messaging.query.router')->registerHandlers([
        ExplainCheckoutMatch::class => ExplainCheckoutMatchHandler::class,
        PreviewCheckoutLink::class  => PreviewCheckoutLinkHandler::class,
        ListProjectCheckouts::class => ListProjectCheckoutsHandler::class
    ]);
    $container->set(LinkCheckoutHandler::class, static fn(Container $container): LinkCheckoutHandler =>
        new LinkCheckoutHandler(
            $container->get(InspectCheckoutLink::class),
            $container->get(ProjectRepository::class),
            $container->get(HostRepository::class),
            $container->get(CheckoutLinkConfirmation::class),
            $container->get(CheckoutRepository::class),
            $container->get(WorktreeRepository::class),
            $container->get(CheckoutLinkAudit::class),
            $container->get(TransactionalUnitOfWork::class),
            $container->get(EventDispatcher::class),
            $container->get(Clock::class)
        ));
    $container->set(DesignateWorktreeHandler::class, static fn(Container $container): DesignateWorktreeHandler =>
        new DesignateWorktreeHandler(
            $container->get(ProjectRepository::class),
            $container->get(InspectCheckoutLink::class),
            $container->get(HostRepository::class),
            $container->get(CheckoutRepository::class),
            $container->get(WorktreeRepository::class),
            $container->get(CheckoutLinkAudit::class),
            $container->get(TransactionalUnitOfWork::class),
            $container->get(EventDispatcher::class),
            $container->get(Clock::class)
        ));
    $container->set(RelinkCheckoutHandler::class, static fn(Container $container): RelinkCheckoutHandler =>
        new RelinkCheckoutHandler(
            $container->get(InspectCheckoutLink::class),
            $container->get(ProjectRepository::class),
            $container->get(HostRepository::class),
            $container->get(CheckoutLinkConfirmation::class),
            $container->get(CheckoutRepository::class),
            $container->get(WorktreeRepository::class),
            $container->get(CheckoutLinkAudit::class),
            $container->get(TransactionalUnitOfWork::class),
            $container->get(EventDispatcher::class),
            $container->get(Clock::class)
        ));
    $container->get('messaging.command.router')->registerHandlers([
        RelinkCheckoutHandler::commandRegistration()    => RelinkCheckoutHandler::class,
        LinkCheckoutHandler::commandRegistration()      => LinkCheckoutHandler::class,
        DesignateWorktreeHandler::commandRegistration() => DesignateWorktreeHandler::class
    ]);
    $container->set(
        PreviewCheckoutLinkResponder::class,
        static fn(Container $container): PreviewCheckoutLinkResponder =>
            new PreviewCheckoutLinkResponder($container->get(JSendResponseFactory::class))
    );
    $container->set(PreviewCheckoutLinkAction::class, static fn(Container $container): PreviewCheckoutLinkAction =>
        new PreviewCheckoutLinkAction(
            $container->get(QueryBus::class),
            $container->get(ProjectWorkspaceAdmission::class),
            $container->get(PreviewCheckoutLinkResponder::class)
        ));
    $container->set(ProjectCheckoutsResponder::class, static fn(Container $container): ProjectCheckoutsResponder =>
        new ProjectCheckoutsResponder($container->get(JSendResponseFactory::class)));
    $container->set(ListProjectCheckoutsAction::class, static fn(Container $container): ListProjectCheckoutsAction =>
        new ListProjectCheckoutsAction(
            $container->get(QueryBus::class),
            $container->get(ProjectWorkspaceAdmission::class),
            $container->get(ProjectCheckoutsResponder::class)
        ));
    $container->set(CheckoutMatchResponder::class, static fn(Container $container): CheckoutMatchResponder =>
        new CheckoutMatchResponder($container->get(JSendResponseFactory::class)));
    $container->set(ExplainCheckoutMatchAction::class, static fn(Container $container): ExplainCheckoutMatchAction =>
        new ExplainCheckoutMatchAction(
            $container->get(QueryBus::class),
            $container->get(ProjectWorkspaceAdmission::class),
            $container->get(CheckoutMatchResponder::class)
        ));
    $container->set(RelinkCheckoutAction::class, static fn(Container $container): RelinkCheckoutAction =>
        new RelinkCheckoutAction(
            $container->get(CommandBus::class),
            $container->get(ProjectWorkspaceAdmission::class),
            $container->get(ProjectMutationResponder::class)
        ));
    foreach ([LinkCheckoutAction::class, DesignateWorktreeAction::class] as $action) {
        $container->set($action, static fn(Container $container): LinkCheckoutAction|DesignateWorktreeAction =>
            new $action(
                $container->get(CommandBus::class),
                $container->get(ProjectWorkspaceAdmission::class),
                $container->get(ProjectCheckoutsResponder::class)
            ));
    }
};
