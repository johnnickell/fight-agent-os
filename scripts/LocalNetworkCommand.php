<?php

declare(strict_types=1);

use Fight\Runtime\DirectHttps;
use Fight\Runtime\DomainBinding;
use Fight\Runtime\DomainCommand;
use Fight\Runtime\DomainRetirement;
use Fight\Runtime\Ingress;
use Fight\Runtime\IngressCertificate;
use Fight\Runtime\IngressClient;
use Fight\Runtime\IngressControl;
use Fight\Runtime\IngressPreview;
use Fight\Runtime\Installation;
use Fight\Runtime\LocalDns;
use Fight\Runtime\Native;
use Fight\Tooling\IngressSupplier;
use Fight\Tooling\Provider;

const LOCAL_NETWORK_HELP_FLAGS = ['-h', '--help'];

/**
 * Parses the explicit option list and rejects ambiguous or extraneous selections
 *
 * @phpstan-param list<string> $arguments
 * @phpstan-param Closure(): never $showHelp
 * @phpstan-param list<string> $flags
 * @phpstan-param list<string> $values
 * @phpstan-param list<string> $repeat
 * @return array{array<string,mixed>,list<string>}
 */
function options(array $arguments, Closure $showHelp, array $flags = [], array $values = [], array $repeat = []): array
{
    $result = $positionals = $repeated = [];
    while (($argument = array_shift($arguments)) !== null) {
        if (in_array($argument, LOCAL_NETWORK_HELP_FLAGS, true)) {
            $showHelp();
        }
        if (!str_starts_with($argument, '-')) {
            $positionals[] = $argument;
            continue;
        }
        [$key, $value] = array_pad(explode('=', $argument, 2), 2, null);
        Native::require(!isset($result[$key]) || in_array($key, $repeat, true), 'Option repeated: '.$key);
        if ($value === null && in_array($key, $flags, true)) {
            $result[$key] = true;
            continue;
        }
        Native::require(in_array($key, $values, true) || in_array($key, $repeat, true), 'Unknown option: '.$key);
        $value ??= array_shift($arguments);
        Native::require($value !== null && $value !== '' && !str_starts_with($value, '--'), 'Missing value for '.$key);
        if (in_array($key, $repeat, true)) {
            $repeated[$key][] = $value;
        } else {
            $result[$key] = $value;
        }
    }

    return [$result + $repeated, $positionals];
}

/**
 * Routes the thin host commands through the pinned PHP runtime
 *
 * @phpstan-param list<string> $arguments
 * @phpstan-param Closure(): never $showHelp
 */
