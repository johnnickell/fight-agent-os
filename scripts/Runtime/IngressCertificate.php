<?php

declare(strict_types=1);

namespace Fight\Runtime;

use Fight\Tooling\IngressSupplier;
use FilesystemIterator;
use RuntimeException;

/**
 * Class IngressCertificate
 *
 * Issues and retires exact local certificate pairs without changing global trust
 */
final class IngressCertificate
{
    private const FILES = ['localhost.pem', 'localhost-key.pem'];

    /**
     * Resolves the selected checkout to its exact host, allowing explicit absent QA paths
     */
    public static function host(
        string $supplier,
        ?string $selector,
        bool $planned = false,
        ?string $consumer = null
    ): string {
        if ($consumer !== null) {
            $target = IngressClient::target($consumer, $selector, preview: true);
            Native::require($target->main !== $supplier, 'Use the Agent OS certificate command for its own checkout');
            IngressClient::profile($target->checkout);
        } else {
            $target = Installation::resolve($supplier, $selector, removed: $planned);
            if ($target->isolated) {
                Native::require(
                    !str_starts_with($selector ?? '', '/') || $selector === $target->checkout,
                    'Select an exact checkout path without aliases'
                );
                Native::require(
                    Native::canonical($target->checkout) === $target->checkout && !is_link($target->checkout),
                    'Unknown/aliased certificate checkout path'
                );
                if (!file_exists($target->checkout)) {
                    Native::require(
                        $planned && $selector === $target->checkout && ($target->registration !== null
                            || self::planned($target)),
                        'Absent checkout requires an owned native locator or exact planned worktree path in '.$supplier
                    );
                    $enrolled = DomainBinding::inventory($supplier)['projects'][$supplier] ?? null;

                    return $enrolled['namespace'] ?? $target->project.'.localhost';
                }
                Native::require($target->registration !== null, 'Certificate checkout is not Git-registered');
            }
        }

        return DomainBinding::current($target, $supplier)['host'] ?? $target->project.'.localhost';
    }

    /**
     * Runs a scoped certificate operation without managing listeners or applications
     */
    public static function operate(string $supplier, string $action, ?string $selector, ?string $consumer): void
    {
        $planned = str_starts_with($selector ?? '', '/') && in_array($action, ['setup', 'remove'], true);
        $host = self::host($supplier, $selector, $planned, $consumer);
        $directory = Ingress::certificates($supplier, $host);
        switch ($action) {
            case 'setup':
            case 'renew':
                $shared = DomainBinding::namespace($host) !== null;
                if ($action === 'setup' && $shared && Native::exists($directory.'/localhost.pem')) {
                    Ingress::checkLeaf($supplier, $host);
                    echo "Reusing the project base/wildcard leaf; use explicit renew for rotation.\n";
                    break;
                }
                self::issue($supplier, $host, $directory);
                echo 'Actual-name leaf prepared for '.$host."; no trust, DNS or origin change.\n";
                echo "Refresh ingress and the selected app explicitly.\n";
                break;
            case 'restore':
                Ingress::checkLeaf($supplier, $host, $directory.'/previous');
                self::install($directory, $directory.'/previous');
                echo "Restored prior leaf pair; explicitly refresh the supplier and affected app gateways.\n";
                break;
            case 'status':
                IngressSupplier::https(
                    static fn () => Ingress::ready($supplier),
                    static fn (): string => Ingress::checkLeaf($supplier, $host),
                    null,
                    static fn () => Ingress::live($supplier, $host, preview: $consumer !== null, retry: false)
                );
                $scope = $consumer === null ? 'root/CSRF' : 'root';
                echo "Verified exact-name HTTPS $scope with curl default trust: https://$host\n";
                break;
            case 'remove':
                Native::require(
                    $selector === null || DomainBinding::namespace($host) === null,
                    'Retire shared project leaves from the primary selection after all consumers stop'
                );
                self::remove($supplier, $host, $directory);
                echo 'Removed only '.$host." leaf/key; shared CA and trust preserved.\n";
                break;
            default:
                throw new RuntimeException('Select setup, renew, restore, status or remove');
        }
    }

    /**
     * Checks an unused slot in this repository and resolves exact QA commit IDs locally
     */
    private static function planned(Installation $target): bool
    {
        $main = $target->main;
        $checkout = $target->checkout;
        $slug = basename($checkout);
        if (
            !(WorktreeLayout::slot($checkout, $main.'/.runs/worktrees')
                || WorktreeLayout::slot($checkout, WorktreeLayout::external($main).'/source'))
            || preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]*$/D', $slug) !== 1
            || Native::exists($target->state()) || Native::exists($target->cache())
        ) {
            return false;
        }
        if (!str_starts_with($slug, 'qa-')) {
            return true;
        }
        if (preg_match('/^qa-task-[0-9]{5}-([a-f0-9]{40})$/D', $slug, $match) !== 1) {
            return false;
        }
        [$exit, $type] = Native::process(['git', 'cat-file', '-t', $match[1]], $main, capture: true);

