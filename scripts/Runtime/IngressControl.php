<?php

declare(strict_types=1);

namespace Fight\Runtime;

use FilesystemIterator;
use SplFileInfo;

/**
 * Class IngressControl
 *
 * Operates only the explicitly selected shared ingress supplier
 */
final class IngressControl
{
    private const CONFIG = ['nginx.conf', 'routes.tmpl', 'proxy-headers.conf'];

    /**
     * Writes qualified configuration and creates only the missing supplier network
     */
    public static function setup(string $supplier, string $frontDoorMode, ?int $port): void
    {
        $state = Ingress::state($supplier);
        if (Native::exists($state.'/compose.json')) {
            $existingOwner = Ingress::model($supplier)['x-fight-owner'] ?? null;
            Native::require($existingOwner === $supplier, 'Unknown configuration; inspect it before setup');
        }
        [$network] = Ingress::owned($supplier);
        $model = Ingress::configuration($supplier, $frontDoorMode, $port);
        foreach (['routes', 'certs'] as $name) {
            $path = $state.'/'.$name;
            Native::require(Native::canonical($path) === $path && !is_link($path), 'Aliased ingress directory refused');
            Native::mkdir($path);
        }
        foreach (self::CONFIG as $name) {
            Native::writePrivate($state.'/'.$name, self::source($name));
        }
        $routes = $state.'/routes/routes.conf';
        Native::require(!is_link($routes), 'Aliased routes refused');
        if (!file_exists($routes)) {
            Native::writePrivate($routes, "# No application gateways enrolled\n");
        }
        Native::writePrivate($state.'/compose.json', Native::json($model, JSON_PRETTY_PRINT)."\n");
        Ingress::compose($supplier, ['config', '--quiet']);
        if ($network === null) {
            $owner = 'io.fight.ingress.owner='.$supplier;
            Native::text(['docker', 'network', 'create', '--label', $owner, Ingress::PROJECT], $supplier);
        }
        echo "Prepared ingress configuration and network. Listeners, certificates, trust and apps unchanged.\n";
    }

    /**
     * Starts, reports, stops or removes only the owned supplier resources
     */
    public static function operate(string $supplier, string $action, bool $bind): void
    {
        Ingress::validate($supplier);
        [$network, $items] = Ingress::owned($supplier);
        switch ($action) {
            case 'up':
                Native::require($bind, 'Explicit listener operation required: ./bin/ingress up --bind-ports');
                Native::require($network !== null, 'Ingress network missing; run explicit setup');
                [, , $published] = Ingress::listeners(Ingress::model($supplier));
                if (!in_array(true, array_column(array_column($items, 'State'), 'Running'), true)) {
                    foreach ($published as $binding) {
                        $port = explode(':', $binding)[1];
                        $socket = @stream_socket_client('tcp://127.0.0.1:'.$port, $errno, $error, 1);
                        if (is_resource($socket)) {
                            fclose($socket);
                        }
                        Native::require(
                            $socket === false && $errno === (PHP_OS_FAMILY === 'Darwin' ? 61 : 111),
                            'Port '.$port.' unavailable; operator must resolve it without foreign teardown'
                        );
                    }
                }
                $certificateDirectory = Ingress::state($supplier).'/certs';
                Native::require(
                    realpath($certificateDirectory) === $certificateDirectory,
                    'Missing or aliased supplier certificate directory'
                );
                foreach (new FilesystemIterator($certificateDirectory) as $entry) {
                    Native::require($entry instanceof SplFileInfo, 'Cannot inspect supplier leaves');
                    $name = $entry->getFilename();
                    $validName = str_ends_with($name, '.localhost') || DomainBinding::namespace($name) !== null;
                    if ($entry->isDir() && $validName) {
                        Ingress::checkLeaf($supplier, $name);
                    }
                }
                $startupArguments = ['up', '--detach', '--force-recreate', '--wait', '--wait-timeout', '60'];
                Ingress::compose($supplier, $startupArguments, false);
                Ingress::ready($supplier);
                Ingress::compose($supplier, ['exec', '-T', 'nginx', 'nginx', '-s', 'reload']);
                echo "Ingress services ready; application URLs require their own verified root/CSRF readiness.\n";
                break;
            case 'status':
                self::status($supplier);
                break;
            case 'down':
            case 'remove':
                Ingress::compose($supplier, ['down', '--remove-orphans'], false);
                [$network, $remaining] = Ingress::owned($supplier);
                Native::require($remaining === [], 'Ingress containers remain; cleanup incomplete');
                if ($action === 'remove' && $network !== null) {
                    Native::run(['docker', 'network', 'rm', $network['Id']], $supplier);
                }
                echo "Ingress stopped; applications, leaves, trust and foreign resources preserved.\n";
                echo $action === 'remove' ? "Use setup before restarting.\n" : "Network retained.\n";
                break;
        }
    }

