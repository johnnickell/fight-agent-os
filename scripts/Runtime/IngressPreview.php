<?php

declare(strict_types=1);

namespace Fight\Runtime;

use Fight\Tooling\IngressSupplier;
use RuntimeException;
use Throwable;

/**
 * Class IngressPreview
 *
 * Adds a TLS gateway to one selected consumer's existing Compose project
 */
final class IngressPreview
{
    private const string GATEWAY = 'fight-https-preview';
    private const string RELAY = 'fight-preview-relay';
    private const string APP_SUFFIX = '-app';
    private const string INGRESS_NETWORK = 'fight-ingress';

    /**
     * Qualifies the private backend and runs the exact-name preview
     */
    public static function up(string $supplier, string $root, ?string $selector, ?string $expectedBinding): void
    {
        $target = IngressClient::target($root, $selector, preview: true);
        foreach (self::start($supplier, $target, $expectedBinding) as $url) {
            echo 'Project preview ready: '.$url."\n";
        }
    }

    /**
     * Starts the preview against the selected Compose command and reports verified URLs
     *
     * @phpstan-param list<string>|null $command
     * @phpstan-param array<string,string>|null $environment
     * @phpstan-param array<string,mixed>|null $selectedBinding
     * @return list<string>
     */
    public static function start(
        string $supplier,
        Installation $target,
        ?string $expectedBinding,
        ?array $command = null,
        ?array $environment = null,
        ?array $selectedBinding = null
    ): array {
        $urls = [];
        $project = $target->project;
        $profile = IngressClient::profile($target->checkout);
        $website = self::backend($profile['https_preview'] ?? null);
        $recovery = '; run local-domain ensure again for the selected checkout';
        try {
            $binding = DomainBinding::current($target, $supplier);
        } catch (RuntimeException $error) {
            if ($expectedBinding === null) {
                throw $error;
            }
            throw new RuntimeException($error->getMessage().$recovery, previous: $error);
        }
        // Compare only with a validated row for this checkout, never use caller input as an origin.
        $matches = $binding !== null && $expectedBinding === $binding['id'].':'.$binding['host'];
        Native::require($expectedBinding === null || $matches, 'Enrolled preview binding mismatch'.$recovery);
        Native::require($selectedBinding === null || (
            ($binding['instance'] ?? null) === $selectedBinding['instance']
            && ($binding['named_app'] ?? null) === $selectedBinding['named_app']
        ), 'Selected HTTPS binding changed before preview'.$recovery);
        Native::require($target->isolated || $binding !== null, 'Enroll the primary domain before preview');
        $host = $binding['host'] ?? $project.'.localhost';
        $routes = [$host => [$website, '']];
        $named = $binding['named_app'] ?? null;
        if ($named !== null) {
            $declaration = $profile['https_named_app'] ?? null;
            Native::require(
                is_array($declaration) && ($declaration['slug'] ?? null) === $named['slug'],
                'Declare the assigned named app in the selected checkout'
            );
            $backend = self::backend($declaration);
            Native::require($backend[0] !== $website[0], 'Named app requires its own Compose backend service');
            $routes[$named['host']] = [$backend, self::APP_SUFFIX];
        }
        foreach ($routes as $name => [[$service, $network, $port, $publishIdentity], $suffix]) {
            $identity = $publishIdentity && $selectedBinding !== null ? self::identityFile(
                $target,
                $suffix === '' ? 'primary' : 'named'
            ) : null;
            try {
                IngressSupplier::https(
                    static fn () => Ingress::ready($supplier),
                    static fn (): string => Ingress::checkLeaf($supplier, $name),
                    static fn (string $leaf) => self::deploy(
                        $target,
                        $service,
                        $network,
                        $port,
                        $name,
                        $binding['id'] ?? '',
                        $leaf,
                        $suffix,
                        $command,
                        $environment,
                        $identity
                    ),
                    static fn () => Ingress::live($supplier, $name, preview: true)
                );
            } catch (Throwable $error) {
                if ($identity !== null) {
                    self::removeIdentity($identity);
                }
                throw $error;
            }
            $urls[] = 'https://'.$name;
        }

        return $urls;
    }

    /**
     * Reads the Compose backend and relay identity opt-in from the checkout profile
     *
     * @return array{string,string,int,bool}
     */
    public static function backend(mixed $profile): array
    {
        Native::require(is_array($profile), 'Missing project preview profile');
        $service = $profile['service'] ?? null;
        $network = $profile['network'] ?? null;
        $port = $profile['port'] ?? null;
        $identity = array_key_exists('relay_identity', $profile) ? $profile['relay_identity'] : false;
        Native::require(is_string($service) && preg_match('/^[a-z0-9][a-z0-9-]*$/D', $service) === 1
            && is_string($network) && preg_match('/^[a-z0-9][a-z0-9-]*$/D', $network) === 1
            && is_int($port) && $port >= 1 && $port <= 65535, 'Invalid project preview profile');
        Native::require(is_bool($identity), 'relay_identity must be true or false');

        return [$service, $network, $port, $identity];
    }

