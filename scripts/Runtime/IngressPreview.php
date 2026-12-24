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
        Native::require(
            $selectedBinding === null || DomainBinding::lookup(
                $supplier,
                $target,
                null,
                includeInstance: true
            )['binding'] === $selectedBinding,
            'Selected HTTPS binding changed before preview'.$recovery
        );
        Native::require($target->isolated || $binding !== null, 'Enroll the primary domain before preview');
        $routes = self::routes($profile, $selectedBinding ?? [
            'host' => $binding['host'] ?? $project.'.localhost', 'named_apps' => $binding['named_apps'] ?? []
        ]);
        foreach ($routes as $suffix => [$name, [$service, $network, $port], $tool, $publishIdentity]) {
            $identity = $publishIdentity && $selectedBinding !== null ? self::identityFile($target, $suffix) : null;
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
                        $tool,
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
     * Matches declared backends to the exact app assignments and granted tool hosts
     *
     * @phpstan-param array<string,mixed> $profile
     * @phpstan-param array<string,mixed> $binding
     * @return array<string,array{string,array{string,string,int},string|null,bool}>
     */
    public static function routes(array $profile, array $binding): array
    {
        $website = $profile['https_preview'] ?? null;
        $backend = self::backend($website);
        $routes = ['' => [$binding['host'], $backend, null, self::identityEnabled($website)]];
        $backends = [$backend[0] => true];
        $appHosts = $binding['named_apps'];
        foreach (self::namedDeclarations($profile) as $declaration) {
            $slug = is_array($declaration) ? ($declaration['slug'] ?? null) : null;
            Native::require(is_string($slug) && isset($appHosts[$slug]), 'Named HTTPS declaration is not assigned');
            $backend = self::backend($declaration);
            Native::require(!isset($backends[$backend[0]]), 'Each app requires its own Compose backend service');
            $backends[$backend[0]] = true;
            $routes[self::appSuffix($slug)] = [$appHosts[$slug], $backend, null, self::identityEnabled($declaration)];
            unset($appHosts[$slug]);
        }
        Native::require($appHosts === [], 'Declare each assigned named app in the selected checkout');
        $grants = array_column($binding['tools'] ?? [], 'host', 'name');
        $grants['mailpit'] = $binding['mailpit'] ?? null;
        $endpoints = [];
        foreach (self::toolBackends($profile) as $name => $backend) {
            $endpoint = implode(':', $backend);
            Native::require(
                !isset($backends[$backend[0]]) && !isset($endpoints[$endpoint]),
                'HTTPS tools require distinct private endpoints, separate from app services'
            );
            $endpoints[$endpoint] = true;
            if (isset($grants[$name])) {
                $routes['-tool-'.$name] = [$grants[$name], $backend, $name, false];
            }
        }

        return $routes;
    }

    /**
     * Reads managed tool endpoints independently of checkout grants
     *
     * @phpstan-param array<string,mixed> $profile
     * @return array<string,array{string,string,int}>
     */
    public static function toolBackends(array $profile): array
    {
        $tools = $profile['https_tools'] ?? [];
        Native::require(is_array($tools), 'Invalid HTTPS tool declarations');
        // A legacy list declares names for a project-owned gateway, not managed endpoints.
        $backends = [];
        foreach (array_is_list($tools) ? [] : $tools as $name => $declaration) {
            Native::require(
                is_string($name) && ($name === 'mailpit' || DomainTool::validName($name)),
                'Invalid HTTPS tool name'
            );
            $backends[$name] = self::backend($declaration);
        }

        return $backends;
    }

    /**
     * Lists the saved overlays for the selected checkout, including the legacy single app
     *
     * @return array<string,string>
     */
    public static function overlays(string $state): array
    {
        $files = [];
        if (!is_dir($state)) {
            return $files;
        }
        $entries = scandir($state);
        Native::require($entries !== false, 'Cannot inspect the selected preview directory');
        foreach ($entries as $directory) {
            $path = $state.'/'.$directory.'/compose.json';
            if (
                preg_match('/^ingress-preview((?:-app|-(?:app|tool)-[a-z0-9-]+)?)$/D', $directory, $match)
                && Native::exists($path)
            ) {
                Native::require(is_file($path) && realpath($path) === $path, 'Aliased Compose file: '.$path);
                $files[$match[1]] = $path;
            }
        }

        return $files;
    }

    /**
     * Checks that a project does not claim names reserved for its generated overlays
     *
     * @phpstan-param array<string,mixed> $model
     */
    public static function checkModel(array $model): void
    {
        foreach (array_keys($model['services'] ?? []) as $key) {
            Native::require(
                !preg_match('/^(?:fight-https-preview|fight-preview-relay)(?:-|$)/D', (string) $key),
                'Preview service key is already in use: '.$key
            );
        }
        Native::require(
            !array_key_exists(self::INGRESS_NETWORK, $model['networks'] ?? []),
            'Preview network key is already in use: '.self::INGRESS_NETWORK
        );
    }

    /**
     * Removes obsolete gateways and relays on the exact selected Compose project
     *
     * @phpstan-param list<string> $command
     * @phpstan-param array<string,string> $environment
     * @phpstan-param array<string,mixed> $routes
     */
    public static function withdraw(
        Installation $target,
        string $state,
        array $command,
        array $environment,
        array $routes
    ): void {
        foreach (array_diff_key(self::overlays($state), $routes) as $suffix => $overlay) {
            self::removeOverlay($target->checkout, $command, $environment, $suffix, $overlay);
        }
    }

    /**
     * Reads a Compose service, private network and port from the checkout profile
     *
     * @return array{string,string,int}
     */
    public static function backend(mixed $profile): array
    {
        Native::require(is_array($profile), 'Missing project preview profile');
        $service = $profile['service'] ?? null;
        $network = $profile['network'] ?? null;
        $port = $profile['port'] ?? null;
        Native::require(is_string($service) && preg_match('/^[a-z0-9][a-z0-9-]*$/D', $service) === 1
            && is_string($network) && preg_match('/^[a-z0-9][a-z0-9-]*$/D', $network) === 1
            && is_int($port) && $port >= 1 && $port <= 65535, 'Invalid project preview profile');

        return [$service, $network, $port];
    }

    /**
     * Clears saved app records even when declarations change or the binding is missing
     */
    public static function clearIdentities(Installation $target): void
    {
        $directory = self::identityDirectory($target);
        if (!Native::exists($directory)) {
            return;
        }
        WorktreeLayout::check($directory);
        $entries = scandir($directory);
        Native::require($entries !== false, 'Cannot inspect the selected relay identity directory');
        foreach ($entries as $entry) {
            if ($entry === 'primary' || (str_starts_with($entry, 'app-') && self::identitySlug(substr($entry, 4)))) {
                self::removeIdentity($directory.'/'.$entry.'/relay.json');
            }
        }
    }

    /**
     * Creates the directories opted-in backends mount before any relay exists
     *
     * @phpstan-param array<string,mixed> $profile
     */
    public static function prepareIdentityMounts(Installation $target, array $profile): void
    {
        foreach ([$profile['https_preview'] ?? null, ...self::namedDeclarations($profile)] as $index => $declaration) {
            if (!is_array($declaration) || !self::identityEnabled($declaration)) {
                continue;
            }
            self::backend($declaration);
            $suffix = $index === 0 ? '' : self::appSuffix($declaration['slug'] ?? null);
            $directory = dirname(self::identityFile($target, $suffix));
            WorktreeLayout::check($directory);
            Native::mkdir($directory);
            Native::require(chmod($directory, 0755), 'Cannot make relay identity directory readable');
        }
    }

    /**
     * Reads named app declarations in either supported form
     *
     * @phpstan-param array<string,mixed> $profile
     * @return list<mixed>
     */
    private static function namedDeclarations(array $profile): array
    {
        $named = $profile['https_named_apps'] ?? [];
        if (array_key_exists('https_named_app', $profile)) {
            Native::require(!array_key_exists('https_named_apps', $profile), 'Declare named apps only once');
            $named = [$profile['https_named_app']];
        }
        Native::require(is_array($named) && array_is_list($named), 'Declare named apps as a list');

        return $named;
    }

    /**
     * Reads the optional relay identity flag from an app declaration
     */
    private static function identityEnabled(mixed $declaration): bool
    {
        $identity = false;
        if (is_array($declaration) && array_key_exists('relay_identity', $declaration)) {
            $identity = $declaration['relay_identity'];
        }
        Native::require(is_bool($identity), 'relay_identity must be true or false');

        return $identity;
    }

    /**
     * Returns the shared Compose route suffix for a named app
     */
    private static function appSuffix(mixed $slug): string
    {
        Native::require(is_string($slug) && self::identitySlug($slug), 'Invalid named app slug');

        return '-app-'.$slug;
    }

    /**
     * Checks that the app slug fits a single identity path component
     */
    private static function identitySlug(string $slug): bool
    {
        return preg_match('/^[a-z0-9](?:[a-z0-9-]{0,39}[a-z0-9])?$/D', $slug) === 1;
    }

    /**
     * Returns the selected checkout's relay identity directory
     */
    private static function identityDirectory(Installation $target): string
    {
        return $target->outputPath($target->checkout.'/var').'/preview-identity';
    }

    /**
     * Returns the record path for the primary or a slug-keyed app route
     */
    private static function identityFile(Installation $target, string $suffix): string
    {
        return self::identityDirectory($target).'/'.($suffix === '' ? 'primary' : substr($suffix, 1)).'/relay.json';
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
        ?string $tool,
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
        self::checkModel($model);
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
        Native::require($tool === null || empty($backend['ports']), 'HTTPS tool backends must not publish host ports');
        $ids = Native::lines(Native::run(
            [...$command, 'ps', '--status', 'running', '--quiet', $service],
            $checkout,
            $environment,
            capture: true
        ));
        Native::require($ids !== [], 'Start the selected checkout before preview');
        Native::require(count($ids) === 1, 'Preview requires exactly one running container for the selected service');
        [$container] = Native::query([...$docker, 'inspect', '--type', 'container', $ids[0]], $checkout);
        Native::require(
            $tool === null || empty($container['HostConfig']['PortBindings']),
            'Running HTTPS tool backend must not publish host ports'
        );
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
        $toolHeaders = '';
        $toolOrigin = '';
        if ($tool !== null) {
            Native::writePrivate($config.'/proxy-headers.inc', Native::read(
                dirname(__DIR__, 2).'/etc/docker/ingress/proxy-headers.conf'
            ));
            $toolOrigin = <<<NGINX
                set \$tool_origin \$http_origin;
                if (\$http_origin = "") { set \$tool_origin "https://$host"; }
                if (\$tool_origin != "https://$host") { return 403; }
                NGINX;
            $toolHeaders = <<<'NGINX'
                include /etc/fight-preview/proxy-headers.inc;
                proxy_redirect off;
                proxy_next_upstream off;
                NGINX;
            if ($tool === 'mailpit') {
                $toolHeaders .= <<<'NGINX'
                     proxy_http_version 1.1;
                     proxy_set_header Upgrade $http_upgrade;
                     proxy_set_header Connection "upgrade";
                     proxy_set_header Sec-WebSocket-Key $http_sec_websocket_key;
                     proxy_set_header Sec-WebSocket-Version $http_sec_websocket_version;
                    NGINX;
            }
        }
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
                    if ($request !~ "^[^ ]+ /") { return 421; }
                    @TOOL_ORIGIN@
                    location / {
                        proxy_pass http://unix:/run/fight-preview/backend.sock;
                        proxy_set_header Host $http_host;
                        @TOOL_HEADERS@
                    }
                }
            }
            NGINX, ['@HOST@' => $host, '@TOOL_ORIGIN@' => $toolOrigin, '@TOOL_HEADERS@' => $toolHeaders])."\n");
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
        $offer = match ($tool) {
            null     => [],
            'mailpit' => ['FIGHT_MAILPIT_CHECKOUT' => $bindingId],
            default  => ['FIGHT_LOCAL_TOOLS' => $tool]
        };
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
                        'VIRTUAL_PORT'         => '8443',
                        ...$offer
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
        if (!$managed && str_starts_with($suffix, '-app-')) {
            $legacy = self::overlays($state)['-app'] ?? null;
            if ($legacy !== null) {
                // The supplier rejects duplicate claims for a hostname.
                self::removeOverlay($checkout, $command, $environment, '-app', $legacy);
            }
        }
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
     * Removes one generated pair before forgetting its overlay
     *
     * @phpstan-param list<string> $command
     * @phpstan-param array<string,string>|null $environment
     */
    private static function removeOverlay(
        string $checkout,
        array $command,
        ?array $environment,
        string $suffix,
        string $overlay
    ): void {
        Native::run([...$command, '--file', $overlay, 'rm', '--stop', '--force',
            self::GATEWAY.$suffix, self::RELAY.$suffix], $checkout, $environment);
        Native::require(unlink($overlay), 'Cannot remove withdrawn preview overlay');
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
