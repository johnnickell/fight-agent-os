<?php

declare(strict_types=1);

namespace Fight\Runtime;

use Fight\Tooling\Provider;
use Fight\Tooling\RuntimeWorkflow;
use JsonException;
use RuntimeException;
use TypeError;
use ValueError;

/**
 * Class Startup
 */
final class Startup
{
    /**
     * Starts the selected application after configuration and schema checks
     *
     * @param Installation $installation Selected runtime
     * @param array $options Startup options
     * @param callable|null $prepareOutputs Explicit dependency and asset maintenance
     * @param callable|null $maintainApi Explicit API-container maintenance before gateway startup
     * @param array         $verifiedUrls URLs confirmed by the readiness checks
     *
     * @phpstan-param array<string,string|true> $options
     * @phpstan-param list<string> $verifiedUrls
     * @phpstan-param (callable():void)|null $prepareOutputs
     * @phpstan-param (callable(list<string>, callable():void):void)|null $maintainApi
     */
    public static function up(
        Installation $installation,
        array $options,
        ?callable $prepareOutputs = null,
        ?callable $maintainApi = null,
        array &$verifiedUrls = []
    ): int {
        Provider::require(1, ['runtime-workflow']);
        $checkout = $installation->checkout;
        $build = isset($options['--build-only']);
        $isolated = $installation->isolated;
        $mailpit = isset($options['--mailpit-inbox']);
        $private = isset($options['--private-verification']);
        Native::require(!$mailpit || !$build, 'Mailpit HTTPS requires full runtime startup');
        if ($private) {
            Native::require(
                $build && $prepareOutputs === null && $maintainApi === null
                && !isset($options['--task']) && !isset($options['--shared-ingress'])
                && !isset($options['--unregistered-worktree']),
                'Private verification up requires --build-only and does not accept domain or preview options'
            );
            $installation->requirePrivateVerification();
        } else {
            $installation->requireOrdinaryPreparation();
        }
        // Validate the saved approval model before preparing or starting anything.
        $roots = $build ? null : new ApprovedRoots($installation);
        $task = isset($options['--task']) ? (string) $options['--task'] : null;
        if ($private) {
            $registration = null;
        } elseif ($maintainApi === null) {
            $registration = DomainBinding::ensure($installation, $task, isset($options['--unregistered-worktree']));
        } else {
            $registration = DomainBinding::current($installation);
            $enrolled = isset(DomainBinding::inventory($installation->main)['projects'][$installation->main]);
            Native::require(
                !$enrolled || $registration !== null,
                'Prepare the selected checkout’s local-domain binding explicitly before integration'
            );
            if ($isolated) {
                Native::require(
                    is_file($installation->state().'/task.env') && !is_link($installation->state().'/task.env'),
                    'Run bin/runtime setup explicitly for the selected checkout before integration'
                );
            }
            $mailpit = ($registration['mailpit'] ?? false) === $installation->project;
        }
        Native::require(
            !$mailpit || ($registration['mailpit'] ?? false) === $installation->project,
            'Authorize this inbox with local-domain plan --mailpit on and apply first'
        );
        $shared = isset($options['--shared-ingress']) || (!$isolated && $registration !== null);
        $fallback = ($isolated ? $installation->project : 'fight-agent-os').'.localhost';
        $host = $private ? Installation::VERIFICATION_HOST : ($registration['host'] ?? $fallback);
        RuntimeWorkflow::prepare($installation->admitStorage(...), static function () use (
            $isolated,
            $installation,
            $host
        ): void {
            if ($isolated) {
                $installation->prepare($host);
            }
        });
        $composeArguments = $installation->compose();
        $environment = Installation::environment($isolated);
        $buildProfile = ['--profile', 'https'];
        if ($build) {
            $services = $private ? ['web'] : [];
            $profile = $private ? [] : $buildProfile;

            return Recovery::change(
                $installation,
                'compose-build',
                static fn (?string $allocation, array $proof): int => Native::process(
                    [...$composeArguments, ...$proof, ...$profile, 'build', ...$services],
                    $checkout,
                    $environment
                )[0],
                composeOptions: $profile,
                composeBuild: ['services' => $services]
            );
        }
        if ($isolated || $shared) {
            Ingress::prepare($installation, $host, $registration['id'] ?? null, $mailpit);
            $composeArguments = $installation->compose($shared);
            $url = 'https://'.$host;
        } else {
            self::directTls($installation);
            $url = 'https://localhost:18443';
        }
        if ($prepareOutputs === null) {
            Native::require(
                is_file($checkout.'/vendor/autoload.php'),
                'Install locked dependencies explicitly before startup'
            );
        }
        foreach (
            [
            'var',
            'var/client/build',
            'var/client/shared-react',
            'packages/react/dist',
            'var/openapi',
            'var/validations',
            '.runs/cache/client'
            ] as $path
        ) {
            Native::mkdir($checkout.'/'.$path);
        }
        $apply = static fn (
            array $arguments,
            ?string $input = null,
            bool $buildOnly = false
        ): string => Recovery::change(
            $installation,
            $buildOnly ? 'compose-build' : 'compose-start',
            static fn (?string $allocation, array $proof): string => Native::run(
                [...$composeArguments, ...$proof, ...array_values($arguments)],
                $checkout,
                $environment,
                input: $input
            ),
            composeOptions: $buildOnly ? $buildProfile : [],
            composeBuild: $buildOnly ? ['services' => []] : null
        );
        $apply([...$buildProfile, 'build'], buildOnly: true);
        if ($prepareOutputs !== null) {
            $prepareOutputs();
        }
        $apply([
            'up',
            '--detach',
            '--no-build',
            '--wait',
            '--wait-timeout',
            '120',
            'web',
            'postgres',
            'postgres_test',
            'seaweedfs'
        ]);
        if ($maintainApi === null) {
            Native::run([
                ...$composeArguments,
                'exec',
                '-T',
                'web',
                'php',
                'vendor/bin/doctrine-migrations',
                'up-to-date',
                '--no-interaction'
            ], $checkout, $environment);
        }
        $roots->reconfigure(static function (
            ?string $model,
            callable $observe
        ) use (
            $apply,
            $composeArguments,
            $checkout,
            $environment,
            $maintainApi
        ): void {
            $started = false;
            try {
                $approved = $model === null ? [] : ['--file', '-'];
                if ($maintainApi !== null) {
                    $startApi = static function (bool $recreate = false) use (
                        $apply,
                        $approved,
                        $model,
                        $observe
                    ): void {
                        $apply([
                            ...$approved,
                            '--profile',
                            'https',
                            'up',
                            '--detach',
                            '--no-build',
                            ...($recreate ? ['--no-deps', '--force-recreate'] : []),
                            '--wait',
                            '--wait-timeout',
                            '120',
                            'https_php'
                        ], $model);
                        $observe();
                    };
                    $startApi();
                    $started = true;
                    $maintainApi($composeArguments, static function () use ($startApi): void {
                        $startApi(true);
                    });
                }
                $apply([
                    ...$approved,
                    '--profile',
                    'https',
                    '--profile',
                    'mail',
                    'up',
                    '--detach',
                    '--no-build',
                    '--wait',
                    '--wait-timeout',
                    '120'
                ], $model);
                $started = true;
                $observe();
            } catch (RuntimeException | JsonException | ValueError | TypeError $error) {
                if ($started || $model !== null || $maintainApi !== null) {
                    try {
                        Native::run([
                            ...$composeArguments,
                            '--profile',
                            'https',
                            'stop',
                            'https_php'
                        ], $checkout, $environment, capture: true, timeout: 30);
                    } catch (RuntimeException $stop) {
                        $reason = match (true) {
                            $error instanceof RuntimeException => $error->getMessage(),
                            default                            => 'Invalid startup observation'
                        };
                        throw new RuntimeException(
                            $reason.'; FPM stop failed ('.$stop->getMessage().'); exposure may remain',
                            previous: $error
                        );
                    }
                }
                throw $error;
            }
        });
        Native::run(
            [...$composeArguments, '--profile', 'https', 'exec', '-T', 'https', 'nginx', '-t'],
            $checkout,
            $environment
        );
        Native::run(
            [...$composeArguments, '--profile', 'https', 'exec', '-T', 'https', 'nginx', '-s', 'reload'],
            $checkout,
            $environment
        );
        if ($isolated || $shared) {
            Ingress::live($installation->main, $host);
        } else {
            $address = Native::run([
                ...$composeArguments,
                '--profile',
                'https',
                'port',
                'https',
                '8443'
            ], $checkout, $environment, capture: true);
            Native::require(preg_match(
                '/^127\.0\.0\.1:([0-9]+)$/D',
                $address,
                $portMatch
            ) === 1, 'HTTPS requires a loopback port mapping');
            Ingress::probe($checkout, $url, ['--connect-to', 'localhost:18443:127.0.0.1:'.$portMatch[1]], false);
        }
        $inbox = null;
        if ($mailpit) {
            $inbox = DomainBinding::mailHost($host);
            Native::require($inbox !== null, 'Invalid derived Mailpit inbox name');
            Ingress::live($installation->main, $inbox);
        }
        $verifiedUrls = [$url];
        echo ($maintainApi === null ? '' : 'Dashboard ready: ').$url."\n";
        if ($inbox !== null) {
            $verifiedUrls[] = 'https://'.$inbox;
            echo 'Mailpit inbox ready: https://'.$inbox."\n";
        } elseif ($maintainApi !== null) {
            echo "Mailpit inbox unavailable: HTTPS inbox is not configured for this checkout.\n";
        }
        if ($maintainApi !== null) {
            echo "Horizon unavailable: Agent OS declares no Horizon service or browser route.\n";
        }

        return 0;
    }

