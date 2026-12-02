<?php

declare(strict_types=1);

namespace Fight\Runtime;

/**
 * Class IngressPreview
 *
 * Adds a TLS gateway to one selected consumer's existing Compose project
 */
final class IngressPreview
{
    /**
     * Qualifies the private backend and runs the exact-name preview
     */
    public static function up(string $supplier, string $root, ?string $selector): void
    {
        $target = IngressClient::target($root, $selector, preview: true);
        $checkout = $target->checkout;
        $project = $target->project;
        $profile = IngressClient::profile($checkout)['https_preview'] ?? [];
        $service = $profile['service'] ?? null;
        $network = $profile['network'] ?? null;
        $port = $profile['port'] ?? null;
        Native::require(is_string($service) && preg_match('/^[a-z0-9][a-z0-9-]*$/D', $service) === 1
            && is_string($network) && preg_match('/^[a-z0-9][a-z0-9-]*$/D', $network) === 1
            && is_int($port) && $port >= 1 && $port <= 65535, 'Invalid project preview profile');
        $binding = DomainBinding::current($target, $supplier);
        Native::require($target->isolated || $binding !== null, 'Enroll the primary domain before preview');
        $host = $binding['host'] ?? $project.'.localhost';
        Ingress::ready($supplier);
        $certs = Ingress::checkLeaf($supplier, $host);
        $runtime = $checkout.'/bin/runtime';
        Native::require(is_file($runtime) && !is_link($runtime), 'Selected checkout has no regular runtime wrapper');
        $command = [$runtime, 'docker', ...($target->isolated ? ['--worktree', $checkout] : []), 'compose'];
        $model = Native::query([...$command, 'config', '--format=json'], $checkout);
        $backend = $model['services'][$service] ?? [];
        Native::require(
            ($backend['labels']['io.fight.checkout'] ?? null) === $checkout
            && array_key_exists($network, $backend['networks'] ?? [])
            && ($model['networks'][$network]['name'] ?? null) === $project.'_'.$network
            && in_array($port, array_column($backend['ports'] ?? [], 'target'), true),
            'Preview profile must select the checkout-owned HTTP service, private network and port'
        );
        Native::require(in_array($service, Native::lines(Native::text([
            ...$command, 'ps', '--status', 'running', '--services'
        ], $checkout)), true), 'Start the selected checkout with its repository bin/up before preview');
        $state = $root.'/var/worktrees/'.$project;
        Native::require(is_dir($state) && Native::canonical($state) === $state, 'Missing or aliased consumer state');
        $gateway = $state.'/ingress-preview';
        $config = $gateway.'/config';
        Native::require(Native::canonical($config) === $config, 'Aliased preview gateway configuration');
        Native::writePrivate($config.'/nginx.conf', strtr(<<<'NGINX'
            pid /tmp/nginx.pid;
            error_log stderr;
            events {}
            http {
                access_log off;
                client_body_temp_path /tmp/client;
                proxy_temp_path /tmp/proxy;
                fastcgi_temp_path /tmp/fastcgi;
                uwsgi_temp_path /tmp/uwsgi;
                scgi_temp_path /tmp/scgi;
                server {
                    listen 8443 ssl;
                    server_name @HOST@;
                    ssl_certificate /etc/nginx/certs/localhost.pem;
                    ssl_certificate_key /etc/nginx/certs/localhost-key.pem;
                    if ($http_host != "@HOST@") { return 421; }
                    if ($ssl_server_name != "@HOST@") { return 421; }
                    location / {
                        resolver 127.0.0.11 valid=5s ipv6=off;
                        set $backend http://@SERVICE@:@PORT@;
                        proxy_pass $backend;
                        proxy_set_header Host $http_host;
                    }
                }
            }
            NGINX, ['@HOST@' => $host, '@SERVICE@' => $service, '@PORT@' => (string) $port])."\n");
        $overlay = $gateway.'/compose.json';
        Native::writePrivate($overlay, Native::json([
            'services' => ['fight-https-preview' => [
                'restart'      => 'unless-stopped',
                'image'        => Ingress::NGINX,
                'user'         => posix_getuid().':'.posix_getgid(),
                'entrypoint'   => ['nginx'],
                'command'      => ['-c', '/etc/fight-preview/nginx.conf', '-g', 'daemon off;'],
                'read_only'    => true,
                'tmpfs'        => ['/tmp:rw,nosuid,noexec,size=32m'],
                'cap_drop'     => ['ALL'],
                'security_opt' => ['no-new-privileges:true'],
                'mem_limit'    => '128m',
                'cpus'         => 0.5,
                'pids_limit'   => 64,
                'labels'       => ['io.fight.checkout' => $checkout],
                'environment'  => [
                    'FIGHT_LOCAL_INGRESS' => '1',
                    'VIRTUAL_HOST'        => $host,
                    'VIRTUAL_PROTO'       => 'https',
                    'VIRTUAL_PORT'        => '8443'
                ],
                'networks'     => [$network, 'fight-ingress'],
                'volumes'      => [
                    Ingress::mount($config, '/etc/fight-preview'),
                    Ingress::mount($certs, '/etc/nginx/certs')
                ]
            ]],
            'networks' => ['fight-ingress' => ['external' => true, 'name' => Ingress::PROJECT]]
        ], JSON_PRETTY_PRINT)."\n");
        Native::run([...$command, '--file', $overlay, 'up', '--detach', '--no-deps', '--force-recreate',
            'fight-https-preview'], $checkout);
        Ingress::live($supplier, $host, preview: true);
        echo 'Project preview ready: https://'.$host."\n";
    }
}
