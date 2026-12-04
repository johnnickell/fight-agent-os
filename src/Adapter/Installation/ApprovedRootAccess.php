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
     * @return array{target: string, hostPath: string, mountId: string}|null
     */
    public function checkoutRoot(string $locator): ?array
    {
        foreach ($this->observations()['roots'] as $root) {
            $view = $root['view'];
            if (
                $view->locator === $locator && $view->readable && !$view->writeGranted && $root['hostPath'] !== null
            ) {
                return ['target' => $root['target'], 'hostPath' => $root['hostPath'], 'mountId' => $root['mountId']];
            }
        }

        return null;
    }

    /**
     * Returns private bind metadata and public observations from the same snapshot
     *
     * @return array{
     *     roots: list<array{view: ApprovedRootView, target: string, hostPath: ?string, mountId: string}>,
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
            $markerRevision = $root['marker_revision'] ?? null;
            if (
                $access === 'native-marker' && is_string($markerRevision)
                && preg_match('/\A[a-f0-9]{32}\z/', $markerRevision) === 1
            ) {
                $access = 'ro';
            }
            $prefix = $this->rootDirectory.'/'.$name.'-';
            if (
                ($access !== 'ro' && $access !== 'rw') || !is_string($target) || !str_starts_with($target, $prefix)
                || preg_match('/\A[a-f0-9]{64}\z/', substr($target, strlen($prefix))) !== 1
            ) {
                return ['roots' => [], 'reason' => 'configuration_unavailable'];
            }
            $hostPath = $root['path'] ?? null;
            $views[] = [
                'view'     => $this->observeRoot('root:'.$name, $target, $access, $mounts),
                'target'   => $target,
                'hostPath' => is_string($hostPath) ? $hostPath : null,
                'mountId'  => $mounts[$target][0]['id'] ?? ''
            ];
        }

        return ['roots' => $views, 'reason' => $mounts === null ? 'mount_table_unavailable' : null];
    }

    /**
     * Returns bounded kernel mount metadata for the reserved root namespace
     *
     * @return array<string, list<array{id: string, access: string}>>|null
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
                $mounts[$target][] = ['id' => $fields[0], 'access' => strtok($fields[5], ',') ?: ''];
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
     * @param array<string, list<array{id: string, access: string}>>|null $mounts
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
     * @param array<string, list<array{id: string, access: string}>> $mounts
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
