<?php

declare(strict_types=1);

namespace App\Domain\Workspace\Checkout;

use App\Domain\Workspace\Project\ProjectInputRejected;

/**
 * Class NativeCheckoutObservation
 *
 * Holds private, bounded evidence decoded only after executor signature admission
 */
final readonly class NativeCheckoutObservation
{
    /**
     * Constructs NativeCheckoutObservation
     *
     * @phpstan-param list<mixed> $facts
     */
    private function __construct(
        private array $facts,
        public CheckoutEvidence $evidence
    ) {
    }

    /**
     * Decodes the private evidence without granting filesystem authority
     */
    public static function decode(string $root, mixed $facts): self
    {
        if (!is_array($facts) || !array_is_list($facts) || count($facts) !== 13) {
            throw new CheckoutLinkConflict();
        }
        [
            $grant, $enrollment, $rootPath, $rootIdentity, $worktree, $common, $admin,
            $objects, $preimage, $head, $linked, $unavailable, $remotes
        ] = $facts;
        if (
            !self::hex($grant, 32) || !self::hex($enrollment, 32)
            || !is_string($rootPath) || !is_array($rootIdentity) || !array_is_list($rootIdentity)
            || count($rootIdentity) !== 3 || count(array_filter($rootIdentity, 'is_int')) !== 3
            || !is_string($worktree) || !is_string($common) || !is_string($admin)
            || !self::hex($objects, 64) || !self::hex($preimage, 64)
            || ($head !== 'branch' && $head !== 'detached')
        ) {
            throw new CheckoutLinkConflict();
        }
        $mapped = [];
        if (!is_array($remotes) || !array_is_list($remotes) || count($remotes) > 32) {
            throw new CheckoutLinkConflict();
        }
        foreach ($remotes as $remote) {
            if (!is_array($remote) || !array_is_list($remote) || count($remote) !== 3) {
                throw new CheckoutLinkConflict();
            }
            [$name, $kind, $locator] = $remote;
            if (!is_string($name) || ($kind !== 'url' && $kind !== 'pushurl') || !is_string($locator)) {
                throw new CheckoutLinkConflict();
            }
            $mapped[] = ['name' => $name, 'kind' => $kind, 'locator' => $locator];
        }
        try {
            $evidence = new CheckoutEvidence(
                $root,
                $rootPath,
                $worktree,
                $common,
                $admin,
                json_encode([$grant, $enrollment, $rootIdentity], JSON_THROW_ON_ERROR),
                $objects,
                false,
                self::paths($linked),
                self::paths($unavailable),
                $mapped,
                $head,
                hash('sha256', json_encode(['native-first-link-absent-v1', $facts], JSON_THROW_ON_ERROR))
            );
        } catch (ProjectInputRejected) {
            throw new CheckoutLinkConflict();
        }

        return new self($facts, $evidence);
    }

    /**
     * Encodes the private signed facts for the proposal journal, never for a public response
     *
     * @return list<mixed>
     */
    public function facts(): array
    {
        return $this->facts;
    }

    /**
     * Checks the exact signed root facts against current executor enrollment settings
     */
    public function matchesGrant(string $grant, string $enrollment, mixed $path, mixed $identity): bool
    {
        return [$grant, $enrollment, $path, $identity] === array_slice($this->facts, 0, 4);
    }

    /**
     * Checks the exact lowercase digest representation
     *
     * @phpstan-assert-if-true string $value
     */
    private static function hex(mixed $value, int $length): bool
    {
        return is_string($value) && strlen($value) === $length && ctype_xdigit($value) && strtolower($value) === $value;
    }

    /**
     * Checks the bounded transport representation of registered Worktree locators
     *
     * @return list<string>
     */
    private static function paths(mixed $paths): array
    {
        if (!is_array($paths) || !array_is_list($paths) || count($paths) > 32) {
            throw new CheckoutLinkConflict();
        }
        foreach ($paths as $path) {
            if (!is_string($path)) {
                throw new CheckoutLinkConflict();
            }
        }

        return $paths;
    }
}
