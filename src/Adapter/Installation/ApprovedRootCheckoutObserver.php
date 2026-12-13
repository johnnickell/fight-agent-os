<?php

declare(strict_types=1);

namespace App\Adapter\Installation;

use App\Application\Workspace\Checkout\CheckoutObserver;
use App\Domain\Workspace\Checkout\CheckoutContinuity;
use App\Domain\Workspace\Checkout\CheckoutEvidence;
use App\Domain\Workspace\Host\HostId;
use UnexpectedValueException;

/**
 * Class ApprovedRootCheckoutObserver
 *
 * Observes ordinary Git checkouts and linked worktrees on an approved read-only bind
 */
final readonly class ApprovedRootCheckoutObserver implements CheckoutObserver
{
    /**
     * Constructs ApprovedRootCheckoutObserver
     */
    public function __construct(
        private ApprovedRootAccess $approvedRootAccess,
        private ReadOnlyGitConfig $gitConfig,
        private CheckoutMetadata $metadata = new CheckoutMetadata()
    ) {
    }

    /**
     * @inheritDoc
     */
    public function observe(HostId $hostId, string $rootLocator, string $relativePath): ?CheckoutEvidence
    {
        if (!$this->gitConfig->available()) {
            return null;
        }
        $mount = $this->approvedRootAccess->checkoutRoot($rootLocator);
        if ($mount === null) {
            return null;
        }
        try {
            $root = new CheckoutRoot($mount['target'], $mount['hostPath'], $this->metadata);
            $rootIdentity = $root->directory($root->target);
            $worktree = $root->target.($relativePath === '' ? '' : '/'.$relativePath);
            $worktreeIdentity = $root->directory($worktree);
            [$gitDirectory, $pointerIdentity] = $this->admin($root, $worktree);
            $common = $gitDirectory;
            if ($pointerIdentity !== '') {
                if (
                    basename(dirname($gitDirectory)) !== 'worktrees'
                    || basename(dirname($gitDirectory, 2)) !== '.git'
                ) {
                    return null;
                }
                $common = dirname($gitDirectory, 2);
                [$pointer] = $root->file($gitDirectory.'/commondir');
                if ($pointer !== "../..\n" || $root->map($this->worktreePath($root, $gitDirectory)) !== $worktree) {
                    return null;
                }
            } elseif ($root->kind($gitDirectory.'/commondir') !== null) {
                return null;
            }
            $gitDirectoryIdentity = $root->directory($gitDirectory);
            $commonIdentity = $root->directory($common);
            $root->directory($common.'/objects/pack');
            if (
                $root->kind($common.'/config.lock') !== null
                || $root->kind($common.'/objects/info/alternates') !== null
                || $root->kind($common.'/objects/info/http-alternates') !== null
            ) {
                return null;
            }
            [$config, $configIdentity] = $root->file($common.'/config', 16384);
            $fields = $this->gitConfig->inspect($config);
            $this->checkWorktreeConfig($root, $common, $fields['worktreeConfig']);
            [$linked, $unavailable, $links] = $this->linked($root, $common, $fields['worktreeConfig']);
            if ($gitDirectory !== $common && !in_array($worktree, $linked, true)) {
                return null;
            }
            [$head] = $root->file($gitDirectory.'/HEAD');
            $headKind = match (true) {
                preg_match('~\Aref: refs/heads/([A-Za-z0-9._/-]{1,255})\n\z~', $head, $branch) === 1 => 'branch',
                preg_match('~\A[a-f0-9]{40}\n\z~', $head) === 1 => 'detached',
                default => throw new UnexpectedValueException()
            };
            if (
                $mount !== $this->approvedRootAccess->checkoutRoot($rootLocator)
                || $rootIdentity !== $root->directory($root->target)
                || $worktreeIdentity !== $root->directory($worktree)
                || $gitDirectoryIdentity !== $root->directory($gitDirectory)
                || $commonIdentity !== $root->directory($common)
            ) {
                return null;
            }

            $rootObservation = $mount['activation'].':'.$rootIdentity;

            return new CheckoutEvidence(
                $rootLocator,
                $root->target,
                $worktree,
                $common,
                $gitDirectory,
                $rootObservation,
                serialize([$worktreeIdentity, $gitDirectoryIdentity, $commonIdentity,
                    $pointerIdentity, $configIdentity, hash('sha256', $config), hash('sha256', $head),
                    $fields['worktreeConfig'], $links]),
                $fields['markers'] !== 0,
                array_values(array_diff($linked, [$worktree])),
                $unavailable,
                $fields['remotes'],
                $headKind,
                new CheckoutContinuity(
                    $root->hostLocator($common),
                    $root->hostLocator($worktree),
                    hash('sha256', serialize([$rootObservation, $commonIdentity])),
                    hash('sha256', serialize([$worktreeIdentity, $gitDirectory, $gitDirectoryIdentity])),
                    hash('sha256', $worktreeIdentity),
                    hash('sha256', $commonIdentity)
                ),
                $branch[1] ?? null
            );
        } catch (UnexpectedValueException) {
            return null;
        }
    }

    /**
     * Resolves only the selected worktree's contained Git directory
     *
     * @return array{string, string}
     */
    private function admin(CheckoutRoot $root, string $worktree): array
    {
        $dotGit = $worktree.'/.git';
        if ($root->kind($dotGit) === 0040000) {
            return [$dotGit, ''];
        }
        [$pointer, $identity] = $root->file($dotGit);
        if (!str_starts_with($pointer, 'gitdir: ')) {
            throw new UnexpectedValueException();
        }
        $path = $root->map($this->line(substr($pointer, 8)));
        if ($path === null) {
            throw new UnexpectedValueException();
        }
        $root->directory($path);

        return [$path, $identity];
    }

    /**
     * Checks the common and every linked admin directory's raw worktree configuration
     */
    private function checkWorktreeConfig(CheckoutRoot $root, string $gitDirectory, bool $enabled): void
    {
        $path = $gitDirectory.'/config.worktree';
        if ($root->kind($path) !== null) {
            [$config] = $root->file($path, 16384);
            if (!$enabled || $this->gitConfig->inspect($config, true)['markers'] !== 0) {
                throw new UnexpectedValueException();
            }
        }
    }

    /**
     * Reads bounded Git registrations without opening any outside-root working tree
     *
     * @return array{list<string>, list<string>, array<string, array{string, string}>}
     */
    private function linked(CheckoutRoot $root, string $common, bool $worktreeConfig): array
    {
        $available = [dirname($common)];
        $unavailable = [];
        $objects = [];
        $directory = $common.'/worktrees';
        if ($root->kind($directory) !== null) {
            foreach ($root->entries($directory) as $gitDirectory) {
                if (count($objects) >= 32 || !preg_match('/\A[A-Za-z0-9._-]{1,128}\z/', basename($gitDirectory))) {
                    throw new UnexpectedValueException();
                }
                $identity = $root->directory($gitDirectory);
                $this->checkWorktreeConfig($root, $gitDirectory, $worktreeConfig);
                [$commonPointer] = $root->file($gitDirectory.'/commondir');
                if ($commonPointer !== "../..\n") {
                    throw new UnexpectedValueException();
                }
                $registered = $this->worktreePath($root, $gitDirectory);
                $path = $root->map($registered);
                $objects[basename($gitDirectory)] = [$identity, ''];
                if ($path === null) {
                    $unavailable[] = $registered;
                    continue;
                }
                try {
                    $worktreeIdentity = $root->directory($path);
                    [$backlink, $pointerIdentity] = $this->admin($root, $path);
                } catch (UnexpectedValueException) {
                    $unavailable[] = $path;
                    continue;
                }
                if ($backlink !== $gitDirectory || $pointerIdentity === '') {
                    throw new UnexpectedValueException();
                }
                $objects[basename($gitDirectory)] = [$identity, $worktreeIdentity.':'.$pointerIdentity];
                $available[] = $path;
            }
        }
        ksort($objects, SORT_STRING);

        return [$available, $unavailable, $objects];
    }

    /**
     * Reads the registered worktree locator without following it
     */
    private function worktreePath(CheckoutRoot $root, string $gitDirectory): string
    {
        [$pointer] = $root->file($gitDirectory.'/gitdir');
        $path = $this->line($pointer);
        if (!str_ends_with($path, '/.git')) {
            throw new UnexpectedValueException();
        }
        $worktree = substr($path, 0, -5);

        return $worktree;
    }

    /**
     * Rejects malformed pointer records without trimming path bytes
     */
    private function line(string $pointer): string
    {
        if (!str_ends_with($pointer, "\n")) {
            throw new UnexpectedValueException();
        }

        return substr($pointer, 0, -1);
    }
}
