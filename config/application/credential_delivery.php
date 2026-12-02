<?php

declare(strict_types=1);

use App\Adapter\Console\CredentialDeliveryCommand;
use App\Adapter\CredentialDelivery\CanonicalCredentialLink;
use App\Adapter\CredentialDelivery\CredentialExpiryRunner;
use App\Adapter\CredentialDelivery\CredentialMailProvider;
use App\Adapter\CredentialDelivery\CredentialRecoveryRunner;
use App\Adapter\CredentialDelivery\InMemoryCredentialDeliveryProvider;
use App\Adapter\CredentialDelivery\InvitationMailProvider;
use App\Adapter\CredentialDelivery\NullCredentialDeliveryProvider;
use App\Adapter\CredentialDelivery\PasswordResetMailProvider;
use App\Adapter\CredentialDelivery\SodiumCredentialDeliveryCipher;
use App\Adapter\CredentialDelivery\SystemDeliveryClock;
use App\Adapter\Mail\CatcherMailDelivery;
use App\Adapter\Mail\MailDelivery;
use Fight\AccessControl\Application\AccessControl\ActivationGrant\Service\InvitationDeliveryCipher;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryProvider;
use Fight\AccessControl\Application\AccessControl\PasswordResetGrant\Service\PasswordResetDeliveryCipher;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrantRepository;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Command\SynchronousCommandBus;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Application\Service\Container;
use Fight\Common\Application\Templating\TemplateEngine;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;

return static function (Container $container): void {
    $environment = getenv('APP_ENV');
    $selection = getenv('APP_CREDENTIAL_DELIVERY_ADAPTER') ?: 'null';

    $cipher = static function (string $purpose): SodiumCredentialDeliveryCipher {
        $key = getenv('APP_CREDENTIAL_DELIVERY_KEY');

        return new SodiumCredentialDeliveryCipher($key === false ? '' : $key, $purpose);
    };
    $container->set(InvitationDeliveryCipher::class, static function () use ($cipher): InvitationDeliveryCipher {
        return $cipher('activation');
    });
    $container->set(PasswordResetDeliveryCipher::class, static function () use ($cipher): PasswordResetDeliveryCipher {
        return $cipher('password_reset');
    });
    $container->set(Clock::class, static fn(): Clock => new SystemDeliveryClock());
    $container->set(CredentialExpiryRunner::class, static fn(Container $container): CredentialExpiryRunner =>
        new CredentialExpiryRunner(
            $container->get(QueryBus::class),
            $container->get(SynchronousCommandBus::class),
            $container->get(Clock::class)
        ));
    $container->set(CredentialRecoveryRunner::class, static fn(Container $container): CredentialRecoveryRunner =>
        new CredentialRecoveryRunner(
            $container->get(QueryBus::class),
            $container->get(CommandBus::class),
            $container->get(Clock::class)
        ));
    $container->set(CredentialDeliveryCommand::class, static fn(Container $container): CredentialDeliveryCommand =>
        new CredentialDeliveryCommand(
            $container->get(QueryBus::class),
            $container->get(CredentialExpiryRunner::class),
            $container->get(CredentialRecoveryRunner::class),
            static function () use ($container): void {
                $container->get(CredentialDeliveryProvider::class);
                $container->get(InvitationDeliveryCipher::class);
                $container->get(PasswordResetDeliveryCipher::class);
            }
        ));
    $container->set('credential-delivery.activation-link', static function (): CanonicalCredentialLink {
        $origin = getenv('APP_ACTIVATION_ORIGIN') ?: '';
        if (getenv('APP_ACTIVATION_PATH') !== '/activate' || $origin !== getenv('APP_BROWSER_ORIGIN')) {
            throw new InvalidArgumentException('Configure activation for the trusted browser origin and public path.');
        }

        return new CanonicalCredentialLink($origin, '/activate');
    });
    $container->set('credential-delivery.password-reset-link', static fn(): CanonicalCredentialLink =>
        CanonicalCredentialLink::fromPasswordResetConfiguration(
            getenv('APP_BROWSER_ORIGIN'),
            getenv('APP_PASSWORD_RESET_ORIGIN'),
            getenv('APP_PASSWORD_RESET_PATH')
        ));
    $container->set(SmtpTransport::class, static function () use ($environment): SmtpTransport {
        // Only the explicit test fixture can choose the fixed runner-local endpoint.
        $nativeSmoke = $environment === 'test' && getenv('FIGHT_BROWSER_SMOKE_ASSETS') === '1'
            && getenv('BROWSER_SMOKE_NATIVE') === '1';
        $transport = new EsmtpTransport($nativeSmoke ? '127.0.0.1' : 'mailcatcher', 1025, false);
        $transport->setAutoTls(false);
        $stream = $transport->getStream();
        assert($stream instanceof SocketStream);
        $stream->setTimeout(5);

        return $transport;
    });
    $container->set(MailDelivery::class, static fn(Container $container): MailDelivery => new CatcherMailDelivery(
        $container->get(SmtpTransport::class),
        $environment === false ? '' : $environment
    ));
    $container->set(InvitationMailProvider::class, static fn(Container $container): InvitationMailProvider =>
        new InvitationMailProvider(
            $container->get('credential-delivery.activation-link'),
            $container->get(TemplateEngine::class),
            $container->get(MailDelivery::class),
            $container->get(ActivationGrantRepository::class)
        ));
    $container->set(PasswordResetMailProvider::class, static fn(Container $container): PasswordResetMailProvider =>
        new PasswordResetMailProvider(
            $container->get(QueryBus::class),
            $container->get('credential-delivery.password-reset-link'),
            $container->get(TemplateEngine::class),
            $container->get(MailDelivery::class)
        ));
    $container->set(CredentialMailProvider::class, static fn(Container $container): CredentialMailProvider =>
        new CredentialMailProvider(
            $container->get(InvitationMailProvider::class),
            $container->get(PasswordResetMailProvider::class)
        ));
    $container->set(CredentialDeliveryProvider::class, static function (Container $container) use (
        $environment,
        $selection
    ): CredentialDeliveryProvider {
        if (!in_array($environment, ['test', 'development', 'local'], true) || $selection === 'catcher') {
            // Validate required secure inputs before a delivery-enabled runtime can mutate work.
            $container->get(InvitationDeliveryCipher::class);
            $container->get('credential-delivery.activation-link');
            $container->get('credential-delivery.password-reset-link');
        }
        if (!in_array($environment, ['test', 'development', 'local'], true)) {
            throw new RuntimeException('A real credential delivery provider is required in this environment.');
        }

        return match ($selection) {
            'catcher' => $container->get(CredentialMailProvider::class),
            'null' => new NullCredentialDeliveryProvider(),
            'memory' => new InMemoryCredentialDeliveryProvider(),
            default => throw new RuntimeException('Unsupported local credential delivery adapter.')
        };
    });
};
