<?php

declare(strict_types=1);

use App\Adapter\Http\Action\Api\V1\Projects\PreviewCheckoutLinkAction;
use App\Adapter\Http\Api\V1\Projects\ProjectWorkspaceAdmission;
use App\Adapter\Http\Responder\Api\V1\Projects\PreviewCheckoutLinkResponder;
use App\Adapter\Installation\ApprovedRootAccess;
use App\Adapter\Installation\ApprovedRootCheckoutObserver;
use App\Adapter\Installation\ReadOnlyGitConfig;
use App\Application\Workspace\Checkout\CheckoutObserver;
use App\Application\Workspace\Checkout\InspectCheckoutLink;
use App\Application\Workspace\Checkout\QueryHandler\PreviewCheckoutLinkHandler;
use App\Domain\Workspace\Checkout\Query\PreviewCheckoutLink;
use App\Domain\Workspace\Host\HostRepository;
use App\Domain\Workspace\Project\ProjectRepository;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Messaging\Query\QueryBus;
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
