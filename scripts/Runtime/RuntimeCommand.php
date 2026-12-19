<?php

declare(strict_types=1);

namespace Fight\Runtime;

use Fight\Tooling\Provider;
use Fight\Tooling\RuntimeWorkflow;

/**
 * Class RuntimeCommand
 *
 * Dispatches host runtime commands
 */
final class RuntimeCommand
{
    /**
     * Parses arguments and dispatches the requested runtime operation
     *
     * @phpstan-param list<string> $arguments
     */
    public static function run(array $arguments): int
    {
        $workingDirectory = getcwd();
        Native::require($workingDirectory !== false, 'Cannot resolve runtime working directory');
        $root = realpath($workingDirectory);
        $selector = null;
        $argument = $arguments[0] ?? '';
        if ($argument === '--worktree' || str_starts_with($argument, '--worktree=')) {
            array_shift($arguments);
            $selector = $argument === '--worktree' ? array_shift($arguments) : substr($argument, strlen('--worktree='));
            Native::require(
                $selector !== null && $selector !== '' && !str_starts_with($selector, '--'),
                'Missing worktree selector'
            );
        }
        $action = array_shift($arguments);
        if ($action === '-h' || $action === '--help') {
            printf(
                "Usage: bin/runtime [--worktree SELECTOR] {%s}\n",
                'up|down|inspect|check-consumers|setup|docker|roots|paths|storage-admit|project-name|image-name|finish'
            );

            return 0;
        }
        $options = [];
        $positionals = [];
        $flags = match ($action) {
            'setup' => ['--unregistered-worktree', '--verification', '--private-verification'],
            'up' => [
                '--unregistered-worktree', '--build-only', '--shared-ingress', '--mailpit-inbox',
                '--verification', '--private-verification'
            ],
            default => [],
        };
        $values = match ($action) {
            'setup', 'down', 'inspect', 'check-consumers' => ['--worktree'],
            'up' => ['--worktree', '--task'],
            'finish' => ['--worktree', '--outcome', '--published-oid', '--pr'],
            'roots' => ['--apply', '--access'],
            'storage-admit' => ['--protect-image'],
            default => [],
        };
        if ($action === 'docker') {
            $positionals = $arguments;
        } else {
            while (($argument = array_shift($arguments)) !== null) {
                if ($argument === '--') {
                    array_push($positionals, ...$arguments);
                    break;
                }
                if ($argument === '--help' || $argument === '-h') {
                    printf("Usage: bin/runtime %s %s\n", $action, implode(' ', [...$values, ...$flags]));

                    return 0;
                }
                [$key, $value] = array_pad(explode('=', $argument, 2), 2, null);
                if (in_array($key, $values, true)) {
                    $value ??= array_shift($arguments);
                    Native::require(
                        $value !== null && $value !== '' && !str_starts_with($value, '--'),
                        'Missing value for '.$key
                    );
                    if ($action === 'check-consumers') {
                        Native::require($selector === null && !isset($options[$key]), 'Select the worktree only once');
                    }
                    $options[$key] = $value;
                } elseif ($value === null && in_array($key, $flags, true)) {
                    $options[$key] = true;
                } else {
                    Native::require(!str_starts_with($argument, '-'), 'Unknown runtime option: '.$key);
                    $positionals[] = $argument;
                }
            }
        }
        $selector = $options['--worktree'] ?? $selector;
        $actions = [
            'up',
            'down',
            'inspect',
            'check-consumers',
            'setup',
            'docker',
            'roots',
            'paths',
            'storage-admit',
            'project-name',
            'image-name',
            'finish'
        ];
        Native::require(in_array($action, $actions, true), 'Select a runtime command; see bin/runtime --help');
        Native::require(match ($action) {
            'docker', 'paths', 'roots' => $positionals !== [],
            'image-name' => count($positionals) === 1,
            default => $positionals === [],
        }, 'Unexpected or missing runtime arguments; see bin/runtime --help');
        if (in_array($action, ['setup', 'inspect', 'docker'], true)) {
            Provider::require(1, ['runtime-workflow']);
        }
        Native::require($root !== false, 'Invalid checkout path');
        $installation = Installation::resolve(
            $root,
            $selector,
            implicit: !in_array($action, ['up', 'down', 'finish'], true),
            teardown: in_array($action, ['down', 'finish'], true)
                || ($action === 'inspect' && $selector !== null && str_starts_with($selector, '/'))
        );
        switch ($action) {
            case 'setup':
                self::setup($installation, $options);
                break;
            case 'up':
                return Startup::up(
                    $installation,
                    $options,
                    verificationHost: self::verificationHost($installation, $options, up: true)
                );
            case 'down':
                return Teardown::down($installation);
            case 'finish':
                foreach (['--worktree', '--outcome', '--published-oid', '--pr'] as $required) {
                    Native::require(isset($options[$required]), 'Missing required finish option: '.$required);
                }

                return WorktreeRemoval::finish(
                    $root,
                    $installation,
                    (string) $options['--outcome'],
                    (string) $options['--published-oid'],
                    (string) $options['--pr']
                );
            case 'docker':
                return self::docker($installation, $positionals);
            case 'check-consumers':
                Native::require(
                    $installation->isolated && $selector === $installation->checkout,
                    'Select the absolute path of a registered isolated checkout with --worktree'
                );
                $installation->verifyLinkedCheckout();
                SourceProtection::checkConsumers($installation);
                echo Native::json(['checkout' => $selector, 'consumers_absent' => true])."\n";
                break;
            case 'inspect':
                $report = RuntimeWorkflow::inspect(
                    $installation->main,
                    $installation->checkout,
                    $installation->project,
                    $installation->state(),
                    static fn () => $installation->isolated ? Recovery::inspect($installation) : null
                );
                echo Native::json($report)."\n";

                return isset($report['recovery_hold']) ? 1 : 0;
            case 'storage-admit':
                $installation->admitStorage();
                break;
            case 'project-name':
                echo $installation->project."\n";
                break;
            case 'image-name':
                $browserImage = 'fight-agent-os-client-browser:node24.22.1-playwright1.61.0';
                $tag = $installation->isolated ? $installation->project.'-'.$positionals[0] : $browserImage;
                echo $tag."\n";
                break;
            case 'paths':
                foreach ($positionals as $value) {
                    Native::require($value !== '', 'Output path must not be empty');
                    $target = $value[0] === '/' ? $value : $installation->checkout.'/'.$value;
                    $target = Native::canonical($target);
                    Native::require(
                        Native::beneath($target, $installation->checkout) && $target !== $installation->checkout,
                        'Output path must remain beneath selected checkout'
                    );
                    $mapped = $installation->outputPath($target);
                    Native::require(Native::canonical($mapped) === $mapped, 'Output path alias refused');
                    Native::mkdir($mapped);
                }
                break;
            case 'roots':
                ApprovedRoots::operate($installation, $positionals, $options);
                break;
        }

        return 0;
    }

