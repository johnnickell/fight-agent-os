<?php

declare(strict_types=1);

namespace Fight\Runtime;

use RuntimeException;

/**
 * Class Ingress
 *
 * Qualifies the shared supplier and its explicit application integration
 */
final class Ingress
{
    public const PROJECT = 'fight-local-ingress';
    public const NGINX = 'nginx:1.30.7-alpine@sha256:bef154735288bc38d99fac41ae63730684bcc661503673a04a0f9bc526ba8598';

    private const OWNER = 'io.fight.ingress.owner';
    private const GENERATOR_DIGEST = 'dec247f03aedb22b968e5a1d092bef09d78b85998dc08706f723e4210d553e5d';
    private const GENERATOR = 'nginxproxy/docker-gen:0.15.0@sha256:'.self::GENERATOR_DIGEST;

    /**
     * Verifies a regular certificate/key pair without disclosing key material
     */
    public static function verifyKey(
        string $root,
        string $openssl,
        string $certificatePath,
        string $privateKeyPath
    ): void {
        foreach ([$certificatePath, $privateKeyPath] as $path) {
            Native::require(
                is_file($path) && !is_link($path) && filesize($path) > 0,
                'Missing regular TLS leaf/key files; prepare explicitly with ./bin/https setup'
            );
        }
        Native::text([$openssl, 'x509', '-in', $certificatePath, '-checkend', '86400', '-noout'], $root);
        $publicKey = Native::text([$openssl, 'x509', '-in', $certificatePath, '-pubkey', '-noout'], $root);
        $privateKeyPublicPart = Native::text([
                $openssl,
                'pkey',
                '-in',
                $privateKeyPath,
                '-passin',
                'pass:',
                '-pubout'
            ], $root);
        Native::require($publicKey === $privateKeyPublicPart, 'TLS leaf/key mismatch');
    }

    /**
     * Qualifies the exact name under the existing supplier CA
     */
    public static function certificates(string $main, string $host): string
    {
        $zone = DomainBinding::certificateNamespace($host);
        Native::require($zone !== null || preg_match(
            '/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.localhost$/D',
            $host
        ) === 1, 'Invalid local name');
        $state = self::state($main);
        $directory = $state.'/certs/'.($zone ?? $host);
        Native::require(Native::canonical($directory) === $directory, 'Aliased certificate directory refused');

        return $directory;
    }

    /**
     * Validates installed or staged TLS material against the shared CA and host
     */
    public static function checkLeaf(string $main, string $host, ?string $directory = null): string
    {
        $installed = self::certificates($main, $host);
        $directory ??= $installed;
        Native::require(
            Native::canonical($directory) === $directory && !is_link($directory),
            'Aliased certificate directory refused'
        );
        $zone = DomainBinding::certificateNamespace($host);
        $certificatePath = $directory.'/localhost.pem';
        $privateKeyPath = $directory.'/localhost-key.pem';
        $caPath = self::state($main).'/certs/rootCA.pem';
        Native::require(
            is_file($caPath) && !is_link($caPath) && filesize($caPath) > 0,
            'Missing regular actual-name CA; explicitly run ./bin/https setup --ingress'
        );
        $openssl = self::openssl($main);
        self::verifyKey($main, $openssl, $certificatePath, $privateKeyPath);
        $sanLines = Native::lines(Native::text(
            [$openssl, 'x509', '-in', $certificatePath, '-noout', '-ext', 'subjectAltName'],
            $main
        ));
        $observed = explode(', ', trim(implode('', array_slice($sanLines, 1))));
        $expected = $zone === null ? ['DNS:'.$host] : ['DNS:'.$zone, 'DNS:*.'.$zone];
        sort($observed);
        sort($expected);
        Native::require(
            $observed === $expected,
            'Leaf SANs must match the exact localhost name or the project base plus one-level wildcard'
        );
        Native::require(str_contains(Native::text([
            $openssl,
            'x509',
            '-in',
            $certificatePath,
            '-checkhost',
            $host,
            '-noout'
        ], $main), 'does match certificate'), 'Leaf does not cover the exact canonical hostname');
        Native::text([$openssl, 'verify', '-CAfile', $caPath, '-verify_hostname', $host, $certificatePath], $main);

        return $directory;
    }

