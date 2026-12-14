<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Adapter\Persistence\Guard\DatabaseTargetGuard;
use App\Adapter\Security\HmacCsrfProofs;
use App\Application\Security\Password\PasswordSetting;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Application\AccessControl\User\Authentication\UserAuthentication;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrantRepository;
use Fight\AccessControl\Domain\AccessControl\Audit\AnonymousId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Fight\Common\Application\Error\Exception\StateConflict;
use RuntimeException;
use Slim\App;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Throwable;

/**
 * Class ActivationRaceWorker
 *
 * Coordinates independent activation transactions without exporting secrets or diagnostics
 */
final class ActivationRaceWorker
{
    /**
     * Executes the production use case behind a bounded snapshot barrier
     */
    public static function run(): void
    {
        try {
            $input = json_decode((string) fgets(STDIN), true, flags: JSON_THROW_ON_ERROR);
            $url = (string) getenv('TEST_DATABASE_URL');
            $guard = new DatabaseTargetGuard(explode(',', (string) getenv('TEST_DATABASE_ALLOWED_HOST')));
            $expected = $guard->assertConfigured((string) getenv('APP_ENV'), $url);
            $connection = DriverManager::getConnection(new DsnParser([
                'postgres' => 'pdo_pgsql', 'postgresql' => 'pdo_pgsql'
            ])->parse($url));
            $guard->assertConnected($connection, $expected);
            $connection->executeStatement("SET statement_timeout = '10s'");
            $connection->executeStatement("SET lock_timeout = '5s'");
            putenv('DATABASE_URL='.$url);
            if (($input['mode'] ?? '') === 'admission') {
                $container = require dirname(__DIR__, 2).'/config/services.php';
                $container->set(
                    Clock::class,
                    static fn() => new AccessClock(new DateTimeImmutable($input['now']))
                );
                AppFactory::setContainer($container);
                $app = AppFactory::create();
                $container->set(App::class, static fn() => $app);
                require dirname(__DIR__, 2).'/config/routes.php';
                require dirname(__DIR__, 2).'/config/middleware.php';
                $nonce = bin2hex(random_bytes(32));
                $proof = $container->get(HmacCsrfProofs::class)->sign($nonce, time() + 900);
                $request = new ServerRequestFactory()->createServerRequest(
                    'POST',
                    'https://agent-os.test/api/v1/auth/activate',
                    ['REMOTE_ADDR' => '127.0.0.1']
                )->withHeader('Content-Type', 'application/json')
                    ->withHeader('Origin', 'https://agent-os.test')
                    ->withHeader('X-CSRF-Proof', $proof)
                    ->withHeader('Cookie', '__Secure-agent_os_csrf='.$nonce);
                $request->getBody()->write(json_encode([
                    'user_id'               => $input['user'],
                    'credential'            => 'invalid',
                    'password'              => $input['password'],
                    'password_confirmation' => $input['password']
                ], JSON_THROW_ON_ERROR));
                echo "ready\n";
                flush();
                if (trim((string) fgets(STDIN)) !== 'go') {
                    throw new RuntimeException('The barrier was not released.');
                }
                echo $app->handle($request)->getStatusCode()."\n";

                return;
            }
            $container = require dirname(__DIR__, 2).'/config/services.php';
            $container->set(Connection::class, static fn(): Connection => $connection);
            $activationGrantRepository = $container->get(ActivationGrantRepository::class);
            $waited = false;
            $barrier = new RecoveryGrantBarrier($activationGrantRepository, static function () use (&$waited): void {
                if ($waited) {
                    return;
                }
                $waited = true;
                echo "ready\n";
                flush();
                if (trim((string) fgets(STDIN)) !== 'go') {
                    throw new RuntimeException('The barrier was not released.');
                }
            });
            $container->set(ActivationGrantRepository::class, static fn(): ActivationGrantRepository => $barrier);
            try {
                $container->get(PasswordSetting::class)->requireAccepted($input['password']);
                $container->get(UserAuthentication::class)->activate(
                    UserId::fromString($input['user']),
                    $input['credential'],
                    $input['password'],
                    false,
                    AnonymousId::generate()
                );
                echo "committed\n";
            } catch (AuthenticationRequired | StateConflict) {
                echo "conflict\n";
            }
        } catch (Throwable) {
            echo "unexpected\n";
            exit(1);
        }
    }
}
