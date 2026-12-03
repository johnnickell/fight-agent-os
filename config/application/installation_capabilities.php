<?php

declare(strict_types=1);

use App\Adapter\Http\Action\Api\V1\Installation\GetInstallationCapabilitiesAction;
use App\Adapter\Http\Responder\Api\V1\Installation\InstallationCapabilitiesResponder;
use App\Adapter\Installation\PlanningInstallationProbe;
use App\Application\Installation\InstallationProbe;
use App\Application\Installation\QueryHandler\GetInstallationCapabilitiesHandler;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Application\Service\Container;
use Psr\Http\Message\ResponseFactoryInterface;
use Symfony\Component\Process\Process;

return static function (Container $container): void {
    $container->set(InstallationProbe::class, static fn(Container $container): InstallationProbe =>
        new PlanningInstallationProbe(
            dirname(__DIR__, 2).'/scripts/installation_capability_probe.php',
            (string) getenv('APP_BROWSER_ORIGIN'),
            static fn(array $command, float $timeout): Process => new Process($command, timeout: $timeout)
        ));
    $container->set(GetInstallationCapabilitiesHandler::class, static fn(Container $container) =>
        new GetInstallationCapabilitiesHandler(
            $container->get(InstallationProbe::class),
            static fn(): DateTimeImmutable => new DateTimeImmutable('now', new DateTimeZone('UTC'))
        ));
    $container->get('messaging.query.router')->registerHandlers([
        GetInstallationCapabilitiesHandler::queryRegistration() => GetInstallationCapabilitiesHandler::class
    ]);
    $container->set(InstallationCapabilitiesResponder::class, static fn(Container $container) =>
        new InstallationCapabilitiesResponder(
            $container->get(JSendResponseFactory::class),
            $container->get(ResponseFactoryInterface::class)
        ));
    $container->set(GetInstallationCapabilitiesAction::class, static fn(Container $container) =>
        new GetInstallationCapabilitiesAction(
            $container->get(QueryBus::class),
            $container->get(InstallationCapabilitiesResponder::class)
        ));
};