    /**
     * Qualifies the explicitly selected OpenSSL executable before certificate changes
     */
    public static function openssl(string $main): string
    {
        $openssl = getenv('FIGHT_INGRESS_OPENSSL') ?: 'openssl';
        foreach (['x509' => '-checkhost', 'verify' => '-verify_hostname'] as $command => $capability) {
            [, $stdout, $stderr] = Native::process([$openssl, $command, '-help'], $main, capture: true);
            Native::require(
                str_contains($stdout.$stderr, $capability),
                'OpenSSL hostname-verification capability missing; explicitly set FIGHT_INGRESS_OPENSSL'
            );
        }

        return $openssl;
    }

    /**
     * Writes only the selected application's owned gateway override
     */
    public static function prepare(
        Installation $installation,
        string $host,
        ?string $bindingId = null,
        bool $mailpit = false
    ): void {
        self::ready($installation->main);
        $certificateDirectory = self::checkLeaf($installation->main, $host);
        $state = $installation->isolated ? $installation->state() : self::state($installation->main).'/main';
        $gateway = $state.'/gateway';
        Native::require(Native::canonical($gateway) === $gateway, 'Aliased application gateway state refused');
        $template = Native::read($installation->checkout.'/etc/docker/https/default.conf');
        Native::writePrivate($gateway.'/default.conf', strtr($template, [
            'localhost:18443'       => $host,
            'SERVER_PORT 18443'     => 'SERVER_PORT 443',
            'SERVER_NAME localhost' => 'SERVER_NAME '.$host,
            'server_name localhost' => 'server_name '.$host
        ]));
        // Always replace the dedicated config, including when a later startup does not offer Mailpit.
        $mailConfig = '';
        if ($mailpit) {
            $inbox = DomainBinding::mailHost($host);
            Native::require($inbox !== null, 'Invalid derived Mailpit inbox name');
            self::checkLeaf($installation->main, $inbox);
            $mailConfig = strtr(Native::read($installation->checkout.'/etc/docker/https/mailpit.conf.tmpl'), [
                '@HOST@' => $inbox
            ]);
            Native::writePrivate($gateway.'/proxy-headers.inc', Native::read(
                $installation->checkout.'/etc/docker/ingress/proxy-headers.conf'
            ));
        }
        Native::writePrivate($gateway.'/mailpit.conf', $mailConfig);
        $assets = $installation->outputPath($installation->checkout.'/var/client/check');
        Native::mkdir($assets);
        $origin = [
            'APP_BROWSER_ORIGIN'        => 'https://'.$host,
            'APP_ACTIVATION_ORIGIN'     => 'https://'.$host,
            'APP_PASSWORD_RESET_ORIGIN' => 'https://'.$host,
            'APP_AUTH_TRANSPORT'        => 'direct',
            'APP_AUTH_TRUSTED_PROXIES'  => '[]'
        ];
        $services = [
            'https'       => [
                'environment' => [
                    'FIGHT_LOCAL_INGRESS'    => '1',
                    'VIRTUAL_HOST'           => $host,
                    'VIRTUAL_PORT'           => '8443',
                    'VIRTUAL_PROTO'          => 'https',
                    'FIGHT_LOCAL_CHECKOUT'   => $bindingId ?? '',
                    'FIGHT_MAILPIT_CHECKOUT' => $mailpit ? $bindingId : ''
                ],
                'networks'    => ['default', 'ingress'],
                'volumes'     => [
                    self::mount($gateway, '/etc/nginx/conf.d'),
                    self::mount($certificateDirectory, '/etc/nginx/certs'),
                    self::mount(
                        $installation->outputPath($installation->checkout.'/var/client/build'),
                        '/app/var/client/build'
                    ),
                    self::mount($assets, '/app/var/client/check')
                ]
            ],
            'web'         => [
                'environment' => $origin
            ],
            'https_php'   => [
                'environment' => $origin
            ],
            'mailcatcher' => []
        ];
        Native::writePrivate($state.'/ingress.yaml', Installation::override(
            $services,
            true
        )."networks:\n  ingress: {external: true, name: fight-local-ingress}\n");
    }

