<?php

declare(strict_types=1);

namespace Fight\HumanQa;

use Fight\Runtime\DomainBinding;
use Fight\Runtime\Installation;
use Fight\Runtime\Native;

/**
 * Class Scenario
 *
 * Prepares one pending synthetic activation in the selected project
 */
final class Scenario
{
    /**
     * Returns the path to the owner-readable activation page
     */
    public static function path(Installation $installation): string
    {
        return $installation->state().'/output/qa-activation.html';
    }

    /**
     * Reads the isolated application's host without changing its binding
     */
    public static function host(Installation $installation): string
    {
        return DomainBinding::current($installation)['host'] ?? $installation->project.'.localhost';
    }

    /**
     * Uses only the qualified checkout's documented setup wrappers
     */
    public static function prepare(string $root, Installation $installation): void
    {
        $checkout = $installation->checkout;
        $environment = Installation::environment(true);
        $tool = static function (array $arguments, bool $capture = false) use ($checkout, $environment): string {
            Command::checkInterruption();
            $command = [$checkout.'/bin/'.$arguments[0], ...array_values(array_slice($arguments, 1))];

            return Native::run($command, $checkout, $environment, capture: $capture);
        };
        $private = $installation->state().'/task.env';
        $contents = str_replace(
            "APP_CREDENTIAL_DELIVERY_ADAPTER='null'\n",
            "APP_CREDENTIAL_DELIVERY_ADAPTER='catcher'\n",
            Native::read($private),
            $changed
        );
        Native::require($changed === 1, 'Unexpected disposable delivery configuration; inspect privately');
        Native::writePrivate($private, $contents);
        Native::run([$root.'/bin/up', '--worktree', $checkout, '--build-only'], $root, $environment);
        $tool([
            'composer', 'install', '--no-interaction', '--prefer-dist', '--no-progress', '--no-scripts', '--no-plugins'
        ]);
        $tool(['pi-dependencies', 'setup']);
        $tool(['client', 'setup']);
        $tool(['client', 'build']);
        $tool(['database', 'start']);
        $tool(['database', 'migrate']);
        // Do not print the application's URL before scenario readiness is proved.
        Native::run([$root.'/bin/up', '--worktree', $checkout], $root, $environment, capture: true);
        $tool(['validations', 'export']);
        $tool(['validations', 'check']);
        $result = json_decode($tool([
            'console', 'user:bootstrap-super-admin', '--internal', '--confirm-bootstrap',
            '--operator='.Native::uuid(), '--email=human-qa@example.test'
        ], true), true, flags: JSON_THROW_ON_ERROR);
        Native::require(
            ($result['status'] ?? null) === 'bootstrap_complete',
            'Synthetic bootstrap incomplete; inspect isolated state'
        );

        // The mailbox response contains activation material. Never stream or report it.
        $mailbox = static function (string $path) use ($installation, $checkout, $environment): array {
            Command::checkInterruption();
            $code = 'echo file_get_contents('.Native::json('http://mailcatcher:8025/api/v1/'.$path).');';

            return Native::query([
                ...$installation->compose(), 'exec', '-T', 'web', 'php', '-r', $code
            ], $checkout, $environment);
        };
        $messages = $mailbox('messages');
        Native::require(
            ($messages['total'] ?? null) === 1 && count($messages['messages'] ?? []) === 1,
            'Synthetic catcher mail unavailable/ambiguous; no activation scenario ready'
        );
        $id = $messages['messages'][0]['ID'] ?? '';
        Native::require(preg_match('/^[A-Za-z0-9-]+$/D', $id) === 1, 'Invalid catcher message identifier');
        $message = $mailbox('message/'.$id);
        $host = preg_quote(self::host($installation), '~');
        preg_match_all('~https://'.$host.'/activate#[^\s<>"\']+~', $message['Text'] ?? '', $links);
        Native::require(
            count(array_unique($links[0])) === 1,
            'Documented synthetic activation link unavailable; unsupported revision'
        );
        $link = htmlspecialchars($links[0][0], ENT_QUOTES, 'UTF-8');
        Native::writePrivate(self::path($installation), <<<HTML
            <!doctype html><meta name="referrer" content="no-referrer">
            <title>Disposable human QA</title><h1>Synthetic QA account</h1>
            <p>Fresh isolated data only. Activate human-qa@example.test, choose a password, then sign in.</p>
            <a rel="noreferrer" href="{$link}">Activate synthetic account</a>
            HTML
        );
    }
}