        return $exit === 0 && trim($type) === 'commit';
    }

    /**
     * Generates and verifies a temporary pair before replacing installed material
     */
    private static function issue(string $supplier, string $host, string $directory): void
    {
        Ingress::openssl($supplier);
        Native::text(['mkcert', '-version'], $supplier);
        $caRoot = Native::text(['mkcert', '-CAROOT'], $supplier);
        $caPath = $caRoot.'/rootCA.pem';
        $caKeyPath = $caRoot.'/rootCA-key.pem';
        Native::require(
            str_starts_with($caRoot, '/') && is_file($caPath) && !is_link($caPath) && filesize($caPath) > 0
            && is_file($caKeyPath) && !is_link($caKeyPath) && filesize($caKeyPath) > 0,
            'Enroll mkcert CA trust explicitly in your terminal first'
        );
        $sharedCaPath = Ingress::state($supplier).'/certs/rootCA.pem';
        $publicCa = Native::read($caPath);
        Native::require(
            !Native::exists($sharedCaPath) || (
                is_file($sharedCaPath) && !is_link($sharedCaPath) && Native::read($sharedCaPath) === $publicCa
            ),
            'Shared CA differs; coordinate all consumers before rotation'
        );
        self::pairPaths($directory);
        self::pairPaths($directory.'/previous');
        Native::mkdir($directory);
        if (!file_exists($sharedCaPath)) {
            Native::writePrivate($sharedCaPath, $publicCa);
        }
        $zone = DomainBinding::namespace($host);
        $candidate = $directory.'/.issue-'.Native::uuid();
        Native::require(mkdir($candidate, 0700), 'Cannot stage an isolated certificate pair');
        try {
            [$certificatePath, $privateKeyPath] = self::pairPaths($candidate);
            $mkcertArguments = ['mkcert', '-cert-file', $certificatePath, '-key-file', $privateKeyPath];
            Native::run([...$mkcertArguments,
                ...($zone === null ? [$host] : [$zone, '*.'.$zone])], $supplier);
            Ingress::checkLeaf($supplier, $host, $candidate);
            self::install($directory, $candidate);
        } finally {
            Native::removeDirectory($candidate);
        }
        Ingress::checkLeaf($supplier, $host);
    }

    /**
     * Checks both paths before any write or removal
     *
     * @return list<string>
     */
    private static function pairPaths(string $directory): array
    {
        Native::require(Native::canonical($directory) === $directory && !is_link($directory), 'Aliased TLS directory');
        $files = [];
        foreach (self::FILES as $name) {
            $path = $directory.'/'.$name;
            Native::require(!Native::exists($path) || (is_file($path) && !is_link($path)), 'Invalid leaf/key path');
            $files[] = $path;
        }

        return $files;
    }

    /**
     * Writes a pair and restores touched files on write failure
     */
    private static function install(string $directory, string $candidate): void
    {
        $paths = self::pairPaths($directory);
        $prior = self::pairPaths($directory.'/previous');
        $next = array_map(Native::read(...), self::pairPaths($candidate));
        $old = array_map(static fn (string $file): ?string => is_file($file) ? Native::read($file) : null, $paths);
        if (!in_array(null, $old, true)) {
            foreach ($prior as $index => $file) {
                Native::writePrivate($file, $old[$index]);
            }
        }
        $changed = [];
        try {
            foreach ($paths as $index => $file) {
                Native::writePrivate($file, $next[$index]);
                $changed[] = $index;
            }
        } catch (RuntimeException $error) {
            foreach ($changed as $index) {
                if ($old[$index] === null) {
                    Native::require(unlink($paths[$index]), 'Cannot restore installed pair; inspect it before use');
                } else {
                    Native::writePrivate($paths[$index], $old[$index]);
                }
            }
            throw $error;
        }
    }

    /**
     * Removes only the selected pair after checking current consumer attachments
     */
    private static function remove(string $supplier, string $host, string $directory): void
    {
        $prior = $directory.'/previous';
        IngressSupplier::retireLeaf(
            static fn () => self::requireUnused($supplier, $host),
            [...self::pairPaths($directory), ...self::pairPaths($prior)]
        );
        foreach ([$prior, $directory] as $path) {
            if (is_dir($path) && !(new FilesystemIterator($path))->valid()) {
                Native::require(rmdir($path), 'Cannot remove empty certificate directory');
            }
        }
    }

    /**
     * Rejects suppliers with a consumer still attached to the exact name or its wildcard leaf
     */
    private static function requireUnused(string $supplier, string $host): void
    {
        [$network] = Ingress::owned($supplier);
        $zone = DomainBinding::namespace($host);
        $ids = [];
        foreach (array_keys($network['Containers'] ?? []) as $id) {
            Native::require(is_string($id) && preg_match('/^[0-9a-f]{64}$/D', $id) === 1, 'Invalid network attachment');
            $ids[] = $id;
        }
        foreach ($ids === [] ? [] : Native::query(['docker', 'inspect', ...$ids], $supplier) as $item) {
            foreach ($item['Config']['Env'] ?? [] as $value) {
                if (str_starts_with($value, 'VIRTUAL_HOST=')) {
                    $active = substr($value, strlen('VIRTUAL_HOST='));
                    Native::require(
                        $active !== $host && ($zone === null || DomainBinding::namespace($active) !== $zone),
                        'Stop all consumers of this leaf before removing it'
                    );
                }
            }
        }
    }
}
