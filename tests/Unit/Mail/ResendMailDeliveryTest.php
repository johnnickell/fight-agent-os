<?php

declare(strict_types=1);

namespace Tests\Unit\Mail;

use App\Adapter\Mail\MailMessage;
use App\Adapter\Mail\ResendMailDelivery;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryOutcome;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationDeliveryId;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Verifies the Resend request and outcome boundary without opening a socket
 */
final class ResendMailDeliveryTest extends TestCase
{
    private const SENDER = 'sender@example.com';
    private const KEY = 're_public-test-fixture';

    /**
     * Sends the same payload and key on an explicit retry, never retrying within the adapter
     */
    public function testKeepsTheIdentityAndPayloadAfterAnUnknownOutcome(): void
    {
        $message = $this->message();
        $requests = [];
        $accepted = $this->createMock(ResponseInterface::class);
        $accepted->method('getStatusCode')->willReturn(200);
        $accepted->method('toArray')->with(false)->willReturn(['id' => 'synthetic-provider-id']);
        $accepted->expects(self::once())->method('cancel');
        $httpClient = $this->createStub(HttpClientInterface::class);
        $httpClient->method('request')->willReturnCallback(static function (
            string $method,
            string $url,
            array $options
        ) use (
            &$requests,
            $accepted
        ): ResponseInterface {
            $requests[] = [$method, $url, $options];
            if (count($requests) === 1) {
                throw new TransportException('synthetic private diagnostic');
            }

            return $accepted;
        });
        $adapter = new ResendMailDelivery($httpClient, self::SENDER, self::KEY);

        self::assertSame(CredentialDeliveryOutcome::RETRYABLE_FAILURE, $adapter->deliver($message));
        self::assertCount(1, $requests);
        self::assertSame(CredentialDeliveryOutcome::DELIVERED, $adapter->deliver($message));
        self::assertCount(2, $requests);
        self::assertSame($requests[0], $requests[1]);
        self::assertSame(['POST', 'https://api.resend.com/emails'], array_slice($requests[0], 0, 2));
        $options = $requests[0][2];
        self::assertSame(self::KEY, $options['auth_bearer']);
        self::assertSame($message->idempotencyId, $options['headers']['Idempotency-Key']);
        self::assertSame([
            'from'    => self::SENDER,
            'to'      => ['recipient@example.test'],
            'subject' => 'Invitation',
            'text'    => 'synthetic-private-text',
            'html'    => '<p>synthetic-private-html</p>',
            'headers' => [
                'Auto-Submitted'           => 'auto-generated',
                'X-Auto-Response-Suppress' => 'All',
                'Referrer-Policy'          => 'no-referrer'
            ]
        ], $options['json']);
        self::assertSame(0, $options['max_redirects']);
        self::assertSame(3.0, $options['max_connect_duration']);
        self::assertSame(5.0, $options['max_duration']);
        self::assertSame(['transport' => 'Resend HTTPS'], $adapter->__debugInfo());
        self::assertStringNotContainsString(self::KEY, print_r($adapter, true));
        self::assertStringNotContainsString(self::SENDER, print_r($adapter, true));
    }

    /**
     * Distinguishes a rejected message from uncertain or retryable responses
     *
     * @param integer                    $status
     * @param array<string, string>|null $body
     * @param CredentialDeliveryOutcome  $outcome
     */
    #[DataProvider('outcomes')]
    public function testClassifiesWithoutSurfacingProviderDetails(
        int $status,
        ?array $body,
        CredentialDeliveryOutcome $outcome
    ): void {
        $response = $this->createMock(ResponseInterface::class);
        $response->method('getStatusCode')->willReturn($status);
        if ($body === null) {
            $response->expects(self::never())->method('toArray');
        } else {
            $response->expects(self::once())->method('toArray')->with(false)->willReturn($body);
        }
        $response->expects(self::once())->method('cancel');
        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->expects(self::once())->method('request')->willReturn($response);
        $adapter = new ResendMailDelivery($httpClient, self::SENDER, self::KEY);

        self::assertSame($outcome, $adapter->deliver($this->message()));
    }

    /**
     * Supplies documented responses and ambiguous outcomes at the network boundary
     *
     * @return iterable<string, array{int, array<string, string>|null, CredentialDeliveryOutcome}>
     */
    public static function outcomes(): iterable
    {
        yield 'missing acceptance id' => [200, [], CredentialDeliveryOutcome::RETRYABLE_FAILURE];
        yield 'invalid acceptance id' => [200, ['id' => ' '], CredentialDeliveryOutcome::RETRYABLE_FAILURE];
        yield 'redirect' => [307, null, CredentialDeliveryOutcome::RETRYABLE_FAILURE];
        yield 'bad request' => [400, null, CredentialDeliveryOutcome::PERMANENT_FAILURE];
        yield 'invalid key' => [401, null, CredentialDeliveryOutcome::PERMANENT_FAILURE];
        yield 'sender rejected' => [403, ['name' => 'validation_error'], CredentialDeliveryOutcome::PERMANENT_FAILURE];
        yield 'quota rejection' => [403, ['name' => 'email_above_quota'], CredentialDeliveryOutcome::RETRYABLE_FAILURE];
        yield 'changed or concurrent idempotency conflict' => [409, null, CredentialDeliveryOutcome::RETRYABLE_FAILURE];
        yield 'validation' => [422, null, CredentialDeliveryOutcome::PERMANENT_FAILURE];
        yield 'rate limit' => [429, null, CredentialDeliveryOutcome::RETRYABLE_FAILURE];
        yield 'provider failure' => [503, null, CredentialDeliveryOutcome::RETRYABLE_FAILURE];
    }

    /**
     * Rejects missing key and invalid sender without echoing either setting
     */
    #[DataProvider('invalidConfiguration')]
    public function testRejectsInvalidSettings(string $sender, string $apiKey): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Configure a Resend sender mailbox and sending API key.');
        new ResendMailDelivery($this->createStub(HttpClientInterface::class), $sender, $apiKey);
    }

    /**
     * Supplies ordinary incomplete provider settings
     *
     * @return iterable<string, array{string, string}>
     */
    public static function invalidConfiguration(): iterable
    {
        yield 'missing key' => [self::SENDER, ''];
        yield 'invalid sender' => ['invalid sender', self::KEY];
    }

    /**
     * Constructs a synthetic private message
     */
    private function message(): MailMessage
    {
        return new MailMessage(
            ActivationDeliveryId::generate()->toString(),
            EmailAddress::fromString('recipient@example.test'),
            'Invitation',
            'synthetic-private-text',
            '<p>synthetic-private-html</p>'
        );
    }
}
