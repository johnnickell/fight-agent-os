<?php

declare(strict_types=1);

use App\Adapter\Console\CredentialDeliveryCommand;
use App\Adapter\CredentialDelivery\CanonicalCredentialLink;
use App\Adapter\CredentialDelivery\CredentialMailProvider;
use App\Adapter\CredentialDelivery\InMemoryCredentialDeliveryProvider;
use App\Adapter\CredentialDelivery\InvitationMailProvider;
use App\Adapter\CredentialDelivery\NullCredentialDeliveryProvider;
use App\Adapter\CredentialDelivery\PasswordResetMailProvider;
use App\Adapter\CredentialDelivery\SodiumCredentialDeliveryCipher;
use App\Adapter\CredentialDelivery\SystemDeliveryClock;
use App\Adapter\Mail\CatcherMailDelivery;
use App\Adapter\Mail\MailDelivery;
use App\Adapter\Mail\ResendMailDelivery;
use App\Application\CredentialDelivery\CredentialExpiryRunner;
use App\Application\CredentialDelivery\CredentialRecoveryRunner;
use Fight\AccessControl\Application\AccessControl\ActivationGrant\Service\InvitationDeliveryCipher;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryProvider;
use Fight\AccessControl\Application\AccessControl\PasswordResetGrant\Service\PasswordResetDeliveryCipher;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Command\SynchronousCommandBus;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Application\Service\Container;
use Fight\Common\Application\Templating\TemplateEngine;
use Symfony\Component\HttpClient\CurlHttpClient;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;

return static function (Container $container): void {
    $environment = getenv('APP_ENV');
    $selection = static function () use ($environment): string {
        $adapter = getenv('APP_CREDENTIAL_DELIVERY_ADAPTER');
        $adapter = $adapter === false ? 'null' : $adapter;
        $local = in_array($environment, ['test', 'development', 'local'], true);
        if (!in_array($adapter, $local ? ['catcher', 'null', 'memory'] : ['resend'], true)) {
            throw new RuntimeException('Configure a supported credential delivery adapter for this environment.');
        }

        return $adapter;
    };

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
    $container->set(SmtpTransport::class, static function (): SmtpTransport {
        $host = getenv('APP_MAILPIT_SMTP_HOST') ?: '';
        $port = filter_var(getenv('APP_MAILPIT_SMTP_PORT'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 65535]
        ]);
        if (
            ($host !== '127.0.0.1' && preg_match('/\A[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?\z/iD', $host) !== 1)
            || $port === false
        ) {
            throw new InvalidArgumentException('Configure a private Mailpit hostname and SMTP port.');
        }
        $transport = new EsmtpTransport($host, $port, false);
        $transport->setAutoTls(false);
        $stream = $transport->getStream();
        assert($stream instanceof SocketStream);
        $stream->setTimeout(5);

        return $transport;
    });
    $container->set(CurlHttpClient::class, static fn(): CurlHttpClient => new CurlHttpClient());
    $container->set(MailDelivery::class, static function (Container $container) use (
        $environment,
        $selection
    ): MailDelivery {
        return match ($selection()) {
            'catcher' => new CatcherMailDelivery($container->get(SmtpTransport::class), (string) $environment),
            'resend'  => new ResendMailDelivery(
                $container->get(CurlHttpClient::class),
                getenv('APP_RESEND_FROM') ?: '',
                getenv('APP_RESEND_API_KEY') ?: ''
            ),
            default => throw new RuntimeException('The selected credential adapter does not send mail.')
        };
    });
    $container->set(InvitationMailProvider::class, static fn(Container $container): InvitationMailProvider =>
        new InvitationMailProvider(
            $container->get('credential-delivery.activation-link'),
            $container->get(TemplateEngine::class),
            $container->get(MailDelivery::class),
            $container->get(QueryBus::class)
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
        $selection
    ): CredentialDeliveryProvider {
        $adapter = $selection();
        if (in_array($adapter, ['catcher', 'resend'], true)) {
            // Validate required secure inputs before a delivery-enabled runtime can mutate work.
            $container->get(InvitationDeliveryCipher::class);

            return $container->get(CredentialMailProvider::class);
        }

        return $adapter === 'null' ? new NullCredentialDeliveryProvider() : new InMemoryCredentialDeliveryProvider();
    });
};
