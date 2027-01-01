<?php

declare(strict_types=1);

namespace App\Adapter\Mail;

use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryOutcome;
use InvalidArgumentException;
use SensitiveParameter;
use SensitiveParameterValue;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Throwable;

/**
 * Class ResendMailDelivery
 *
 * Submits one private mail request and returns only the supported credential delivery outcome
 */
final readonly class ResendMailDelivery implements MailDelivery
{
    private SensitiveParameterValue $apiKey;

    /**
     * Constructs ResendMailDelivery
     */
    public function __construct(
        private HttpClientInterface $httpClient,
        #[SensitiveParameter] private string $sender,
        #[SensitiveParameter] string $apiKey
    ) {
        if (
            filter_var($sender, FILTER_VALIDATE_EMAIL) === false
            || preg_match('/\Are_[A-Za-z0-9_-]+\z/D', $apiKey) !== 1
        ) {
            throw new InvalidArgumentException('Configure a Resend sender mailbox and sending API key.');
        }
        $this->apiKey = new SensitiveParameterValue($apiKey);
    }

    /**
     * @inheritDoc
     */
    public function deliver(#[SensitiveParameter] MailMessage $message): CredentialDeliveryOutcome
    {
        try {
            [$destination, $subject, $text, $html] = $message->content();
            $response = $this->httpClient->request('POST', 'https://api.resend.com/emails', [
                'auth_bearer'          => $this->apiKey->getValue(),
                'headers'              => [
                    'Accept'          => 'application/json',
                    'Connection'      => 'close',
                    'Idempotency-Key' => $message->idempotencyId
                ],
                'json'                 => [
                    'from'    => $this->sender,
                    'to'      => [$destination->toString()],
                    'subject' => $subject,
                    'text'    => $text,
                    'html'    => $html,
                    'headers' => [
                        'Auto-Submitted'           => 'auto-generated',
                        'X-Auto-Response-Suppress' => 'All',
                        'Referrer-Policy'          => 'no-referrer'
                    ]
                ],
                // A dedicated client sends a fresh HTTP/1.1 POST without redirects or a retry wrapper.
                'http_version'         => '1.1',
                'max_redirects'        => 0,
                'no_proxy'             => '*',
                'max_connect_duration' => 3.0,
                'timeout'              => 5.0,
                'max_duration'         => 5.0
            ]);
            try {
                $status = $response->getStatusCode();
                if ($status === 200 || $status === 403) {
                    $body = $response->toArray(false);
                    if ($status === 200 && is_string($body['id'] ?? null) && trim($body['id']) !== '') {
                        return CredentialDeliveryOutcome::DELIVERED;
                    }
                    if ($status === 403 && is_string($body['name'] ?? null) && $body['name'] !== 'email_above_quota') {
                        return CredentialDeliveryOutcome::PERMANENT_FAILURE;
                    }
                }
                if (in_array($status, [400, 401, 404, 405, 422], true)) {
                    return CredentialDeliveryOutcome::PERMANENT_FAILURE;
                }
            } finally {
                $response->cancel();
            }
        } catch (Throwable) {
            // The provider may have accepted the request; never surface transport or provider diagnostics.
        }

        // The package has no separate unknown outcome. Keep this identity eligible for bounded recovery.
        return CredentialDeliveryOutcome::RETRYABLE_FAILURE;
    }

    /**
     * Hides the configured sender, key and client diagnostics
     *
     * @return array{transport: string}
     */
    public function __debugInfo(): array
    {
        return ['transport' => 'Resend HTTPS'];
    }
}