    /**
     * Initializes settings and locked tooling without starting the app
     *
     * @phpstan-param array<string,string|true> $options
     */
    private static function setup(Installation $installation, array $options): void
    {
        $unregistered = isset($options['--unregistered-worktree']);
        $host = self::verificationHost($installation, $options);
        if ($host === null) {
            $installation->requireOrdinaryPreparation();
            if ($unregistered) {
                DomainBinding::ensure($installation, null, true);
            }
        }
        $environment = Installation::environment($installation->isolated);
        RuntimeWorkflow::prepare(
            $installation->admitStorage(...),
            static fn () => self::configure($installation, $environment, $unregistered, $host),
            static fn () => Native::run(
                [$installation->checkout.'/bin/pi-dependencies', 'setup'],
                $installation->checkout,
                $environment
            )
        );
        echo "Installation configuration and Pi dependencies prepared; no application service or migration started.\n";
    }

    /**
     * Resolves verification options without combining them with ordinary startup modes
     *
     * @phpstan-param array<string,string|true> $options
     */
    private static function verificationHost(Installation $installation, array $options, bool $up = false): ?string
    {
        $automatic = isset($options['--verification']);
        $privateOnly = isset($options['--private-verification']);
        if (!$automatic && !$privateOnly) {
            return null;
        }
        Native::require(
            !($automatic && $privateOnly) && !isset($options['--unregistered-worktree'])
            && !isset($options['--task']) && !isset($options['--shared-ingress'])
            && !isset($options['--mailpit-inbox']),
            'Select one verification mode without domain or preview options'
        );
        Native::require(!$up || isset($options['--build-only']), 'Verification up requires --build-only');
        $host = $installation->verificationHost($privateOnly);
        if ($host === Installation::VERIFICATION_HOST) {
            echo "Private verification: no local-domain registry access.\n";
        } else {
            echo "Retained verification: used the saved origin and a read-only local-domain registry check.\n";
        }

        return $host;
    }