    /**
     * Clears previous relay identities before managed startup or shutdown
     */
    public static function clearIdentities(Installation $target): void
    {
        foreach (['primary', 'named'] as $route) {
            self::removeIdentity(self::identityFile($target, $route));
        }
    }

    /**
     * Creates the directory an opted-in backend mounts before the relay exists
     *
     * @phpstan-param array<string,mixed> $profile
     */
    public static function prepareIdentityMounts(Installation $target, array $profile): void
    {
        foreach (['primary' => 'https_preview', 'named' => 'https_named_app'] as $route => $key) {
            $declaration = $profile[$key] ?? null;
            if (!is_array($declaration) || !array_key_exists('relay_identity', $declaration)) {
                continue;
            }
            [, , , $enabled] = self::backend($declaration);
            if ($enabled) {
                $directory = dirname(self::identityFile($target, $route));
                WorktreeLayout::check($directory);
                Native::mkdir($directory);
                Native::require(chmod($directory, 0755), 'Cannot make relay identity directory readable');
            }
        }
    }

    /**
     * Returns the path to one route's relay identity record
     */
    private static function identityFile(Installation $target, string $route): string
    {
        return $target->outputPath($target->checkout.'/var').'/preview-identity/'.$route.'/relay.json';
    }

    /**
     * Removes only the selected identity, not its mounted directory
     */
    private static function removeIdentity(string $file): void
    {
        if (Native::exists($file)) {
            WorktreeLayout::check(dirname($file));
            Native::require(!is_link($file) && is_file($file) && unlink($file), 'Cannot remove relay identity: '.$file);
        }
    }

