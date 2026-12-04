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
     * Reads only the installation-owned read-only tooling configuration, never argv or environment overrides.
     */
    public function __construct(private string $configuration = '/run/secrets/application')
    {
    }

    /**
     * Rejects missing enrollment, wrong scope or a substituted or replayed phase frame
     *
     * @param array{string, string, string, string, string, int, string, string} $subject
     */
    public function require(
        array $subject,
        string $challenge,
        #[SensitiveParameter] string $tokenDigest,
        #[SensitiveParameter] string $signature
    ): void {
        $configured = is_file($this->configuration) ? file_get_contents($this->configuration, length: 65537) : false;
        $settings = is_string($configured) && strlen($configured) <= 65536 ? json_decode($configured, true) : null;
        $entry = is_array($settings) ? ($settings['APP_CHECKOUT_LINK_EXECUTOR'] ?? null) : null;
        $enrollment = is_string($entry) ? json_decode($entry, true) : null;
        if (
            !is_array($enrollment) || !array_is_list($enrollment) || count($enrollment) !== 4
            || [$enrollment[0], $enrollment[1], $enrollment[2]] !== [$subject[3], $subject[6], $subject[7]]
            || !is_string($enrollment[3]) || preg_match('/\A[a-f0-9]{64}\z/', $enrollment[3]) !== 1
            || preg_match('/\A[a-f0-9]{128}\z/', $signature) !== 1
            || !function_exists('sodium_crypto_sign_verify_detached')
        ) {
            throw new CheckoutLinkConflict();
        }
        $proof = hex2bin($signature);
        $key = hex2bin($enrollment[3]);
        assert(is_string($proof) && $proof !== '' && is_string($key) && $key !== '');
        $message = json_encode(
            ['fight-checkout-link-console-v1', $challenge, $subject, $tokenDigest],
            JSON_THROW_ON_ERROR
        );
        if (!sodium_crypto_sign_verify_detached($proof, $message, $key)) {
            throw new CheckoutLinkConflict();
        }
    }
}
