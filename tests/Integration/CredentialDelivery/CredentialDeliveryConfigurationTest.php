<?php

declare(strict_types=1);

namespace Tests\Integration\CredentialDelivery;

use App\Adapter\Console\CredentialDeliveryCommand;
use App\Adapter\Mail\MailDelivery;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrantRepository;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\Query\CredentialDeliveryAbsent;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\Query\FindCredentialDeliveryStatus;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\Query\FindDueCredentialDeliveries;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\Query\FindExpiredCredentialDeliveries;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetDeliveryId;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Command\SynchronousCommandBus;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Application\Service\Container;
use Fight\Common\Application\Templating\TemplateEngine;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Verifies delivery preflight and maintenance through the worker's real configuration
 */
final class CredentialDeliveryConfigurationTest extends TestCase
{
    /**
     * Rejects the configured link before even looking for work
     *
     * @param array<string, string> $overrides
     */
    #[DataProvider('invalidResetLinks')]
    public function testRunRejectsAnInvalidResetLink(array $overrides): void
    {
        $queryCount = 0;
        $queryBus = $this->createStub(QueryBus::class);
        $queryBus->method('fetch')->willReturnCallback(static function () use (&$queryCount): array {
            ++$queryCount;

            return [];
        });
        [$exit, $output] = $this->execute(['operation' => 'run'], $queryBus, $overrides);

        self::assertSame(1, $exit);
        self::assertSame(0, $queryCount);
        self::assertSame(
            'Credential delivery failed or its outcome is uncertain; inspect trusted persisted state.',
            trim($output)
        );
    }

    /**
     * Supplies well-formed but inadmissible configuration values, never a credential-bearing URL
     *
     * @return iterable<string, array{array<string, string>}>
     */
    public static function invalidResetLinks(): iterable
    {
        yield 'wrong origin' => [['APP_PASSWORD_RESET_ORIGIN' => 'https://other.example.test']];
        yield 'wrong path' => [['APP_PASSWORD_RESET_PATH' => '/another-page']];
    }

    /**
     * Admits valid configuration and reaches both phases of the delivery worker
     */
    public function testRunAdmitsTheCanonicalResetLink(): void
    {
        $queryBus = $this->createMock(QueryBus::class);
        $queryBus->expects(self::exactly(2))->method('fetch')->willReturnCallback(
            static fn(FindExpiredCredentialDeliveries|FindDueCredentialDeliveries $query): array => []
        );
        [$exit, $output] = $this->execute(['operation' => 'run'], $queryBus);

        self::assertSame(0, $exit);
        self::assertStringContainsString('"delivery":', $output);
    }

    /**
     * Runs both maintenance operations without a delivery key or link settings
     */
    public function testStatusAndExpiryDoNotRequireMailSettings(): void
    {
        $overrides = [
            'APP_CREDENTIAL_DELIVERY_KEY' => false,
            'APP_ACTIVATION_ORIGIN'       => false,
            'APP_ACTIVATION_PATH'         => false,
            'APP_PASSWORD_RESET_ORIGIN'   => false,
            'APP_PASSWORD_RESET_PATH'     => false
        ];
        $queryBus = $this->createMock(QueryBus::class);
        $queryBus->expects(self::exactly(2))->method('fetch')->willReturnCallback(
            static function (
                FindCredentialDeliveryStatus|FindExpiredCredentialDeliveries $query
            ): array|CredentialDeliveryAbsent {
                return $query instanceof FindCredentialDeliveryStatus ? new CredentialDeliveryAbsent() : [];
            }
        );
        [$status, $statusOutput] = $this->execute([
            'operation'   => 'status',
            'purpose'     => 'password_reset',
            'delivery-id' => PasswordResetDeliveryId::generate()->toString()
        ], $queryBus, $overrides);
        [$expiry, $expiryOutput] = $this->execute(['operation' => 'expire'], $queryBus, $overrides);

        self::assertSame(3, $status);
        self::assertSame('{"found":false,"delivery":null}', trim($statusOutput));
        self::assertSame(0, $expiry);
        self::assertStringContainsString('"expiry":', $expiryOutput);
        self::assertStringNotContainsString('"delivery":', $expiryOutput);
    }

    /**
     * Runs the registered command with synthetic configuration and no real transport or persistence
     *
     * @param array<string, string>       $arguments
     * @param QueryBus                   $queryBus
     * @param array<string, string|false> $overrides
     *
     * @return array{int, string}
     */
    private function execute(array $arguments, QueryBus $queryBus, array $overrides = []): array
    {
        $environment = $overrides + [
            'APP_ENV'                         => 'test',
            'APP_CREDENTIAL_DELIVERY_ADAPTER' => 'catcher',
            'APP_MAILPIT_SMTP_HOST'           => 'mailcatcher',
            'APP_MAILPIT_SMTP_PORT'           => '1025',
            'APP_CREDENTIAL_DELIVERY_KEY'     => hash('sha256', 'public worker test fixture'),
            'APP_BROWSER_ORIGIN'              => 'https://app.example.test',
            'APP_ACTIVATION_ORIGIN'           => 'https://app.example.test',
            'APP_ACTIVATION_PATH'             => '/activate',
            'APP_PASSWORD_RESET_ORIGIN'       => 'https://app.example.test',
            'APP_PASSWORD_RESET_PATH'         => '/reset-password/complete'
        ];
        $previous = [];
        try {
            foreach ($environment as $name => $value) {
                $previous[$name] = getenv($name);
                putenv($value === false ? $name : $name.'='.$value);
            }
            $container = new Container();
            $configure = require dirname(__DIR__, 3).'/config/application/credential_delivery.php';
            $configure($container);
            $container->set(QueryBus::class, static fn(): QueryBus => $queryBus);
            $commandBus = $this->createMock(SynchronousCommandBus::class);
            $commandBus->expects(self::never())->method('execute');
            $container->set(CommandBus::class, static fn(): CommandBus => $commandBus);
            $container->set(SynchronousCommandBus::class, static fn(): SynchronousCommandBus => $commandBus);
            $mail = $this->createMock(MailDelivery::class);
            $mail->expects(self::never())->method('deliver');
            $container->set(MailDelivery::class, static fn(): MailDelivery => $mail);
            $container->set(TemplateEngine::class, fn(): TemplateEngine => $this->createStub(TemplateEngine::class));
            $container->set(ActivationGrantRepository::class, fn(): ActivationGrantRepository =>
                $this->createStub(ActivationGrantRepository::class));

            $output = new BufferedOutput();
            $exit = $container->get(CredentialDeliveryCommand::class)->run(
                new ArrayInput($arguments + ['--internal' => true]),
                $output
            );

            return [$exit, $output->fetch()];
        } finally {
            foreach ($previous as $name => $value) {
                putenv($value === false ? $name : $name.'='.$value);
            }
        }
    }
}
