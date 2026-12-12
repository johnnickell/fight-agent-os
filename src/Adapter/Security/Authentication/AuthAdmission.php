<?php

declare(strict_types=1);

namespace App\Adapter\Security\Authentication;

use App\Adapter\Http\Api\V1\Auth\AuthOperation;
use App\Adapter\Persistence\Authentication\PostgresAuthAttempts;
use Fight\AccessControl\Application\AccessControl\User\Service\LoginThrottle;
use Fight\Common\Application\Error\Exception\RateLimitExceeded;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use InvalidArgumentException;
use SensitiveParameter;

/**
 * Class AuthAdmission
 *
 * Consumes canonical-email and trusted-peer budgets independently of authentication results
 */
final readonly class AuthAdmission implements LoginThrottle
{
    private string $key;

    /**
     * Constructs AuthAdmission
     */
    public function __construct(
        private PostgresAuthAttempts $authAttempts,
        #[SensitiveParameter] string $hexKey,
        private int $networkLimit = 20,
        private int $endpointLimit = 300
    ) {
        if (
            preg_match('/\A[0-9a-f]{64}\z/D', $hexKey) !== 1
            || count(array_unique(str_split((string) hex2bin($hexKey)))) < 16
            || $networkLimit < 1 || $networkLimit > 20 || $endpointLimit < 1 || $endpointLimit > 300
        ) {
            throw new InvalidArgumentException('Invalid authentication admission configuration.');
        }
        $this->key = (string) hex2bin($hexKey);
    }

    /**
     * Records one of five rolling fifteen-minute attempts regardless of identity or eventual login result
     */
    public function allows(#[SensitiveParameter] EmailAddress $email): bool
    {
        try {
            $this->authAttempts->consume([hash_hmac('sha256', 'email:'.$email->canonical(), $this->key) => 5], 900);
        } catch (RateLimitExceeded) {
            return false;
        }

        return true;
    }

    /**
     * Validates a server-supplied peer address and records a closed endpoint purpose
     */
    public function endpoint(AuthOperation $operation, string $network): void
    {
        if (filter_var($network, FILTER_VALIDATE_IP) === false) {
            throw new RateLimitExceeded(retryDelaySeconds: 60);
        }
        $endpointKey = hash_hmac('sha256', 'endpoint:'.$operation->value, $this->key);
        $peerKey = hash_hmac('sha256', 'network:'.$operation->value.':'.inet_pton($network), $this->key);
        $this->authAttempts->consume([$endpointKey => $this->endpointLimit, $peerKey => $this->networkLimit], 900);
    }

    /**
     * Records all reset dimensions atomically without identity lookup or partial admission
     */
    public function passwordReset(#[SensitiveParameter] EmailAddress $email, string $network): void
    {
        if (filter_var($network, FILTER_VALIDATE_IP) === false) {
            throw new RateLimitExceeded(retryDelaySeconds: 60);
        }
        $this->authAttempts->consume([
            hash_hmac('sha256', 'reset:endpoint', $this->key)                     => $this->endpointLimit,
            hash_hmac('sha256', 'reset:network:'.inet_pton($network), $this->key) => $this->networkLimit,
            hash_hmac('sha256', 'reset:email:'.$email->canonical(), $this->key)   => 3
        ], 900);
    }

    /**
     * Returns no key or connection details to diagnostic snapshots
     *
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['configuration' => '[redacted]'];
    }
}
