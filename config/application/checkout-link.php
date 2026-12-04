<?php

declare(strict_types=1);

use App\Adapter\Http\Action\Api\V1\Projects\PreviewCheckoutLinkAction;
use App\Adapter\Http\Api\V1\Projects\ProjectWorkspaceAdmission;
use App\Adapter\Http\Responder\Api\V1\Projects\PreviewCheckoutLinkResponder;
use App\Adapter\Installation\ApprovedRootAccess;
use App\Adapter\Installation\ApprovedRootCheckoutObserver;
use App\Adapter\Installation\ReadOnlyGitConfig;
use App\Adapter\Persistence\Workspace\Checkout\PostgresCheckoutLinkJournal;
use App\Application\Workspace\Checkout\CheckoutLinkIntentAudit;
use App\Application\Workspace\Checkout\CheckoutObserver;
use App\Application\Workspace\Checkout\CommandHandler\LinkCheckoutHandler;
use App\Application\Workspace\Checkout\CommandHandler\PrepareCheckoutLinkHandler;
use App\Application\Workspace\Checkout\InspectCheckoutLink;
use App\Application\Workspace\Checkout\QueryHandler\PreviewCheckoutLinkHandler;
use App\Domain\Workspace\Checkout\CheckoutLinkJournal;
use App\Domain\Workspace\Checkout\Command\LinkCheckout;
use App\Domain\Workspace\Checkout\Command\PrepareCheckoutLink;
use App\Domain\Workspace\Checkout\Query\PreviewCheckoutLink;
use App\Domain\Workspace\Host\HostRepository;
use App\Domain\Workspace\Project\ProjectRepository;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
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
    $container->set(InspectCheckoutLink::class, static fn(Container $container): InspectCheckoutLink =>
        new InspectCheckoutLink(
            $container->get(ProjectRepository::class),
            $container->get(HostRepository::class),
            $container->get(CheckoutObserver::class)
        ));
    // Private phases have no external entry and today's read-only observer cannot admit them.
    $container->set(PostgresCheckoutLinkJournal::class, static fn(Container $c): PostgresCheckoutLinkJournal =>
        new PostgresCheckoutLinkJournal($c->get(Connection::class)));
    $container->set(CheckoutLinkJournal::class, static fn(Container $c): CheckoutLinkJournal =>
        $c->get(PostgresCheckoutLinkJournal::class));
    $container->set(CheckoutLinkIntentAudit::class, static fn(Container $c): CheckoutLinkIntentAudit =>
        $c->get(PostgresCheckoutLinkJournal::class));
    $container->set(PrepareCheckoutLinkHandler::class, static fn(Container $container): PrepareCheckoutLinkHandler =>
        new PrepareCheckoutLinkHandler(
            $container->get(InspectCheckoutLink::class),
            $container->get(CheckoutLinkJournal::class),
            $container->get(TransactionalUnitOfWork::class),
            $container->get(Clock::class)
        ));
    $container->set(LinkCheckoutHandler::class, static fn(Container $container): LinkCheckoutHandler =>
        new LinkCheckoutHandler(
            $container->get(InspectCheckoutLink::class),
            $container->get(CheckoutLinkJournal::class),
            $container->get(CheckoutLinkIntentAudit::class),
            $container->get(TransactionalUnitOfWork::class),
            $container->get(Clock::class)
        ));
    $container->get('messaging.command.router')->registerHandlers([
        PrepareCheckoutLink::class => PrepareCheckoutLinkHandler::class,
        LinkCheckout::class        => LinkCheckoutHandler::class
    ]);
    $container->set(PreviewCheckoutLinkHandler::class, static fn(Container $container): PreviewCheckoutLinkHandler =>
        new PreviewCheckoutLinkHandler($container->get(InspectCheckoutLink::class)));
    $container->get('messaging.query.router')->registerHandlers([
        PreviewCheckoutLink::class => PreviewCheckoutLinkHandler::class
    ]);
    $container->set(PreviewCheckoutLinkResponder::class, static fn(Container $c): PreviewCheckoutLinkResponder =>
        new PreviewCheckoutLinkResponder($c->get(JSendResponseFactory::class)));
    $container->set(PreviewCheckoutLinkAction::class, static fn(Container $container): PreviewCheckoutLinkAction =>
        new PreviewCheckoutLinkAction(
            $container->get(QueryBus::class),
            $container->get(ProjectWorkspaceAdmission::class),
            $container->get(PreviewCheckoutLinkResponder::class)
        ));
};
