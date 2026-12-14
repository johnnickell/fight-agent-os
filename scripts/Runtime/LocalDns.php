<?php

declare(strict_types=1);

namespace Fight\Runtime;

use RuntimeException;

/**
 * Class LocalDns
 *
 * Operates authoritative loopback DNS for enrolled local namespaces
 */
final readonly class LocalDns
{
    private const PROJECT = 'fight-local-dns';
    private const DIGEST = '0a9d8c8ddf34347eb59aad9a8784f0710de88d6d112726d11d271f9bc6daca26';
    private const IMAGE = 'coredns/coredns:1.15.0@sha256:'.self::DIGEST;
    private const OWNER = 'io.fight.dns.owner';
    private const PORT = 15353;
    private const LIMITS = [
        'user'         => '65532:65532',
        'read_only'    => true,
        'cap_drop'     => ['ALL'],
        'cap_add'      => ['NET_BIND_SERVICE'],
        'security_opt' => ['no-new-privileges:true'],
        'mem_limit'    => '64m',
        'cpus'         => 0.25,
        'pids_limit'   => 32
    ];

    private string $state;

    /**
     * Constructs LocalDns
     *
     * Resolves the DNS paths under the owned supplier directory
     */
    public function __construct(private string $supplier)
    {
        $this->state = Ingress::state($supplier).'/dns';
        $state = $this->state;
        Native::require(Native::canonical($state) === $state && !is_link($state), 'Aliased DNS state');
    }

    /**
     * Dispatches the scoped DNS operator command
     */
    public function operate(string $action): void
    {
        if ($action === 'down') {
            $this->requireInstalled();
            $this->compose(['stop', 'dns']);

            return;
        }
        [$plan, $corefile] = $this->desired();
        $planFile = $this->state.'/plan.json';
        $config = $this->state.'/config/Corefile';
        $compose = $this->state.'/compose.json';
        $zones = $plan['namespaces'];
        switch ($action) {
            case 'plan':
                Native::writePrivate($planFile, Native::json($plan, JSON_PRETTY_PRINT)."\n");
                $message = $plan + [
                    'effects'    => ['Qualify and update only Fight DNS on loopback TCP/UDP 15353'],
                    'human_step' => 'OS resolver enrollment remains explicit; bin/local-dns enrollment prints commands'
                ];
                echo Native::json($message, JSON_PRETTY_PRINT)."\n";

                return;
            case 'apply':
                DomainBinding::locked($this->supplier, function () use ($planFile, $config, $compose): void {
                    [$plan, $corefile, $model] = $this->desired();
                    Native::require(
                        is_file($planFile) && !is_link($planFile)
                        && json_decode(Native::read($planFile), true, flags: JSON_THROW_ON_ERROR) === $plan,
                        'DNS plan stale; preview again'
                    );
                    $this->owned();
                    Native::require(Native::canonical($config) === $config && !is_link($config), 'Aliased DNS config');
                    $this->check($corefile, $plan['namespaces']);
                    Native::writePrivate($compose, Native::json($model, JSON_PRETTY_PRINT)."\n");
                    if (is_file($config)) {
                        Native::writePrivate($this->state.'/Corefile.previous', Native::read($config));
                    }
                    Native::writePrivate($config, $corefile);
                    Native::require(chmod(dirname($config), 0755) && chmod($config, 0644), 'Cannot expose Corefile');
                    $this->compose(['up', '-d', '--no-deps', '--force-recreate', 'dns']);
                    foreach ($plan['namespaces'] as $zone) {
                        $probe = fn (): bool => str_contains($this->dig($zone), '127.0.0.1');
                        $this->wait($probe, 'Missing local DNS answer after startup');
                    }
                    Native::require(unlink($planFile), 'DNS applied but consumed plan could not be removed');
                });
                echo "DNS applied; OS resolver, trust, proxy and applications unchanged.\n";

                return;
            case 'check':
                $this->check($corefile, $zones);
                echo "Isolated UDP/TCP DNS qualification passed; temporary container removed.\n";

                return;
            case 'enrollment':
                foreach ($zones as $zone) {
                    $port = self::PORT;
                    echo "# Inspect existing /etc/resolver/$zone before enrolling. Human-run macOS commands:\n";
                    echo "sudo mkdir -p /etc/resolver\n";
                    echo "printf 'nameserver 127.0.0.1\\nport $port\\n' | sudo tee /etc/resolver/$zone\n";
                    echo "dscacheutil -q host -a name $zone\n";
                }

                return;
        }
        $this->requireInstalled();
        Native::require(
            is_file($config) && Native::canonical($config) === $config && Native::read($config) === $corefile,
            'Registrations changed; prepare and apply DNS plan'
        );
        if ($action === 'up') {
            $this->compose(['up', '-d', '--no-deps', 'dns']);
        } else {
            $this->compose(['ps', '--all', 'dns']);
            foreach ($zones as $zone) {
                echo $this->dig($zone)."\n".$this->dig($zone, kind: 'AAAA')."\n";
            }
        }
    }

    /**
     * Builds the exact deterministic plan and corresponding native configuration
     *
     * @return array{array{registry: string, namespaces: list<string>, port: int, source: string},string,array<mixed>}
     */
    private function desired(): array
    {
        $inventory = DomainBinding::inventory($this->supplier);
        $zones = array_values(array_unique(array_column($inventory['projects'], 'namespace')));
        sort($zones);
        $corefile = '';
        foreach ($zones as $zone) {
            $pattern = '^(?:[a-z0-9-]+\\.)?'.str_replace('.', '\\.', $zone).'\\.$';
            $corefile .= <<<DNS
                $zone:5353 {
                    template IN A {
                        match "$pattern"
                        answer "{{ .Name }} 5 IN A 127.0.0.1"
                        fallthrough
                    }
                    template IN AAAA {
                        match "$pattern"
                        rcode NOERROR
                        fallthrough
                    }
                    template ANY ANY { rcode NXDOMAIN }
                }
                DNS;
            $corefile .= "\n";
        }
        $corefile .= ".:5353 {\n    template ANY ANY { rcode REFUSED }\n}\n";
        $model = $this->composeModel();
        $plan = [
            'registry'   => hash('sha256', DomainBinding::document($inventory)),
            'namespaces' => $zones,
            'port'       => self::PORT,
            'source'     => hash('sha256', Native::json(['corefile' => $corefile, 'compose' => $model]))
        ];

        return [$plan, $corefile, $model];
    }

    /**
     * Builds the DNS service model independently of the installed zones
     *
     * @return array<mixed>
     */
    private function composeModel(): array
    {
        // Keep the structure and key order of existing Compose files for offline comparison.
        $service = [
            'image'    => self::IMAGE,
            'restart'  => 'unless-stopped',
            'user'     => self::LIMITS['user'],
            'command'  => ['-conf', '/config/Corefile'],
            ...self::LIMITS,
            'labels'   => [self::OWNER => $this->supplier],
            'ports'    => ['127.0.0.1:'.self::PORT.':5353/udp', '127.0.0.1:'.self::PORT.':5353/tcp'],
            'volumes'  => [Ingress::mount($this->state.'/config', '/config')],
            'networks' => ['dns']
        ];

        return [
            'services' => ['dns' => $service],
            'networks' => ['dns' => ['name' => self::PROJECT, 'labels' => [self::OWNER => $this->supplier]]]
        ];
    }

    /**
     * Verifies the installed model and reserved ownership before operating services
     */
    private function requireInstalled(): void
    {
        $this->owned();
        $compose = $this->state.'/compose.json';
        Native::require(
            is_file($compose) && !is_link($compose)
            && json_decode(Native::read($compose), true, flags: JSON_THROW_ON_ERROR) === $this->composeModel(),
            'DNS runtime configuration changed'
        );
    }

    /**
     * Verifies the reserved container and network names are supplier-owned
     */
    private function owned(): void
    {
        Ingress::dockerSocket($this->supplier);
        $filters = [
            'container' => 'label=com.docker.compose.project='.self::PROJECT,
            'network'   => 'name=^'.self::PROJECT.'$'
        ];
        foreach ($filters as $kind => $label) {
            $ids = Native::lines(Native::text(['docker', $kind, 'ls', ...($kind === 'container' ? ['--all'] : []),
                '-q', '--filter', $label], $this->supplier));
            $items = $ids === [] ? [] : Native::query(['docker', $kind, 'inspect', ...$ids], $this->supplier);
            foreach ($items as $item) {
                $labels = $kind === 'container' ? $item['Config']['Labels'] : $item['Labels'];
                Native::require(($labels[self::OWNER] ?? null) === $this->supplier, 'Foreign DNS runtime');
            }
        }
    }

    /**
     * Runs Compose against the existing DNS project only
     *
     * @phpstan-param list<string> $arguments
     */
    private function compose(array $arguments): void
    {
        $command = [
            'docker', 'compose', '--project-directory', $this->state, '--project-name', self::PROJECT,
            '--env-file', '/dev/null', '--file', $this->state.'/compose.json'
        ];
        Native::run([...$command, ...$arguments], $this->supplier, Installation::environment());
    }

    /**
     * Reads replies from the named loopback DNS listener
     */
    private function dig(string $name, int $port = self::PORT, string $kind = 'A', bool $tcp = false): string
    {
        return Native::text(['dig', '@127.0.0.1', '-p', (string) $port, $name, $kind, '+time=1', '+tries=1',
            '+noall', '+comments', '+answer', $tcp ? '+tcp' : '+notcp'], $this->supplier);
    }

    /**
     * Qualifies a disposable DNS listener before changing shared state
     *
     * @phpstan-param list<string> $zones
     */
    private function check(string $corefile, array $zones): void
    {
        Ingress::dockerSocket($this->supplier);
        $id = Native::uuid();
        $name = 'fight-local-dns-check-'.$id;
        $scratch = $this->state.'/.check-'.$id;
        Native::mkdir($this->state);
        Native::require(mkdir($scratch, 0700), 'Cannot stage isolated DNS configuration');
        try {
            Native::writePrivate($scratch.'/Corefile', $corefile);
            Native::require(chmod($scratch, 0755) && chmod($scratch.'/Corefile', 0644), 'Cannot expose Corefile');
            Native::run([
                'docker', 'run', '--detach', '--name', $name, '--label', self::OWNER.'='.$this->supplier,
                '--read-only', '--user', self::LIMITS['user'], '--cap-drop', 'ALL', '--cap-add', 'NET_BIND_SERVICE',
                '--security-opt', 'no-new-privileges:true', '--memory', '64m', '--cpus', '0.25', '--pids-limit', '32',
                '--publish', '127.0.0.1::5353/udp', '--publish', '127.0.0.1::5353/tcp',
                '--mount', 'type=bind,source='.$scratch.',target=/config,readonly',
                self::IMAGE, '-conf', '/config/Corefile'
            ], $this->supplier, capture: true, timeout: 300);
            $ports = [];
            foreach (['udp', 'tcp'] as $protocol) {
                $address = Native::text(['docker', 'port', $name, '5353/'.$protocol], $this->supplier);
                Native::require(preg_match('/^127\.0\.0\.1:([0-9]+)$/D', $address, $match) === 1, 'Not loopback');
                $ports[] = (int) $match[1];
            }
            [$udp, $tcp] = $ports;
            $this->wait(
                fn (): bool => str_contains($this->dig('unrelated.invalid', $udp), 'status: REFUSED'),
                'Unrelated DNS zones must be refused'
            );
            foreach ($zones as $zone) {
                foreach ([$zone, 'check.'.$zone] as $host) {
                    Native::require(str_contains($this->dig($host, $udp), '127.0.0.1'), 'Missing local A answer');
                    $ipv6 = $this->dig($host, $udp, 'AAAA');
                    Native::require(str_contains($ipv6, 'status: NOERROR'), 'Missing local AAAA denial');
                    Native::require(str_contains($this->dig($host, $tcp, tcp: true), '127.0.0.1'), 'TCP DNS failed');
                }
                $deep = $this->dig('too.deep.'.$zone, $udp);
                Native::require(str_contains($deep, 'status: NXDOMAIN'), 'Nested name must fail locally');
            }
        } finally {
            $lookup = ['docker', 'ps', '-aq', '--filter', 'name=^/'.$name.'$'];
            $ids = Native::lines(Native::text($lookup, $this->supplier));
            foreach ($ids === [] ? [] : Native::query(['docker', 'inspect', ...$ids], $this->supplier) as $item) {
                Native::require(
                    ($item['Config']['Labels'][self::OWNER] ?? null) === $this->supplier,
                    'Foreign DNS qualification name; no cleanup attempted'
                );
                Native::text(['docker', 'rm', '--force', $item['Id']], $this->supplier);
            }
            Native::removeDirectory($scratch);
        }
    }

    /**
     * Allows bounded retries while the native DNS listener is starting
     *
     * @phpstan-param callable(): bool $probe
     */
    private function wait(callable $probe, string $failure): void
    {
        for ($attempt = 0; $attempt < 20; ++$attempt) {
            try {
                if ($probe()) {
                    return;
                }
            } catch (RuntimeException) {
                // The DNS service can be absent briefly during native startup.
            }
            usleep(250000);
        }
        throw new RuntimeException($failure);
    }
}