    /**
     * Applies Agent OS domain and secret policy to the selected runtime
     *
     * @phpstan-param array<string,string> $environment
     */
    private static function configure(
        Installation $installation,
        array $environment,
        bool $unregistered,
        ?string $verificationHost
    ): void {
        if ($verificationHost !== null) {
            $installation->prepare($verificationHost, initialize: true);
        } elseif ($installation->isolated) {
            $registration = $unregistered ? null : DomainBinding::ensure($installation, null, false);
            $installation->prepare($registration['host'] ?? $installation->project.'.localhost', initialize: true);
        } else {
            $private = $installation->checkout.'/.env';
            Native::require(is_file($private) && !is_link($private), 'Create the ignored .env before runtime setup');
            $raw = Native::run(
                [...$installation->compose(), 'config', '--environment'],
                $installation->checkout,
                $environment,
                capture: true
            );
            $values = [];
            foreach (Native::lines($raw) as $line) {
                if (str_contains($line, '=')) {
                    [$key, $value] = explode('=', $line, 2);
                    $values[$key] = $value;
                }
            }
            Secrets::provision($installation->state().'/secrets', $values);
        }
    }

    /**
     * Runs Docker with the selected project environment and mounts
     *
     * @phpstan-param list<string> $arguments
     */
    private static function docker(Installation $installation, array $arguments): int
    {
        Native::require($arguments !== [], 'Missing Docker command');
        $checkout = $installation->checkout;
        $environment = Installation::environment($installation->isolated);
        if ($arguments[0] === 'compose') {
            if ($installation->isolated) {
                RuntimeWorkflow::prepareMissing(
                    $installation->state(),
                    'override.yaml',
                    'output',
                    static function () use ($installation): void {
                        $installation->requireOrdinaryPreparation();
                        $binding = DomainBinding::current($installation);
                        $installation->prepare($binding['host'] ?? $installation->project.'.localhost');
                    }
                );
            }

            $invoke = static fn (?string $allocation = null, array $proof = []): int => Native::process(
                [...$installation->compose(), ...array_values($proof), ...array_slice($arguments, 1)],
                $checkout,
                $environment,
                timeout: null
            )[0];
            $position = self::composeSubcommand($arguments);
            $command = $arguments[$position] ?? '';
            $operation = match ($command) {
                'up', 'create', 'run', 'watch', 'scale' => 'compose-start',
                'build' => 'compose-build',
                'down', 'rm' => 'compose-remove',
                default => null,
            };

            $optionsEnd = ($arguments[$position - 1] ?? '') === '--' ? $position - 1 : $position;

            return $operation === null ? $invoke() : Recovery::change(
                $installation,
                $operation,
                $invoke,
                composeOptions: array_slice($arguments, 1, $optionsEnd - 1),
                composeBuild: self::composeBuildSelection($command, array_slice($arguments, $position + 1))
            );
        }
        if ($installation->isolated && $arguments[0] === 'run') {
            for ($index = 2, $count = count($arguments); $index < $count; ++$index) {
                if ($arguments[$index - 1] === '--mount') {
                    $fields = explode(',', $arguments[$index]);
                    foreach ($fields as &$field) {
                        if (str_starts_with($field, 'source=') || str_starts_with($field, 'src=')) {
                            $field = 'source='.$installation->outputPath(explode('=', $field, 2)[1]);
                        }
                    }
                    unset($field);
                    $arguments[$index] = implode(',', $fields);
                }
            }
            array_splice($arguments, 1, 0, ['--label', 'com.docker.compose.project='.$installation->project]);
        }

        if ($installation->isolated && in_array($arguments[0], ['run', 'build'], true)) {
            $tags = $arguments[0] === 'build' ? self::directBuildTags($arguments) : [];

            return Recovery::change(
                $installation,
                $arguments[0] === 'build' ? 'docker-build' : 'docker-run',
                static function (?string $allocation, array $proof) use ($arguments, $checkout, $environment): int {
                    if ($allocation !== null) {
                        array_splice($arguments, 1, 0, ['--label', Recovery::LABEL.'='.$allocation, ...$proof]);
                    }

                    return Native::process(['docker', ...$arguments], $checkout, $environment, timeout: null)[0];
                },
                tags: $tags,
                registerBuild: $tags === [$installation->project.'-pi-harness']
            );
        }

        return Native::process(['docker', ...$arguments], $checkout, $environment, timeout: null)[0];
    }

