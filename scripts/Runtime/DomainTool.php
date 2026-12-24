<?php

declare(strict_types=1);

namespace Fight\Runtime;

/**
 * Class DomainTool
 *
 * Derives named browser tool routes from an exact checkout binding
 *
 * @phpstan-import-type Binding from DomainBinding
 * @phpstan-import-type Project from DomainBinding
 */
final class DomainTool
{
    /**
     * Derives one exact browser name; leaves Mailpit and TASK app names reserved
     */
    public static function host(string $name, string $appHost): string
    {
        $zone = DomainBinding::namespace($appHost);
        Native::require($zone !== null && self::validName($name), 'Invalid browser tool name');
        $host = $name.($zone === $appHost ? '.' : '-').$appHost;
        Native::require(strlen($host) <= 253 && strpos($host, '.') <= 63, 'Overlength browser tool hostname');

        return $host;
    }

    /**
     * Checks the selected checkout's declaration and returns its preview fingerprint
     */
    public static function declaration(Installation $target, string $name): string
    {
        $profile = IngressClient::profile($target->checkout);
        $declaredTools = $profile['https_tools'] ?? null;
        Native::require(is_array($declaredTools), 'No browser tools declared by selected checkout');
        // An older consumer may declare names and supply its own gateway.
        $names = array_is_list($declaredTools) ? $declaredTools : array_diff(array_keys($declaredTools), ['mailpit']);
        foreach ($names as $declared) {
            Native::require(is_string($declared) && self::validName($declared), 'Invalid declared browser tool name');
        }
        Native::require(count($names) === count(array_unique($names)), 'Duplicate browser tool declaration');
        Native::require(in_array($name, $names, true), 'Browser tool is not declared by selected checkout');

        return hash('sha256', Native::json($profile));
    }

    /**
     * Lists exact saved tool hosts with their bound Compose projects
     *
     * @phpstan-param Binding $binding
     * @return array<string,string>
     */
    public static function routes(array $binding): array
    {
        $routes = [];
        foreach ($binding['tools'] ?? [] as $name => $project) {
            $routes[self::host($name, $binding['host'])] = $project;
        }

        return $routes;
    }

    /**
     * Lists exact tool names after checking for app, reservation and tool collisions
     *
     * @phpstan-param array<string,Project> $projects
     * @return array<string,string> Tool hosts and their certificate namespaces
     */
    public static function inventory(array $projects): array
    {
        $apps = $named = $tools = [];
        foreach ($projects as $project) {
            $zone = $project['namespace'];
            foreach (isset($project['app']) ? [$project['app']] : ($project['reserved'] ?? []) as $slug) {
                $apps[$slug.'.'.$zone] = true;
            }
            foreach ($project['named_apps'] ?? [] as $slug) {
                $named[] = $slug.'.'.$zone;
            }
            foreach ($project['bindings'] as $binding) {
                $apps[$binding['host']] = true;
                if ($binding['task'] !== null) {
                    array_push($named, ...array_values(DomainBinding::namedHosts($project, $binding)));
                }
                foreach (self::routes($binding) as $host => $_compose) {
                    Native::require(!isset($tools[$host]), 'Conflicting browser tool hostname: '.$host);
                    $tools[$host] = $zone;
                }
            }
        }
        foreach ($named as $host) {
            Native::require(!isset($apps[$host]), 'Conflicting named app hostname: '.$host);
            $apps[$host] = true;
        }
        foreach ($tools as $host => $unusedZone) {
            Native::require(!isset($apps[$host]), 'Browser tool conflicts with an app hostname: '.$host);
        }

        return $tools;
    }

    /**
     * Checks a canonical tool label without accepting aliases or addresses
     */
    public static function validName(string $name): bool
    {
        return preg_match('/^[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?$/D', $name) === 1
            && !in_array($name, ['local', 'mail', 'task'], true)
            && !str_starts_with($name, 'mail-') && !str_starts_with($name, 'task-');
    }
}
