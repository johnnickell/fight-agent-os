<?php

declare(strict_types=1);

use App\Adapter\Console\CheckoutExecutorAdmission;
use App\Adapter\Console\CheckoutLinkPhaseCommand;
use App\Adapter\Console\CheckoutLinkPhaseExchange;
use App\Adapter\Http\Action\Api\V1\Projects\ConfirmCheckoutLinkAction;
use App\Adapter\Http\Action\Api\V1\Projects\GetCheckoutLinkConfirmationAction;
use App\Adapter\Http\Action\Api\V1\Projects\PreviewCheckoutLinkAction;
use App\Adapter\Http\Api\V1\Projects\ProjectWorkspaceAdmission;
use App\Adapter\Http\Responder\Api\V1\Projects\CheckoutLinkConfirmationResponder;
use App\Adapter\Http\Responder\Api\V1\Projects\PreviewCheckoutLinkResponder;
use App\Adapter\Installation\ApprovedRootAccess;
use App\Adapter\Installation\ApprovedRootCheckoutObserver;
use App\Adapter\Installation\ReadOnlyGitConfig;
use App\Adapter\Installation\UnavailableCheckoutLinkWriter;
use App\Adapter\Persistence\Workspace\Checkout\PostgresCheckoutLinkJournal;
use App\Adapter\Persistence\Workspace\Checkout\PostgresCheckoutLinks;
use App\Adapter\Security\AccessToken\AuthenticateAccessToken;
use App\Application\Authorization\PermissionGuard;
use App\Application\Workspace\Checkout\CheckoutLinkCompletionAudit;
use App\Application\Workspace\Checkout\CheckoutLinkIntentAudit;
use App\Application\Workspace\Checkout\CheckoutLinkWriterBoundary;
use App\Application\Workspace\Checkout\CheckoutObserver;
use App\Application\Workspace\Checkout\CommandHandler\ConfirmCheckoutLinkHandler;
use App\Application\Workspace\Checkout\CommandHandler\FinalizeCheckoutLinkHandler;
use App\Application\Workspace\Checkout\CommandHandler\LinkCheckoutHandler;
use App\Application\Workspace\Checkout\CommandHandler\PrepareCheckoutLinkHandler;
use App\Application\Workspace\Checkout\InspectCheckoutLink;
use App\Application\Workspace\Checkout\QueryHandler\GetCheckoutLinkConfirmationHandler;
use App\Application\Workspace\Checkout\QueryHandler\GetCheckoutLinkResultHandler;
use App\Application\Workspace\Checkout\QueryHandler\PreviewCheckoutLinkHandler;
use App\Application\Workspace\Checkout\ReadCheckoutLinkConfirmation;
use App\Domain\Workspace\Checkout\CheckoutLinkJournal;
use App\Domain\Workspace\Checkout\CheckoutRepository;
use App\Domain\Workspace\Checkout\Command\ConfirmCheckoutLink;
use App\Domain\Workspace\Checkout\Command\FinalizeCheckoutLink;
use App\Domain\Workspace\Checkout\Command\LinkCheckout;
use App\Domain\Workspace\Checkout\Command\PrepareCheckoutLink;
use App\Domain\Workspace\Checkout\Query\GetCheckoutLinkConfirmation;
use App\Domain\Workspace\Checkout\Query\GetCheckoutLinkResult;
use App\Domain\Workspace\Checkout\Query\PreviewCheckoutLink;
use App\Domain\Workspace\Host\HostRepository;
use App\Domain\Workspace\Project\ProjectRepository;
use App\Domain\Workspace\Worktree\WorktreeRepository;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Application\AccessControl\Authorization\Service\AuthoritativePrincipalResolver;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Application\Repository\TransactionalUnitOfWork;
use Fight\Common\Application\Service\Container;
use Psr\Http\Message\ResponseFactoryInterface;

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
    // Today's read-only observer cannot admit physical intent or finalization.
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
    $container->set(PostgresCheckoutLinks::class, static fn(Container $c): PostgresCheckoutLinks =>
        new PostgresCheckoutLinks($c->get(Connection::class)));
    $container->set(CheckoutRepository::class, static fn(Container $c): CheckoutRepository =>
        $c->get(PostgresCheckoutLinks::class));
    $container->set(WorktreeRepository::class, static fn(Container $c): WorktreeRepository =>
        $c->get(PostgresCheckoutLinks::class));
    $container->set(CheckoutLinkCompletionAudit::class, static fn(Container $c): CheckoutLinkCompletionAudit =>
        $c->get(PostgresCheckoutLinks::class));
    $container->set(CheckoutLinkWriterBoundary::class, static fn(): CheckoutLinkWriterBoundary =>
        new UnavailableCheckoutLinkWriter());
    $container->set(FinalizeCheckoutLinkHandler::class, static fn(Container $c): FinalizeCheckoutLinkHandler =>
        new FinalizeCheckoutLinkHandler(
            $c->get(CheckoutLinkJournal::class),
            $c->get(CheckoutLinkWriterBoundary::class),
            $c->get(InspectCheckoutLink::class),
            $c->get(CheckoutRepository::class),
            $c->get(WorktreeRepository::class),
            $c->get(CheckoutLinkCompletionAudit::class),
            $c->get(TransactionalUnitOfWork::class),
            $c->get(EventDispatcher::class),
            $c->get(Clock::class)
        ));
    $container->set(ReadCheckoutLinkConfirmation::class, static fn(Container $c): ReadCheckoutLinkConfirmation =>
        new ReadCheckoutLinkConfirmation($c->get(InspectCheckoutLink::class)));
    $container->set(ConfirmCheckoutLinkHandler::class, static fn(Container $c): ConfirmCheckoutLinkHandler =>
        new ConfirmCheckoutLinkHandler(
            $c->get(CheckoutLinkJournal::class),
            $c->get(ReadCheckoutLinkConfirmation::class),
            $c->get(TransactionalUnitOfWork::class),
            $c->get(Clock::class)
        ));
    $container->get('messaging.command.router')->registerHandlers([
        ConfirmCheckoutLink::class  => ConfirmCheckoutLinkHandler::class,
        PrepareCheckoutLink::class  => PrepareCheckoutLinkHandler::class,
        LinkCheckout::class         => LinkCheckoutHandler::class,
        FinalizeCheckoutLink::class => FinalizeCheckoutLinkHandler::class
    ]);
    $container->set(GetCheckoutLinkResultHandler::class, static fn(Container $c): GetCheckoutLinkResultHandler =>
        new GetCheckoutLinkResultHandler($c->get(CheckoutLinkJournal::class)));
    $container->set(PreviewCheckoutLinkHandler::class, static fn(Container $container): PreviewCheckoutLinkHandler =>
        new PreviewCheckoutLinkHandler($container->get(InspectCheckoutLink::class)));
    $container->set(
        GetCheckoutLinkConfirmationHandler::class,
        static fn(Container $c): GetCheckoutLinkConfirmationHandler => new GetCheckoutLinkConfirmationHandler(
            $c->get(CheckoutLinkJournal::class),
            $c->get(ReadCheckoutLinkConfirmation::class),
            $c->get(Clock::class)
        )
    );
    $container->get('messaging.query.router')->registerHandlers([
        GetCheckoutLinkConfirmation::class => GetCheckoutLinkConfirmationHandler::class,
        PreviewCheckoutLink::class         => PreviewCheckoutLinkHandler::class,
        GetCheckoutLinkResult::class       => GetCheckoutLinkResultHandler::class
    ]);
    $container->set(CheckoutExecutorAdmission::class, static fn(): CheckoutExecutorAdmission =>
        new CheckoutExecutorAdmission());
    $container->set(CheckoutLinkPhaseExchange::class, static fn(Container $c): CheckoutLinkPhaseExchange =>
        new CheckoutLinkPhaseExchange(
            $c->get(CheckoutExecutorAdmission::class),
            $c->get(AuthenticateAccessToken::class),
            $c->get(AuthoritativePrincipalResolver::class),
            $c->get(PermissionGuard::class),
            $c->get(ProjectWorkspaceAdmission::class),
            $c->get(CheckoutLinkJournal::class),
            $c->get(QueryBus::class),
            $c->get(CommandBus::class),
            $c->get(Clock::class)
        ));
    $container->set(CheckoutLinkPhaseCommand::class, static fn(Container $c): CheckoutLinkPhaseCommand =>
        new CheckoutLinkPhaseCommand($c->get(CheckoutLinkPhaseExchange::class)));
    $container->set(
        CheckoutLinkConfirmationResponder::class,
        static fn(Container $c): CheckoutLinkConfirmationResponder => new CheckoutLinkConfirmationResponder(
            $c->get(JSendResponseFactory::class),
            $c->get(ResponseFactoryInterface::class)
        )
    );
    $container->set(
        GetCheckoutLinkConfirmationAction::class,
        static fn(Container $c): GetCheckoutLinkConfirmationAction => new GetCheckoutLinkConfirmationAction(
            $c->get(QueryBus::class),
            $c->get(ProjectWorkspaceAdmission::class),
            $c->get(CheckoutLinkConfirmationResponder::class)
        )
    );
    $container->set(ConfirmCheckoutLinkAction::class, static fn(Container $c): ConfirmCheckoutLinkAction =>
        new ConfirmCheckoutLinkAction(
            $c->get(CommandBus::class),
            $c->get(ProjectWorkspaceAdmission::class),
            $c->get(CheckoutLinkConfirmationResponder::class)
        ));
    $container->set(PreviewCheckoutLinkResponder::class, static fn(Container $c): PreviewCheckoutLinkResponder =>
        new PreviewCheckoutLinkResponder($c->get(JSendResponseFactory::class)));
    $container->set(PreviewCheckoutLinkAction::class, static fn(Container $container): PreviewCheckoutLinkAction =>
        new PreviewCheckoutLinkAction(
            $container->get(QueryBus::class),
            $container->get(ProjectWorkspaceAdmission::class),
            $container->get(PreviewCheckoutLinkResponder::class)
        ));
};