    /**
     * Finds the Compose subcommand position without treating global option values as commands
     *
     * @phpstan-param list<string> $arguments
     */
    private static function composeSubcommand(array $arguments): int
    {
        $values = [
            '-f', '-p', '--file', '--project-name', '--project-directory', '--profile',
            '--env-file', '--ansi', '--parallel', '--progress'
        ];
        for ($i = 1; isset($arguments[$i]); ++$i) {
            $argument = $arguments[$i];
            if ($argument === '--') {
                return $i + 1;
            }
            if (!str_starts_with($argument, '-')) {
                return $i;
            }
            if (in_array($argument, $values, true)) {
                ++$i;
            }
        }

        return $i;
    }

    /**
     * Finds build plan arguments only for supported Compose commands and service arguments
     *
     * @phpstan-param list<string> $arguments
     *
     * @return array{services:list<string>,runtimeDependencies:bool,withDependencies:bool}|null
     */
    private static function composeBuildSelection(string $command, array $arguments): ?array
    {
        [$values, $flags] = match ($command) {
            'build' => [
                ['--build-arg', '--builder', '-m', '--memory', '--provenance', '--sbom', '--ssh'],
                ['--no-cache', '--pull', '-q', '--quiet', '--with-dependencies']
            ],
            'up', 'create' => [
                [
                    '--attach', '--no-attach', '--exit-code-from', '--pull', '--scale', '-t', '--timeout',
                    '--wait-timeout'
                ],
                [
                    '--abort-on-container-exit', '--abort-on-container-failure', '--always-recreate-deps',
                    '--attach-dependencies', '--build', '-d', '--detach', '--force-recreate', '--menu', '--no-color',
                    '--no-deps', '--no-log-prefix', '--no-recreate', '--no-start', '--quiet-build', '--quiet-pull',
                    '--remove-orphans', '-V', '--renew-anon-volumes', '--timestamps', '--wait', '-y', '--yes'
                ]
            ],
            'run' => [
                [
                    '--cap-add', '--cap-drop', '--entrypoint', '-e', '--env', '--env-from-file', '-l', '--label',
                    '--name', '-p', '--publish', '--pull', '-u', '--user', '-v', '--volume', '-w', '--workdir'
                ],
                [
                    '--build', '-d', '--detach', '-i', '--interactive', '--no-deps', '-T', '--no-tty', '-q',
                    '--quiet', '--quiet-build', '--quiet-pull', '--remove-orphans', '--rm', '-P', '--service-ports',
                    '--use-aliases'
                ]
            ],
            default => [[], []]
        };
        if ($flags === []) {
            return null;
        }
        $runtimeDependencies = in_array($command, ['run', 'up'], true);
        $withDependencies = false;
        $services = [];
        $options = true;
        for ($i = 0; isset($arguments[$i]); ++$i) {
            $argument = $arguments[$i];
            if ($options && $argument === '--') {
                $options = false;
            } elseif ($options && str_starts_with($argument, '-')) {
                [$option, $value] = array_pad(explode('=', $argument, 2), 2, null);
                if (in_array($option, $values, true)) {
                    if ($value === null) {
                        ++$i;
                    }
                } elseif (!in_array($option, $flags, true)) {
                    // Includes --no-build and unknown syntax: do not predict image outputs.
                    return null;
                } elseif ($option === '--with-dependencies' || $option === '--no-deps') {
                    // Compose uses Go's Boolean spellings; a bare flag means true.
                    $enabled = match ($value) {
                        null, '1', 't', 'T', 'true', 'TRUE', 'True' => true,
                        '0', 'f', 'F', 'false', 'FALSE', 'False' => false,
                        default => null
                    };
                    if ($enabled === null) {
                        return null;
                    }
                    if ($option === '--with-dependencies') {
                        $withDependencies = $enabled;
                    } else {
                        $runtimeDependencies = !$enabled;
                    }
                }
            } elseif (preg_match('/^[a-zA-Z0-9_][a-zA-Z0-9_.-]*$/D', $argument) !== 1) {
                return null;
            } else {
                $services[] = $argument;
                if ($command === 'run') {
                    // Everything after the service is the container's command, not Compose arguments.
                    break;
                }
            }
        }

        return [
            'services'            => $services,
            'runtimeDependencies' => $runtimeDependencies,
            'withDependencies'    => $withDependencies || ($command === 'up' && $runtimeDependencies)
        ];
    }

