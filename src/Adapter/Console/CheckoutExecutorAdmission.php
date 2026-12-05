<?php

declare(strict_types=1);

namespace App\Adapter\Console;

use App\Domain\Workspace\Checkout\CheckoutLinkConflict;
use SensitiveParameter;

/**
 * Class CheckoutExecutorAdmission
 *
 * Verifies possession of the key enrolled for one Host and one root grant revision
 */
final readonly class CheckoutExecutorAdmission
{
    /**
     * Constructs CheckoutExecutorAdmission
     *
     * Reads current native root settings through the selected installation's read-only tooling bind.
     */
    public function __construct(private string $configuration = '/run/fight-native-root-grants/roots.json')
    {
    }

    /**
     * Rejects missing enrollment, wrong scope or a substituted or replayed phase frame
     *
     * @param array{string, string, string, string, string, int, string, string, 8?: string} $subject
     *
     * @return array{string, mixed, mixed} Current enrollment revision, root path and root identity
     */
    public function require(
        array $subject,
        string $challenge,
        #[SensitiveParameter] string $tokenDigest,
        #[SensitiveParameter] string $signature
    ): array {
        clearstatcache(true, $this->configuration);
        $configured = is_file($this->configuration) ? @file_get_contents($this->configuration, length: 65537) : false;
        $model = is_string($configured) && strlen($configured) <= 65536 ? json_decode($configured, true) : null;
        $settings = is_array($model) ? ($model['x-fight-approved-roots'] ?? null) : null;
        $roots = is_array($settings) ? ($settings['roots'] ?? null) : null;
        if (!is_array($settings) || ($settings['version'] ?? null) !== 1 || !is_array($roots) || count($roots) > 16) {
            throw new CheckoutLinkConflict();
        }
        $grants = array_keys(array_filter($roots, static fn (mixed $root): bool =>
            is_array($root) && ($root['access'] ?? null) === 'native-marker'));
        $name = substr($subject[6], 5);
        $grant = $roots[$name] ?? null;
        $enrollment = is_array($grant) ? ($grant['executor'] ?? null) : null;
        if (
            $grants !== [$name] || ($grant['marker_revision'] ?? null) !== $subject[7]
            || !is_array($enrollment) || !array_is_list($enrollment) || count($enrollment) !== 3
            || $enrollment[0] !== $subject[3]
            || !is_string($enrollment[1]) || preg_match('/\A[a-f0-9]{64}\z/', $enrollment[1]) !== 1
            || !is_string($enrollment[2]) || preg_match('/\A[a-f0-9]{32}\z/', $enrollment[2]) !== 1
            || preg_match('/\A[a-f0-9]{128}\z/', $signature) !== 1
            || !function_exists('sodium_crypto_sign_verify_detached')
        ) {
            throw new CheckoutLinkConflict();
        }
        $proof = hex2bin($signature);
        $key = hex2bin($enrollment[1]);
        assert(is_string($proof) && $proof !== '' && is_string($key) && $key !== '');
        $message = json_encode(
            ['fight-checkout-link-console-v2', $challenge, $subject, $tokenDigest, $enrollment[2]],
            JSON_THROW_ON_ERROR
        );
        if (!sodium_crypto_sign_verify_detached($proof, $message, $key)) {
            throw new CheckoutLinkConflict();
        }

        return [$enrollment[2], $grant['path'] ?? null, $grant['identity'] ?? null];
    }
}