function dispatch(string $tool, string $action, array $arguments, Closure $showHelp): void
{
    $source = dirname(__DIR__);
    if ($tool === 'https') {
        Native::require(
            $arguments === [] && in_array($action, ['setup', 'status', 'check-ingress', 'down', 'remove'], true),
            'Select setup, status, check-ingress, down or remove (without URL arguments)'
        );
        if ($action === 'check-ingress') {
            Ingress::checkHost(Installation::resolve($source, implicit: true));
        } else {
            (new DirectHttps($source))->operate($action);
        }

        return;
    }
    $supplier = IngressSupplier::root($source);
    if ($tool === 'local-dns') {
        Native::require(
            $arguments === []
                && in_array($action, ['plan', 'apply', 'check', 'up', 'down', 'status', 'enrollment'], true),
            'Select plan, apply, check, up, down, status or enrollment'
        );
        (new LocalDns($supplier))->operate($action);

        return;
    }
    if ($tool === 'local-domain') {
        if ($action === 'plan' || $action === 'ensure') {
            [$parsedOptions, $rest] = options(
                $arguments,
                $showHelp,
                $action === 'plan' ? ['--primary', '--remove', '--same-checkout'] : [],
                [
                    '--project-root', '--worktree', '--task',
                    ...($action === 'plan' ? [
                        '--namespace', '--mailpit', '--tool', '--tool-state', '--app-slug', '--app-project-root'
                    ] : [])
                ]
            );
            Native::require($rest === [], 'Unexpected local-domain arguments');
            $target = IngressClient::target(
                $parsedOptions['--project-root'] ?? $supplier,
                $parsedOptions['--worktree'] ?? null,
                bindingRemoval: isset($parsedOptions['--remove'])
            );
            if (isset($parsedOptions['--app-slug'])) {
                $allowed = ['--app-slug', '--app-project-root', '--project-root', '--same-checkout'];
                Native::require(
                    array_diff(array_keys($parsedOptions), $allowed) === [],
                    'Preview the app separately from any checkout binding or namespace change'
                );
                DomainCommand::planApp(
                    $supplier,
                    $target,
                    $parsedOptions['--app-slug'],
                    $parsedOptions['--app-project-root'] ?? null,
                    isset($parsedOptions['--same-checkout'])
                );
            } elseif ($action === 'plan') {
                Native::require(
                    !isset($parsedOptions['--app-project-root']) && !isset($parsedOptions['--same-checkout']),
                    'An app assignment requires --app-slug'
                );
                DomainCommand::plan(
                    $supplier,
                    $target,
                    $parsedOptions['--namespace'] ?? null,
                    $parsedOptions['--task'] ?? null,
                    isset($parsedOptions['--primary']),
                    isset($parsedOptions['--remove']),
                    $parsedOptions['--mailpit'] ?? null,
                    $parsedOptions['--tool'] ?? null,
                    $parsedOptions['--tool-state'] ?? null
                );
            } else {
                $binding = DomainBinding::ensure($target, $parsedOptions['--task'] ?? null, false, $supplier);
                if ($binding !== null) {
                    $binding['named_apps'] = (object) ($binding['named_apps'] ?? []);
                }
                echo Native::json($binding)."\n";
            }

            return;
        }
        if ($action === 'apply' && count($arguments) === 1) {
            DomainCommand::apply($supplier, $arguments[0]);
        } elseif ($action === 'install' && $arguments === []) {
            IngressClient::install($source, $supplier);
        } elseif ($action === 'initialize' && $arguments === []) {
            DomainBinding::locked($supplier, static function () use ($supplier): void {
                [$availability, $data] = DomainRetirement::inventory($supplier);
                Native::require(
                    in_array($availability, ['available', 'legacy', 'missing'], true),
                    'Inspect the unusable registry before initialization'
                );
                if ($availability !== 'available') {
                    DomainBinding::write($supplier, $data ?? ['version' => 1, 'projects' => []]);
                }
            });
        } elseif ($action === 'status' || $action === 'lookup') {
            $lookup = $action === 'lookup';
            [$selected, $rest] = options(
                $arguments,
                $showHelp,
                values: $lookup ? ['--project-root', '--worktree', '--expect-registry'] : ['--expect-registry']
            );
            $expected = $selected['--expect-registry'] ?? null;
            Native::require(
                $rest === [] && ($expected === null || DomainBinding::uuid($expected)),
                'Select an exact expected registry UUID'
            );
            if ($lookup) {
                Native::require(isset($selected['--project-root']), 'Checkout lookup requires --project-root');
                $worktree = $selected['--worktree'] ?? null;
                Native::require(
                    $worktree === null || str_starts_with($worktree, '/'),
                    'Use the exact registered consumer checkout'
                );
                $target = IngressClient::target($selected['--project-root'], $worktree);
                $selection = DomainBinding::lookup($supplier, $target, $expected);
                if ($selection['binding'] !== null) {
                    $selection['binding']['named_apps'] = (object) $selection['binding']['named_apps'];
                }
                echo Native::json($selection)."\n";

                return;
            }
            [$availability, $data] = DomainRetirement::inventory($supplier, $expected);
            $document = $data === null ? [] : json_decode(DomainBinding::document($data), flags: JSON_THROW_ON_ERROR);
            echo Native::json([
                'availability' => $availability,
                'registry_id'  => $data['registry_id'] ?? null,
                'version'      => $data['version'] ?? null,
                'projects'     => $document->projects ?? null
            ], JSON_PRETTY_PRINT)."\n";
            Native::require($data !== null, 'Registry is '.$availability);
        } elseif ($action === 'retirement' || $action === 'with-retirement') {
            $proof = json_decode($arguments[0] ?? '', true, flags: JSON_THROW_ON_ERROR);
            Native::require(DomainRetirement::valid($proof), 'Select the exact saved retirement proof');
            if ($action === 'retirement' && count($arguments) === 1) {
                echo Native::json(DomainRetirement::result($supplier, $proof))."\n";
            } elseif ($action === 'with-retirement' && ($arguments[2] ?? null) === '--') {
                DomainRetirement::guard($supplier, $proof, $arguments[1], array_slice($arguments, 3));
            } else {
                throw new RuntimeException('Select retirement PROOF or with-retirement PROOF PHASE -- COMMAND');
            }
        } else {
            throw new RuntimeException('Unknown local-domain operation; see ./bin/local-domain --help');
        }

        return;
    }
    Native::require($tool === 'ingress', 'Unknown local networking tool');
    if (in_array($action, ['certificate', 'preview'], true)) {
        Provider::require(1, ['ingress-workflow']);
    }
    [$flags, $values, $repeat] = match ($action) {
        'setup' => [[], ['--front-door', '--https-port'], []],
        'up' => [['--bind-ports'], [], []],
        'certificate' => [[], ['--certificate-action', '--worktree', '--consumer-root'], []],
        'preview' => [[], ['--worktree', '--consumer-root', '--expect-binding'], []],
        'herd-config' => [[], [], ['--include-worktree', '--consumer-root']],
        'status', 'down', 'remove' => [[], [], []],
        default => throw new RuntimeException('Unknown ingress action; see ./bin/ingress --help'),
    };
    [$parsedOptions, $rest] = options($arguments, $showHelp, $flags, $values, $repeat);
    Native::require($rest === [], 'Unexpected ingress arguments');
    switch ($action) {
        case 'setup':
            $frontDoorMode = $parsedOptions['--front-door'] ?? 'independent';
            $port = $frontDoorMode === 'external' ? null : 443;
            if (isset($parsedOptions['--https-port'])) {
                $port = filter_var($parsedOptions['--https-port'], FILTER_VALIDATE_INT);
            }
            Native::require($port !== false, 'HTTPS port must be an integer');
            IngressControl::setup($supplier, $frontDoorMode, $port);
            break;
        case 'certificate':
            IngressCertificate::operate(
                $supplier,
                $parsedOptions['--certificate-action'] ?? '',
                $parsedOptions['--worktree'] ?? null,
                $parsedOptions['--consumer-root'] ?? null
            );
            break;
        case 'preview':
            Native::require(isset($parsedOptions['--consumer-root']), 'Project preview requires --consumer-root');
            IngressPreview::up(
                $supplier,
                $parsedOptions['--consumer-root'],
                $parsedOptions['--worktree'] ?? null,
                $parsedOptions['--expect-binding'] ?? null
            );
            break;
        case 'herd-config':
            IngressControl::herd(
                $supplier,
                $parsedOptions['--include-worktree'] ?? [],
                $parsedOptions['--consumer-root'] ?? []
            );
            break;
        default:
            IngressControl::operate($supplier, $action, isset($parsedOptions['--bind-ports']));
    }
}