    /**
     * Reads explicit tag flags without mistaking another option's value for a destination
     *
     * @phpstan-param list<string> $arguments
     *
     * @return list<string>
     */
    private static function directBuildTags(array $arguments): array
    {
        $values = [
            '-f', '--file', '--add-host', '--allow', '--annotation', '--attest', '--build-arg', '--build-context',
            '--builder', '--cache-from', '--cache-to', '--cgroup-parent', '--iidfile', '--label', '--metadata-file',
            '--network', '--no-cache-filter', '--platform', '--policy', '--progress', '--provenance', '--resource',
            '--sbom', '--secret', '--shm-size', '--ssh', '--target', '--ulimit'
        ];
        $flags = ['-D', '--debug', '--load', '--no-cache', '--pull', '-q', '--quiet'];
        $tags = [];
        for ($i = 1; isset($arguments[$i]); ++$i) {
            $argument = $arguments[$i];
            if ($argument === '--') {
                break;
            }
            if ($argument === '-' || !str_starts_with($argument, '-')) {
                continue;
            }
            if (preg_match('/^(-[tf])=?(.+)$/D', $argument, $parts) === 1 && !str_starts_with($argument, '--')) {
                [, $option, $value] = $parts;
            } else {
                [$option, $value] = array_pad(explode('=', $argument, 2), 2, null);
            }
            if (in_array($option, ['-t', '--tag'], true)) {
                $tags[] = $value ?? $arguments[++$i] ?? '';
            } elseif (in_array($option, $values, true)) {
                if ($value === null) {
                    ++$i;
                }
            } elseif (!in_array($option, $flags, true)) {
                // Unknown or alternate export syntax is not evidence of a local destination.
                return [];
            }
        }

        return $tags;
    }
}