    /**
     * Applies the project's approved preview gateway and isolated backend relay
     *
     * @phpstan-param list<string>|null $command
     * @phpstan-param array<string,string>|null $environment
     */
    private static function deploy(
        Installation $target,
        string $service,
        string $network,
        int $port,
        string $host,
        string $bindingId,
        string $certificateDirectory,
        string $suffix,
        ?array $command,
        ?array $environment,
        ?string $identity
    ): void {
        $checkout = $target->checkout;
        $project = $target->project;
        $runtime = $checkout.'/bin/runtime';
        $docker = ['docker'];
        $managed = $command !== null;
        if ($command === null) {
            Native::require(
                is_file($runtime) && !is_link($runtime),
                'Selected checkout has no regular runtime wrapper'
            );
            $docker = [$runtime, 'docker'];
            $command = [...$docker, ...($target->isolated ? ['--worktree', $checkout] : []), 'compose'];
        }
        // Include inactive services: Compose can merge their keys before applying profiles.
        $model = Native::query([...$command, '--profile', '*', 'config', '--format=json'], $checkout, $environment);
        $services = $model['services'] ?? [];
        foreach ([self::GATEWAY, self::RELAY, self::GATEWAY.self::APP_SUFFIX, self::RELAY.self::APP_SUFFIX] as $key) {
            Native::require(!array_key_exists($key, $services), 'Preview service key is already in use: '.$key);
        }
        Native::require(
            !array_key_exists(self::INGRESS_NETWORK, $model['networks'] ?? []),
            'Preview network key is already in use: '.self::INGRESS_NETWORK
        );
        $backend = $services[$service] ?? [];
        $privateNetwork = $project.'_'.$network;
        Native::require(
            ($backend['labels']['io.fight.checkout'] ?? ($managed ? $checkout : null)) === $checkout
            && array_key_exists($network, $backend['networks'] ?? [])
            && ($model['networks'][$network]['name'] ?? null) === $privateNetwork
            && strlen($privateNetwork) <= 63
            && !($model['networks'][$network]['external'] ?? false)
            && (in_array($port, array_column($backend['ports'] ?? [], 'target'), true)
                || in_array((string) $port, $backend['expose'] ?? [], true)),
            'Preview profile must select the checkout-owned HTTP service, private network and port'
        );
        $ids = Native::lines(Native::run(
            [...$command, 'ps', '--status', 'running', '--quiet', $service],
            $checkout,
            $environment,
            capture: true
        ));
        Native::require($ids !== [], 'Start the selected checkout before preview');
        Native::require(count($ids) === 1, 'Preview requires exactly one running container for the selected service');
        [$container] = Native::query([...$docker, 'inspect', '--type', 'container', $ids[0]], $checkout);
        $labels = $container['Config']['Labels'] ?? [];
        $endpoint = $container['NetworkSettings']['Networks'][$privateNetwork] ?? [];
        $id = $container['Id'] ?? '';
        Native::require(
            is_string($id) && preg_match('/^[a-f0-9]{64}$/D', $id) === 1,
            'Invalid preview backend identity'
        );
        $backendName = substr($id, 0, 12);
        [$bridge] = Native::query([...$docker, 'network', 'inspect', $privateNetwork], $checkout);
        Native::require(
            ($container['State']['Running'] ?? false) === true
            && ($labels['io.fight.checkout'] ?? ($managed ? $checkout : null)) === $checkout
            && (!$managed || ($labels['com.docker.compose.project.working_dir'] ?? null) === $checkout)
            && ($labels['com.docker.compose.project'] ?? null) === $project
            && ($labels['com.docker.compose.service'] ?? null) === $service
            && !empty($endpoint['IPAddress'])
            && in_array($backendName, $endpoint['DNSNames'] ?? [], true)
            && ($endpoint['NetworkID'] ?? '') === ($bridge['Id'] ?? null)
            && ($bridge['Name'] ?? null) === $privateNetwork
            && ($bridge['Driver'] ?? null) === 'bridge'
            && ($bridge['Scope'] ?? null) === 'local'
            && ($bridge['Labels']['com.docker.compose.project'] ?? null) === $project
            && ($bridge['Labels']['com.docker.compose.network'] ?? null) === $network,
            'Preview backend requires a checkout-owned Compose bridge and Docker endpoint identity'
        );
        $state = $target->isolated ? $target->state() : $checkout.'/var/worktrees/'.$project;
        Native::require(is_dir($state) && Native::canonical($state) === $state, 'Missing or aliased consumer state');
        $gateway = $state.'/ingress-preview'.$suffix;
        $gatewayService = self::GATEWAY.$suffix;
        $relayService = self::RELAY.$suffix;
        $config = $gateway.'/config';
        $socket = $gateway.'/socket';
        Native::require(
            Native::canonical($config) === $config && Native::canonical($socket) === $socket,
            'Aliased preview gateway configuration or socket directory'
        );
        Native::mkdir($socket);
        Native::require(
            fileowner($socket) === posix_getuid() && (fileperms($socket) & 0077) === 0,
            'Preview socket directory must be private to the runtime owner'
        );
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
                        proxy_pass http://unix:/run/fight-preview/backend.sock;
                        proxy_set_header Host $http_host;
                    }
                }
            }
            NGINX, ['@HOST@' => $host])."\n");
        // Resolve the backend only inside the checkout bridge; the shared gateway has no backend DNS path.
        Native::writePrivate($config.'/relay.conf', strtr(<<<'NGINX'
            pid /tmp/nginx.pid;
            error_log stderr;
            events {}
            stream {
                server {
                    listen unix:/run/fight-preview/backend.sock;
                    resolver 127.0.0.11 valid=1s ipv6=off;
                    resolver_timeout 2s;
                    proxy_connect_timeout 5s;
                    proxy_next_upstream off;
                    set $backend @BACKEND@:@PORT@;
                    proxy_pass $backend;
                }
            }
            NGINX, ['@BACKEND@' => $backendName, '@PORT@' => (string) $port])."\n");
        $overlay = $gateway.'/compose.json';
        $common = [
            'restart'      => 'unless-stopped',
            'image'        => Ingress::NGINX,
            'user'         => posix_getuid().':'.posix_getgid(),
            'read_only'    => true,
            'tmpfs'        => ['/tmp:rw,nosuid,noexec,size=32m'],
            'cap_drop'     => ['ALL'],
            'security_opt' => ['no-new-privileges:true'],
            'mem_limit'    => '128m',
            'cpus'         => 0.5,
            'pids_limit'   => 64,
            'labels'       => ['io.fight.checkout' => $checkout]
        ];
        $relayCommand = <<<'SH'
            rm -f /run/fight-preview/backend.sock
            exec nginx -c /etc/fight-preview/relay.conf -g 'daemon off;'
            SH;
        Native::writePrivate($overlay, Native::json([
            'services' => [
                $gatewayService => $common + [
                    'entrypoint'  => ['nginx'],
                    'command'     => ['-c', '/etc/fight-preview/nginx.conf', '-g', 'daemon off;'],
                    'environment' => [
                        'FIGHT_LOCAL_INGRESS'  => '1',
                        'FIGHT_LOCAL_CHECKOUT' => $bindingId,
                        'VIRTUAL_HOST'         => $host,
                        'VIRTUAL_PROTO'        => 'https',
                        'VIRTUAL_PORT'         => '8443'
                    ],
                    'networks'    => [self::INGRESS_NETWORK],
                    'volumes'     => [
                        Ingress::mount($config, '/etc/fight-preview'),
                        Ingress::mount($certificateDirectory, '/etc/nginx/certs'),
                        Ingress::mount($socket, '/run/fight-preview')
                    ]
                ],
                $relayService   => $common + [
                    'entrypoint' => ['sh', '-ec'],
                    'command'    => [$relayCommand],
                    'networks'   => [$network],
                    // The only external DNS target is this relay's loopback, with no listener on port 53.
                    'dns'        => ['127.0.0.1'],
                    'volumes'    => [
                        Ingress::mount($config, '/etc/fight-preview'),
                        Ingress::mount($socket, '/run/fight-preview', readOnly: false)
                    ]
                ]
            ],
            'networks' => [self::INGRESS_NETWORK => ['external' => true, 'name' => Ingress::PROJECT]]
        ], JSON_PRETTY_PRINT)."\n");
        $preview = [...$command, '--file', $overlay];
        $effective = Native::query([...$preview, 'config', '--format=json'], $checkout, $environment);
        self::checkIngressNetwork($effective['networks'][self::INGRESS_NETWORK] ?? []);
        $private = $effective['networks'][$network] ?? [];
        Native::require(
            array_keys($effective['services'][$gatewayService]['networks'] ?? []) === [self::INGRESS_NETWORK]
            && array_keys($effective['services'][$relayService]['networks'] ?? []) === [$network]
            && ($private['name'] ?? null) === $privateNetwork
            && ($private['external'] ?? false) === false,
            'Preview requires the gateway on shared ingress and the relay on the selected private bridge only'
        );
        $up = [...$preview, 'up', '--detach', '--no-deps', '--force-recreate'];
        if ($identity === null) {
            Native::run([...$up, $relayService, $gatewayService], $checkout, $environment);

            return;
        }
        // Keep the old gateway off the replacement relay until the backend can read the new identity.
        Native::run([...$preview, 'stop', $gatewayService], $checkout, $environment);
        Native::run([...$up, $relayService], $checkout, $environment);
        $relayIds = Native::lines(Native::run(
            [...$preview, 'ps', '--status', 'running', '--quiet', $relayService],
            $checkout,
            $environment,
            capture: true
        ));
        Native::require(count($relayIds) === 1, 'Preview requires exactly one running relay');
        [$relay] = Native::query([...$docker, 'inspect', '--type', 'container', $relayIds[0]], $checkout);
        $relayNetworks = $relay['NetworkSettings']['Networks'] ?? [];
        $relayEndpoint = $relayNetworks[$privateNetwork] ?? [];
        $relayIp = $relayEndpoint['IPAddress'] ?? '';
        $relayId = $relay['Id'] ?? '';
        $relayLabels = $relay['Config']['Labels'] ?? [];
        // Docker exposes the short container ID as a DNS name on this bridge; recreation cannot reuse it.
        $relayAlias = substr($relayId, 0, 12);
        Native::require(
            ($relay['State']['Running'] ?? false) === true
            && ($relayLabels['io.fight.checkout'] ?? null) === $checkout
            && ($relayLabels['com.docker.compose.project'] ?? null) === $project
            && ($relayLabels['com.docker.compose.service'] ?? null) === $relayService
            && array_keys($relayNetworks) === [$privateNetwork]
            && ($relayEndpoint['NetworkID'] ?? null) === $bridge['Id']
            && filter_var($relayIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
            && preg_match('/^[a-f0-9]{64}$/D', $relayId) === 1
            && in_array($relayAlias, $relayEndpoint['DNSNames'] ?? [], true),
            'Preview relay requires an IPv4 address and an instance DNS name on the selected private bridge'
        );
        WorktreeLayout::check(dirname($identity));
        Native::writePrivate($identity, Native::json([
            'host'      => $host,
            'relay_ip'  => $relayIp,
            'relay_dns' => $relayAlias
        ])."\n");
        Native::require(chmod($identity, 0444), 'Cannot make relay identity readable');
        Native::run([...$up, $gatewayService], $checkout, $environment);
    }

    /**
     * Rejects any extra settings in the effective shared ingress network
     *
     * @param array<mixed> $network
     */
    private static function checkIngressNetwork(array $network): void
    {
        // Compose can prune unused declarations from the base model and merge them back into the overlay.
        $network += ['ipam' => []];
        ksort($network);
        Native::require(
            $network === ['external' => true, 'ipam' => [], 'name' => Ingress::PROJECT],
            'Preview requires the unmodified external '.Ingress::PROJECT.' network'
        );
    }
}