    /**
     * Checks regular local TLS configuration without enrolling trust
     */
    private static function directTls(Installation $installation): void
    {
        $root = $installation->checkout;
        Native::require(
            is_file($root.'/.env') && !is_link($root.'/.env'),
            'Create a regular .env file before HTTPS setup'
        );
        Native::run(['git', 'check-ignore', '--quiet', '.env'], $root);
        $settings = Native::query([
            ...$installation->compose(),
            '--profile',
            'https',
            'config',
            '--format',
            'json'
        ], $root, Installation::environment());
        $settings = $settings['services']['https_php']['environment'] ?? [];
        $secret = $installation->state().'/secrets/application.json';
        if (is_file($secret)) {
            $settings = json_decode(Native::read($secret), true, flags: JSON_THROW_ON_ERROR) + $settings;
        }
        Native::require(
            is_string($settings['APP_CSRF_MAC_KEY'] ?? null) && preg_match(
                '/^(?:[0-9a-f]{2}){32,}$/D',
                $settings['APP_CSRF_MAC_KEY']
            ) === 1,
            'Configure a valid independent APP_CSRF_MAC_KEY before HTTPS setup'
        );
        Native::require(
            ($settings['APP_BROWSER_ORIGIN'] ?? null) === 'https://localhost:18443',
            implode(' ', [
                'Local HTTPS requires APP_BROWSER_ORIGIN=https://localhost:18443.',
                'Run ./bin/https setup or correct the effective Compose origin, then ./bin/up.'
            ])
        );
        Ingress::verifyKey(
            $root,
            'openssl',
            $root.'/var/https/certs/localhost.pem',
            $root.'/var/https/certs/localhost-key.pem'
        );
    }
}