    /**
     * Verifies actual supplier transport and the canonical HTTPS front door
     */
    public static function live(string $main, string $host, bool $preview = false, bool $retry = true): void
    {
        self::checkLeaf($main, $host);
        $mailpit = DomainBinding::mailNamespace($host) !== null;
        [$frontDoorMode, $port] = self::listeners(self::model($main));
        if ($frontDoorMode === 'herd') {
            $connectionArguments = ['--connect-to', $host.':443:127.0.0.1:'.$port];
            self::probe($main, 'https://'.$host, $connectionArguments, true, $preview, $retry, $mailpit);
        }
        self::probe($main, 'https://'.$host, DomainBinding::certificateNamespace($host) === null ? [
            '--resolve',
            $host.':443:127.0.0.1'
        ] : [], true, $preview, $retry, $mailpit);
    }

    /**
     * Checks only the configured origin's static response from the operator host
     */
    public static function checkHost(Installation $installation): void
    {
        $environment = Installation::environment($installation->isolated);
        unset($environment['APP_BROWSER_ORIGIN']);
        $composeArguments = [...$installation->compose(), '--profile', 'https'];
        $origin = $installation->isolated ? null : self::mainSharedOrigin(
            $installation->checkout,
            $composeArguments,
            $environment
        );
        if ($origin === null) {
            $model = Native::query(
                [...$composeArguments, 'config', '--format', 'json'],
                $installation->checkout,
                $environment
            );
            $origin = $model['services']['https_php']['environment']['APP_BROWSER_ORIGIN'] ?? '';
        }
        Native::require(
            is_string($origin) && preg_match('~\Ahttps://[a-z0-9][a-z0-9.-]*(?::[1-9][0-9]{0,4})?\z~i', $origin) === 1,
            'The selected installation has no valid configured HTTPS origin'
        );
        $status = Native::text([
            'curl', '--disable', '--proto', '=https', '--noproxy', '*', '--max-time', '1.250',
            '--silent', '--output', '/dev/null', '--write-out', '%{http_code}', $origin.'/_fight/https-ingress'
        ], $installation->checkout);
        Native::require($status === '204', 'Expected HTTP 204 from the host ingress check; received '.$status);
        echo "HTTPS ingress reachable (HTTP 204). Application health and installation readiness were not checked.\n";
    }

    /**
     * Checks the root and CSRF endpoints with verification and bounded retries
     *
     * @phpstan-param list<string> $connectionArguments
     */
    public static function probe(
        string $root,
        string $origin,
        array $connectionArguments,
        bool $noProxy,
        bool $preview = false,
        bool $retry = true,
        bool $mailpit = false
    ): void {
        foreach ($mailpit ? ['/', '/readyz'] : ($preview ? ['/'] : ['/', '/api/v1/auth/csrf']) as $path) {
            Native::run([
                'curl',
                ...($noProxy ? [
                    '--noproxy',
                    '*'
                ] : []),
                '--fail',
                '--silent',
                '--show-error',
                ...($retry ? ['--retry', '5', '--retry-all-errors', '--retry-max-time', '60'] : []),
                '--connect-timeout',
                '3',
                '--max-time',
                '10',
                ...$connectionArguments,
                '--output',
                '/dev/null',
                $origin.$path
            ], $root);
        }
    }

    /**
     * Resolves the owned supplier state path without accepting aliases
     */
    public static function state(string $main): string
    {
        $state = $main.'/var/local-ingress';
        Native::require(Native::canonical($state) === $state, 'Aliased ingress state refused');

        return $state;
    }