    /**
     * Renders a candidate include without installing it or operating Herd
     *
     * @phpstan-param list<string> $included
     * @phpstan-param list<string> $consumers
     */
    public static function herd(string $supplier, array $included, array $consumers): void
    {
        Ingress::validate($supplier);
        [$frontDoorMode, $port] = Ingress::listeners(Ingress::model($supplier));
        Native::require($frontDoorMode === 'herd', 'Select explicit setup --front-door herd --https-port PORT first');
        $state = Ingress::state($supplier);
        Native::require(strpbrk($state, "\\\"\n\r\$") === false, 'Unsupported Nginx configuration path');
        $hosts = self::hosts($supplier, $supplier);
        foreach ($consumers as $root) {
            IngressClient::target($root, preview: true);
            array_push($hosts, ...self::hosts($supplier, $root));
        }
        foreach ($included as $selector) {
            Native::require(str_starts_with($selector, '/'), 'Include the exact absolute checkout path');
            $host = IngressCertificate::host($supplier, $selector, planned: true);
            Ingress::checkLeaf($supplier, $host);
            $hosts[] = $host;
        }
        $hosts = array_unique($hosts);
        sort($hosts);
        $template = self::source('herd.conf.tmpl');
        $blocks = [];
        foreach ($hosts as $host) {
            if (!Native::exists(Ingress::certificates($supplier, $host))) {
                continue;
            }
            Ingress::checkLeaf($supplier, $host);
            $connection = DomainBinding::mailNamespace($host) === null ? 'proxy_set_header Connection "";' : implode(
                "\n        ",
                [
                    'proxy_http_version 1.1;',
                    'proxy_set_header Upgrade $http_upgrade;',
                    'proxy_set_header Connection "upgrade";',
                    'proxy_set_header Sec-WebSocket-Key $http_sec_websocket_key;',
                    'proxy_set_header Sec-WebSocket-Version $http_sec_websocket_version;'
                ]
            );
            $blocks[] = strtr($template, [
                '@STATE@/certs/@HOST@' => Ingress::certificates($supplier, $host),
                '@HOST@'               => $host,
                '@CONNECTION@'         => $connection,
                '@STATE@'              => $state,
                '@PORT@'               => (string) $port
            ]);
        }
        Native::require($blocks !== [], 'No registered/included actual-name leaves; generate them explicitly first');
        $file = $state.'/herd.conf';
        $header = "# Fight-only local ingress; owner: $supplier\n";
        $header .= "# Explicitly regenerate after leaf/name changes; never edit global Herd configuration.\n\n";
        Native::writePrivate($file, $header.implode("\n", $blocks));
        echo $file."\nRendered only. Inspect conflicts, install the owned include, full-test Herd, then reload.\n";
    }

    /**
     * Verifies the currently rendered origins with the default HTTPS trust store
     */
    private static function status(string $supplier): void
    {
        Ingress::ready($supplier);
        $config = Ingress::compose($supplier, ['exec', '-T', 'nginx', 'nginx', '-T']);
        preg_match_all('/^    server_name ([a-z0-9.-]+);$/m', $config, $matches);
        $hosts = array_values(array_unique($matches[1]));
        sort($hosts);
        $preview = [];
        $ids = Native::lines(Native::text(['docker', 'ps', '-q', '--filter',
            'label=com.docker.compose.project', '--filter', 'network='.Ingress::PROJECT], $supplier));
        foreach ($ids === [] ? [] : Native::query(['docker', 'inspect', ...$ids], $supplier) as $item) {
            $service = $item['Config']['Labels']['com.docker.compose.service'] ?? '';
            if (!preg_match('/^fight-https-preview(?:-|$)/D', $service)) {
                continue;
            }
            foreach ($item['Config']['Env'] ?? [] as $value) {
                if (str_starts_with($value, 'VIRTUAL_HOST=')) {
                    $preview[substr($value, strlen('VIRTUAL_HOST='))] = true;
                }
            }
        }
        $applications = $inboxes = $tools = [];
        $toolNames = DomainTool::inventory(DomainBinding::inventory($supplier)['projects']);
        foreach ($hosts as $host) {
            $tool = isset($toolNames[$host]);
            Ingress::live($supplier, $host, preview: $tool || isset($preview[$host]), retry: false);
            if ($tool) {
                $tools[] = 'https://'.$host;
            } elseif (DomainBinding::mailNamespace($host) === null) {
                $applications[] = 'https://'.$host;
            } else {
                $inboxes[] = 'https://'.$host;
            }
        }
        echo Native::json([
            'services_ready'                => true,
            'verified_application_origins'  => $applications,
            'verified_mailpit_origins'      => $inboxes,
            'verified_browser_tool_origins' => $tools,
            'trust_client'                  => 'curl default store',
            'config'                        => Ingress::state($supplier).'/compose.json'
        ])."\n";
    }

    /**
     * Lists exact names of existing registered checkouts with their legacy fallbacks
     *
     * @return list<string>
     */
    private static function hosts(string $supplier, string $root): array
    {
        $hosts = [];
        foreach (Native::registrations($root) as $entry) {
            $path = $entry['path'];
            if (!is_dir($path)) {
                continue;
            }
            $target = IngressClient::target($root, $path === $root ? null : $path);
            $binding = DomainBinding::current($target, $supplier);
            $bound = $binding['host'] ?? null;
            array_push($hosts, ...array_values($binding['named_apps'] ?? []));
            if (($binding['mailpit'] ?? false) === $target->project && $bound !== null) {
                $inbox = DomainBinding::mailHost($bound);
                Native::require($inbox !== null, 'Invalid derived Mailpit inbox name');
                $hosts[] = $inbox;
            }
            foreach ($binding === null ? [] : DomainTool::routes($binding) as $tool => $project) {
                if ($project === $target->project) {
                    $hosts[] = $tool;
                }
            }
            if ($bound !== null || $target->isolated || $root === $supplier) {
                $hosts[] = $bound ?? $target->project.'.localhost';
            }
        }

        return $hosts;
    }

    /**
     * Reads a supplier-owned template from the implementation checkout
     */
    private static function source(string $name): string
    {
        return Native::read(dirname(__DIR__, 2).'/etc/docker/ingress/'.$name);
    }
}
