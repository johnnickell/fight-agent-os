<?php

declare(strict_types=1);

namespace App\Adapter\Installation;

/**
 * Class ApprovedRootAccess
 *
 * Observes configured roots without reading their contents
 */
final readonly class ApprovedRootAccess
{
    /**
     * Constructs ApprovedRootAccess
     */
    public function __construct(
        private ApprovedRootFilesystem $filesystem = new NativeApprovedRootFilesystem(),
        private string $configuration = '/run/fight-root-configuration/roots.json',
        private string $rootDirectory = '/run/fight-approved-roots',
        private string $mountTable = '/proc/self/mountinfo'
    ) {
    }

    /**
     * Returns safe root locators and current access facts
     *
     * @return array{roots: list<ApprovedRootView>, reason: ?string}
     */
    public function observe(): array
    {
        $observations = $this->observations();

        return [
            'roots'  => array_column($observations['roots'], 'view'),
            'reason' => $observations['reason']
        ];
    }

    /**
     * Resolves a private read-only bind for checkout observation, not for presentation or writing
     *
     * @return array{target: string, hostPath: string, activation: string}|null
     */
    public function checkoutRoot(string $locator): ?array
    {
        foreach ($this->observations()['roots'] as $root) {
            $view = $root['view'];
            if (
                $view->matchesReadOnlyLocator($locator) && $root['hostPath'] !== null
                && $root['activation'] !== null && $root['mount'] !== null
                && $root['mount'] === $this->mountFingerprint($root['line'])
            ) {
                return [
                    'target' => $root['target'], 'hostPath' => $root['hostPath'], 'activation' => $root['activation']
                ];
            }
        }

        return null;
    }

    /**
     * Returns private effective mount observations to installation startup after Docker verification
     *
     * @return array<string, string>
     */
    public function readOnlyMounts(): array
    {
        $mounts = $this->mounts() ?? [];
        $verified = [];
        foreach ($mounts as $target => $entries) {
            if (array_column($entries, 'access') === ['ro'] && !$this->hasNestedMount($target, $mounts)) {
                $fingerprint = $this->mountFingerprint($entries[0]['line']);
                if ($fingerprint !== null) {
                    $verified[$target] = $fingerprint;
                }
            }
        }

        return $verified;
    }

    /**
     * Computes the mount fingerprint for this container start and kernel boot
     */
    private function mountFingerprint(string $line): ?string
    {
        $bootId = $this->filesystem->read('/proc/sys/kernel/random/boot_id', 64);
        $initStatus = $this->filesystem->read('/proc/1/stat', 4096);
        if ($bootId === false || $bootId === '' || $initStatus === false || !str_ends_with($initStatus, "\n")) {
            return null;
        }
        // The process name can contain spaces and parentheses; start time is field 22.
        $nameEnd = strrpos($initStatus, ') ');
        $started = $nameEnd === false ? '' : (explode(' ', substr($initStatus, $nameEnd + 2))[19] ?? '');

        return ctype_digit($started) ? hash('sha256', serialize([$bootId, $started, $line])) : null;
    }

    /**
     * Returns private bind metadata and public observations from the same snapshot
     *
     * @return array{
     *     roots: list<array{view: ApprovedRootView, target: string, hostPath: ?string,
     *                       activation: ?string, mount: ?string, line: string}>,
     *     reason: ?string
     * }
     */
    private function observations(): array
    {
        if (!$this->filesystem->hasConfigurationDirectory(dirname($this->configuration))) {
            return ['roots' => [], 'reason' => 'no_configuration_mount'];
        }

        $configuration = $this->filesystem->read($this->configuration, 65537);
        $model = null;
        if ($configuration !== false && strlen($configuration) <= 65536) {
            $model = json_decode($configuration, true);
        }
        $settings = is_array($model) ? ($model['x-fight-approved-roots'] ?? null) : null;
        $roots = is_array($settings) ? ($settings['roots'] ?? null) : null;
        if (!is_array($settings) || ($settings['version'] ?? null) !== 1 || !is_array($roots) || count($roots) > 16) {
            return ['roots' => [], 'reason' => 'configuration_unavailable'];
        }

        if ($roots === []) {
            return ['roots' => [], 'reason' => null];
        }

        $mounts = $this->mounts();
        $views = [];
        foreach ($roots as $name => $root) {
            if (!is_string($name) || preg_match('/\A[a-z][a-z0-9-]{0,31}\z/', $name) !== 1 || !is_array($root)) {
                return ['roots' => [], 'reason' => 'configuration_unavailable'];
            }
            $access = $root['access'] ?? null;
            $target = $root['target'] ?? null;
            $prefix = $this->rootDirectory.'/'.$name.'-';
            if (
                ($access !== 'ro' && $access !== 'rw') || !is_string($target) || !str_starts_with($target, $prefix)
                || preg_match('/\A[a-f0-9]{64}\z/', substr($target, strlen($prefix))) !== 1
            ) {
                return ['roots' => [], 'reason' => 'configuration_unavailable'];
            }
            $hostPath = $root['path'] ?? null;
            $activation = $root['activation'] ?? null;
            $mount = $root['mount'] ?? null;
            $views[] = [
                'view'       => $this->observeRoot('root:'.$name, $target, $access, $mounts),
                'target'     => $target,
                'hostPath'   => is_string($hostPath) ? $hostPath : null,
                'activation' => is_string($activation) && preg_match(
                    '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/',
                    $activation
                ) === 1 ? $activation : null,
                'mount'      => is_string($mount) ? $mount : null,
                'line'       => $mounts[$target][0]['line'] ?? ''
            ];
        }

        return ['roots' => $views, 'reason' => $mounts === null ? 'mount_table_unavailable' : null];
    }

    /**
     * Returns bounded kernel mount metadata for the reserved root namespace
     *
     * @return array<string, list<array{line: string, access: string}>>|null
     */
    private function mounts(): ?array
    {
        $table = $this->filesystem->read($this->mountTable, 262145);
        if ($table === false || $table === '' || strlen($table) > 262144 || !str_ends_with($table, "\n")) {
            return null;
        }
        $mounts = [];
        foreach (explode("\n", rtrim($table, "\n")) as $line) {
            $fields = explode(' ', $line, 7);
            if (count($fields) < 7 || !ctype_digit($fields[0]) || !str_contains($fields[6], '- ')) {
                return null;
            }
            $target = stripcslashes($fields[4]);
            if (str_starts_with($target, $this->rootDirectory.'/')) {
                $mounts[$target][] = ['line' => $line, 'access' => strtok($fields[5], ',') ?: ''];
            }
        }

        return $mounts;
    }

    /**
     * Returns access to one exact mount without opening or creating a child
     *
     * @param string                           $locator
     * @param string                           $target
     * @param string                           $access
     * @param array<string, list<array{line: string, access: string}>>|null $mounts
     */
    private function observeRoot(string $locator, string $target, string $access, ?array $mounts): ApprovedRootView
    {
        $writeGranted = $access === 'rw';
        $observed = $mounts[$target] ?? [];
        $mounted = $observed !== [];
        $reason = null;
        $readable = false;
        $writable = false;
        if ($mounts === null) {
            $reason = 'mount_table_unavailable';
        } elseif (!$mounted) {
            $reason = 'exact_mount_not_observed';
        } elseif (array_column($observed, 'access') !== [$access] || $this->hasNestedMount($target, $mounts)) {
            $reason = 'unexpected_mount';
        } else {
            $permissions = $this->filesystem->permissions($target, $writeGranted);
            $readable = $permissions['readable'];
            $writable = $writeGranted && $permissions['writable'];
            if (!$readable || ($writeGranted && !$writable)) {
                $reason = 'access_unavailable';
            }
        }

        return new ApprovedRootView($locator, true, $mounted, $readable, $writeGranted, $writable, $reason);
    }

    /**
     * Checks for unexpected filesystem boundaries inside the exact root
     *
     * @param string                      $target
     * @param array<string, list<array{line: string, access: string}>> $mounts
     */
    private function hasNestedMount(string $target, array $mounts): bool
    {
        foreach (array_keys($mounts) as $mount) {
            if (str_starts_with($mount, $target.'/')) {
                return true;
            }
        }

        return false;
    }
}
