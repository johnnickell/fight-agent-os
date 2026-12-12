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
    $container->set(PreviewCheckoutLinkHandler::class, static fn(Container $c): PreviewCheckoutLinkHandler =>
        new PreviewCheckoutLinkHandler(
            $c->get(InspectCheckoutLink::class),
            $c->get(ProjectRepository::class),
            $c->get(HostRepository::class),
            $c->get(CheckoutLinkConfirmation::class),
            $c->get(CheckoutRepository::class),
            $c->get(WorktreeRepository::class)
        ));
    $container->set(CheckoutRepository::class, static fn(Container $c): CheckoutRepository =>
        new PostgresCheckoutRepository($c->get(Connection::class)));
    $container->set(WorktreeRepository::class, static fn(Container $c): WorktreeRepository =>
        new PostgresWorktreeRepository($c->get(Connection::class)));
    $container->set(CheckoutLinkAudit::class, static fn(Container $c): CheckoutLinkAudit =>
        new PostgresCheckoutLinkAudit($c->get(Connection::class)));
    $container->set(ListProjectCheckoutsHandler::class, static fn(Container $c): ListProjectCheckoutsHandler =>
        new ListProjectCheckoutsHandler(
            $c->get(ProjectRepository::class),
            $c->get(WorktreeRepository::class),
            $c->get(InspectCheckoutLink::class),
            $c->get(HostRepository::class),
            $c->get(CheckoutLinkAudit::class)
        ));
    $container->set(ExplainCheckoutMatchHandler::class, static fn(Container $c): ExplainCheckoutMatchHandler =>
        new ExplainCheckoutMatchHandler(
            $c->get(InspectCheckoutLink::class),
            $c->get(ProjectRepository::class),
            $c->get(HostRepository::class),
            $c->get(CheckoutLinkConfirmation::class),
            $c->get(CheckoutRepository::class),
            $c->get(WorktreeRepository::class)
        ));
    $container->get('messaging.query.router')->registerHandlers([
        ExplainCheckoutMatch::class => ExplainCheckoutMatchHandler::class,
        PreviewCheckoutLink::class  => PreviewCheckoutLinkHandler::class,
        ListProjectCheckouts::class => ListProjectCheckoutsHandler::class
    ]);
    $container->set(LinkCheckoutHandler::class, static fn(Container $c): LinkCheckoutHandler => new LinkCheckoutHandler(
        $c->get(InspectCheckoutLink::class),
        $c->get(ProjectRepository::class),
        $c->get(HostRepository::class),
        $c->get(CheckoutLinkConfirmation::class),
        $c->get(CheckoutRepository::class),
        $c->get(WorktreeRepository::class),
        $c->get(CheckoutLinkAudit::class),
        $c->get(TransactionalUnitOfWork::class),
        $c->get(EventDispatcher::class),
        $c->get(Clock::class)
    ));
    $container->set(DesignateWorktreeHandler::class, static fn(Container $c): DesignateWorktreeHandler =>
        new DesignateWorktreeHandler(
            $c->get(ProjectRepository::class),
            $c->get(InspectCheckoutLink::class),
            $c->get(HostRepository::class),
            $c->get(CheckoutRepository::class),
            $c->get(WorktreeRepository::class),
            $c->get(CheckoutLinkAudit::class),
            $c->get(TransactionalUnitOfWork::class),
            $c->get(EventDispatcher::class),
            $c->get(Clock::class)
        ));
    $container->set(RelinkCheckoutHandler::class, static fn(Container $c): RelinkCheckoutHandler =>
        new RelinkCheckoutHandler(
            $c->get(InspectCheckoutLink::class),
            $c->get(ProjectRepository::class),
            $c->get(HostRepository::class),
            $c->get(CheckoutLinkConfirmation::class),
            $c->get(CheckoutRepository::class),
            $c->get(WorktreeRepository::class),
            $c->get(CheckoutLinkAudit::class),
            $c->get(TransactionalUnitOfWork::class),
            $c->get(EventDispatcher::class),
            $c->get(Clock::class)
        ));
    $container->get('messaging.command.router')->registerHandlers([
        RelinkCheckoutHandler::commandRegistration()    => RelinkCheckoutHandler::class,
        LinkCheckoutHandler::commandRegistration()      => LinkCheckoutHandler::class,
        DesignateWorktreeHandler::commandRegistration() => DesignateWorktreeHandler::class
    ]);
    $container->set(PreviewCheckoutLinkResponder::class, static fn(Container $c): PreviewCheckoutLinkResponder =>
        new PreviewCheckoutLinkResponder($c->get(JSendResponseFactory::class)));
    $container->set(PreviewCheckoutLinkAction::class, static fn(Container $container): PreviewCheckoutLinkAction =>
        new PreviewCheckoutLinkAction(
            $container->get(QueryBus::class),
            $container->get(ProjectWorkspaceAdmission::class),
            $container->get(PreviewCheckoutLinkResponder::class)
        ));
    $container->set(ProjectCheckoutsResponder::class, static fn(Container $c): ProjectCheckoutsResponder =>
        new ProjectCheckoutsResponder($c->get(JSendResponseFactory::class)));
    $container->set(ListProjectCheckoutsAction::class, static fn(Container $c): ListProjectCheckoutsAction =>
        new ListProjectCheckoutsAction(
            $c->get(QueryBus::class),
            $c->get(ProjectWorkspaceAdmission::class),
            $c->get(ProjectCheckoutsResponder::class)
        ));
    $container->set(CheckoutMatchResponder::class, static fn(Container $c): CheckoutMatchResponder =>
        new CheckoutMatchResponder($c->get(JSendResponseFactory::class)));
    $container->set(ExplainCheckoutMatchAction::class, static fn(Container $c): ExplainCheckoutMatchAction =>
        new ExplainCheckoutMatchAction(
            $c->get(QueryBus::class),
            $c->get(ProjectWorkspaceAdmission::class),
            $c->get(CheckoutMatchResponder::class)
        ));
    $container->set(RelinkCheckoutAction::class, static fn(Container $c): RelinkCheckoutAction =>
        new RelinkCheckoutAction(
            $c->get(CommandBus::class),
            $c->get(ProjectWorkspaceAdmission::class),
            $c->get(ProjectMutationResponder::class)
        ));
    foreach ([LinkCheckoutAction::class, DesignateWorktreeAction::class] as $action) {
        $container->set($action, static fn(Container $c): LinkCheckoutAction|DesignateWorktreeAction =>
            new $action(
                $c->get(CommandBus::class),
                $c->get(ProjectWorkspaceAdmission::class),
                $c->get(ProjectCheckoutsResponder::class)
            ));
    }
};