    /**
     * Calculates the published ports allowed for the existing supplier mode
     *
     * @return list<string>
     */
    public static function publishedPorts(mixed $frontDoorMode, mixed $port): array
    {
        return match (true) {
            $frontDoorMode === 'external' && $port === null => [],
            $frontDoorMode === 'independent' && $port === 443 => ['127.0.0.1:80:80', '127.0.0.1:443:443'],
            $frontDoorMode === 'herd' && is_int($port) && $port >= 1024 && $port <= 65535
                => ['127.0.0.1:'.$port.':443'],
            default => throw new RuntimeException(
                'Independent ingress uses 443; Herd requires a high HTTPS port; external mode publishes no ports'
            ),
        };
    }

    /**
     * Loads the explicitly configured supplier model
     *
     * @return array<string,mixed>
     */
    public static function model(string $main): array
    {
        $file = self::state($main).'/compose.json';
        Native::require(is_file($file) && !is_link($file), 'Run explicit ./bin/ingress setup first');

        return json_decode(Native::read($file), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Reads and validates the configured front door and port
     *
     * @phpstan-param array<string,mixed> $model
     * @return array{mixed,mixed,list<string>}
     */
    public static function listeners(array $model): array
    {
        $frontDoorMode = $model['x-fight-front-door'] ?? 'independent';
        $port = array_key_exists('x-fight-https-port', $model) ? $model['x-fight-https-port'] : 443;

        return [$frontDoorMode, $port, self::publishedPorts($frontDoorMode, $port)];
    }

    /**
     * Qualifies the effective local Docker endpoint
     */
    public static function dockerSocket(string $main): string
    {
        return \Fight\Tooling\MountGuard::socket($main);
    }

    /**
     * Builds the only supported supplier Compose model
     *
     * @return array<string,mixed>
     */
    public static function configuration(string $main, mixed $frontDoorMode, mixed $port): array
    {
        $state = self::state($main);
        $published = self::publishedPorts($frontDoorMode, $port);
        $socket = self::dockerSocket($main);
        $frontDoorIdentity = ['user' => '0:0', 'cap_add' => ['CHOWN', 'SETUID', 'SETGID']];
        $generatorIdentity = [];
        $uid = posix_getuid();
        if (PHP_OS_FAMILY === 'Linux' && $uid !== 0) {
            // Native Linux bind mounts preserve the owner of the private supplier files.
            $gid = posix_getgid();
            $identity = ['user' => $uid.':'.$gid];
            $frontDoorIdentity = $identity + ['sysctls' => ['net.ipv4.ip_unprivileged_port_start' => 80]];
            $socketGroup = filegroup($socket);
            $generatorIdentity = $identity;
            if ($socketGroup !== $gid && in_array($socketGroup, posix_getgroups() ?: [], true)) {
                $generatorIdentity['group_add'] = [(string) $socketGroup];
            }
        }
        $limits = [
            'read_only'    => true,
            'tmpfs'        => ['/tmp:rw,nosuid,noexec,size=32m'],
            'cap_drop'     => ['ALL'],
            'security_opt' => ['no-new-privileges:true'],
            'mem_limit'    => '128m',
            'cpus'         => 0.5,
            'pids_limit'   => 64,
            'restart'      => 'unless-stopped',
            'labels'       => [self::OWNER => $main]
        ];

        return [
            'x-fight-owner'      => $main,
            'x-fight-front-door' => $frontDoorMode,
            'x-fight-https-port' => $port,
            'services'           => [
                'nginx'      => $limits + $frontDoorIdentity + [
                    'image'       => self::NGINX,
                    'entrypoint'  => ['nginx'],
                    'command'     => [
                        '-g',
                        'daemon off;'
                    ],
                    'ports'       => $published,
                    'networks'    => ['ingress'],
                    'volumes'     => [
                        self::mount($state.'/nginx.conf', '/etc/nginx/nginx.conf'),
                        self::mount($state.'/routes', '/etc/nginx/routes'),
                        self::mount($state.'/certs', '/etc/nginx/certs'),
                        self::mount($state.'/proxy-headers.conf', '/etc/nginx/proxy-headers.conf')
                    ],
                    'healthcheck' => [
                        'test'     => [
                            'CMD',
                            'nginx',
                            '-t'
                        ],
                        'interval' => '3s',
                        'timeout'  => '3s',
                        'retries'  => 10
                    ]
                ],
                'docker-gen' => $limits + $generatorIdentity + [
                    'image'        => self::GENERATOR,
                    'network_mode' => 'none',
                    'command'      => [
                        '-endpoint',
                        'unix:///tmp/docker.sock',
                        '-watch',
                        '-wait',
                        '500ms:2s',
                        '-notify-sighup',
                        self::PROJECT.'-nginx-1',
                        '/etc/docker-gen/routes.tmpl',
                        '/etc/nginx/routes/routes.conf'
                    ],
                    'depends_on'   => [
                        'nginx' => [
                            'condition' => 'service_healthy'
                        ]
                    ],
                    'volumes'      => [
                        self::mount($socket, '/tmp/docker.sock'),
                        self::mount($state.'/routes.tmpl', '/etc/docker-gen/routes.tmpl'),
                        self::mount($state, '/run/fight-ingress'),
                        self::mount($state.'/routes', '/etc/nginx/routes', false),
                        self::mount($state.'/certs', '/etc/nginx/certs')
                    ]
                ]
            ],
            'networks'           => ['ingress' => ['external' => true, 'name' => self::PROJECT]]
        ];
    }

    /**
     * Verifies existing configuration before allowing supplier operations
     */
    public static function validate(string $main): void
    {
        $state = self::state($main);
        $model = self::model($main);
        [$frontDoorMode, $port] = self::listeners($model);
        Native::require(
            self::ordered($model) === self::ordered(self::configuration($main, $frontDoorMode, $port)),
            'Unknown/changed ingress configuration or Docker context; inspect privately, then explicitly setup'
        );
        foreach (['nginx.conf', 'routes.tmpl', 'proxy-headers.conf'] as $name) {
            $file = $state.'/'.$name;
            Native::require(
                is_file($file) && !is_link($file) && Native::read($file) === Native::read(dirname(
                    __DIR__,
                    2
                ).'/etc/docker/ingress/'.$name),
                'Ingress source/configuration changed; run explicit setup and up before app startup'
            );
        }
    }

    /**
     * Checks only the reserved native names and refuses foreign ownership
     *
     * @return array{array<mixed>|null,array<mixed>}
     */
    public static function owned(string $main): array
    {
        self::dockerSocket($main);
        $networks = Native::lines(Native::text([
            'docker',
            'network',
            'ls',
            '-q',
            '--filter',
            'name=^'.self::PROJECT.'$'
        ], $main));
        Native::require(count($networks) <= 1, 'Ambiguous ingress network; preserve it');
        $network = $networks === [] ? null : Native::query(['docker', 'network', 'inspect', $networks[0]], $main)[0];
        Native::require(
            $network === null || ($network['Labels'][self::OWNER] ?? null) === $main,
            'Foreign ingress network; preserve it'
        );
        $ids = Native::ids($main, 'containers', self::PROJECT);
        $items = $ids === [] ? [] : Native::query(['docker', 'inspect', ...$ids], $main);
        foreach ($items as $item) {
            Native::require(
                ($item['Config']['Labels'][self::OWNER] ?? null) === $main,
                'Foreign ingress project; preserve it'
            );
        }

        return [$network, $items];
    }

    /**
     * Verifies native supplier ownership, health and loaded configuration syntax
     */
    public static function ready(string $main): void
    {
        self::validate($main);
        [$network, $items] = self::owned($main);
        Native::require($network !== null, 'Shared ingress absent; explicitly operate ./bin/ingress');
        $services = [];
        foreach ($items as $item) {
            Native::require(
                $item['State']['Running'] === true && ($item['State']['Health']['Status'] ?? 'healthy') === 'healthy',
                'Shared ingress services are not healthy'
            );
            $services[] = $item['Config']['Labels']['com.docker.compose.service'];
        }
        sort($services);
        Native::require($services === [
            'docker-gen',
            'nginx'
        ], 'Shared ingress services not running; operate ./bin/ingress explicitly');
        self::compose($main, ['exec', '-T', 'nginx', 'nginx', '-t']);
    }

    /**
     * Runs Compose using only the explicit supplier model and directory
     *
     * @phpstan-param list<string> $arguments
     */
    public static function compose(string $main, array $arguments, bool $capture = true): string
    {
        $state = self::state($main);

        return Native::run(
            ['docker', 'compose', '--project-directory', $state, '--project-name', self::PROJECT,
            '--env-file', '/dev/null', '--file', $state.'/compose.json', ...$arguments],
            $main,
            Installation::environment(),
            capture: $capture
        );
    }

    /**
     * Builds an explicit mount against an existing supplier path
     *
     * @return array{
     *     type: string, source: string, target: string, read_only: bool, bind: array{create_host_path: false}
     * }
     */
    public static function mount(string $source, string $target, bool $readOnly = true): array
    {
        return [
            'type'      => 'bind',
            'source'    => $source,
            'target'    => $target,
            'read_only' => $readOnly,
            'bind'      => [
                'create_host_path' => false
            ]
        ];
    }

    /**
     * Reads main's shared origin from the running gateway, not a retained override
     *
     * @phpstan-param list<string> $composeArguments
     * @phpstan-param array<string,string> $commandEnvironment
     */
    private static function mainSharedOrigin(
        string $checkout,
        array $composeArguments,
        array $commandEnvironment
    ): ?string {
        $ids = Native::lines(Native::run(
            [...$composeArguments, 'ps', '--status', 'running', '--quiet', 'https'],
            $checkout,
            $commandEnvironment,
            capture: true
        ));
        Native::require(count($ids) === 1, 'Start exactly one main HTTPS gateway before checking ingress');
        $gateway = Native::query(
            ['docker', 'inspect', '--type', 'container', $ids[0]],
            $checkout,
            $commandEnvironment
        )[0] ?? [];
        $environment = $gateway['Config']['Env'] ?? null;
        Native::require(
            ($gateway['State']['Running'] ?? false) === true
                && ($gateway['Config']['Labels']['com.docker.compose.project.working_dir'] ?? null) === $checkout
                && is_array($environment),
            'Cannot identify the running HTTPS gateway for this checkout'
        );
        $settings = [];
        foreach ($environment as $setting) {
            [$key, $value] = array_pad(explode('=', $setting, 2), 2, '');
            if ($key === 'FIGHT_LOCAL_INGRESS' || $key === 'VIRTUAL_HOST') {
                $settings[$key] = $value;
            }
        }
        if ($settings === []) {
            return null;
        }
        $host = $settings['VIRTUAL_HOST'] ?? '';
        Native::require(
            ($settings['FIGHT_LOCAL_INGRESS'] ?? null) === '1' && preg_match('/\A[a-z0-9][a-z0-9.-]*\z/', $host) === 1,
            'Cannot determine the main gateway shared HTTPS origin'
        );

        return 'https://'.$host;
    }

    /**
     * Sorts mappings for exact comparison while preserving list order
     *
     * @phpstan-param array<mixed> $map
     * @return array<mixed>
     */
    private static function ordered(array $map): array
    {
        if (!array_is_list($map)) {
            ksort($map, SORT_STRING);
        }

        return array_map(static fn (mixed $value): mixed => is_array($value) ? self::ordered($value) : $value, $map);
    }
}
