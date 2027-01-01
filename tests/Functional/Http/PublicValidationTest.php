<?php

declare(strict_types=1);

namespace Tests\Functional\Http;

use App\Adapter\Validation\PublicFormFiles;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;
use Tests\Support\ApiContract;

/**
 * Proves the real public metadata and submission boundaries for the routed account Actions
 */
final class PublicValidationTest extends TestCase
{
    private TestHandler $failureRecords;

    /**
     * Reads the installed metadata anonymously without exposing private fields
     *
     * @param string             $name
     * @param array<int, string> $fields
     */
    #[DataProvider('forms')]
    public function test_that_published_account_forms_match_the_api_contract(string $name, array $fields): void
    {
        $response = $this->request('GET', '/api/v1/validations/'.$name);
        ApiContract::assertValidation($response, 200);
        $data = json_decode((string) $response->getBody(), true, 32, JSON_THROW_ON_ERROR)['data'];
        self::assertSame(1, $data['schema_version']);
        self::assertSame($name, $data['form_name']);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $data['revision']);
        self::assertSame($fields, array_keys($data['fields']));
        self::assertFalse($response->hasHeader('Set-Cookie'));
    }

    /**
     * Lists the observable forms and fields, not their rules or messages
     *
     * @return iterable<string, array{string, list<string>}>
     */
    public static function forms(): iterable
    {
        yield 'login' => ['login', ['email', 'password']];
        yield 'activation' => ['invitation_activation', ['password', 'password_confirmation']];
        yield 'reset request' => ['password_reset_request', ['email']];
        yield 'reset completion' => ['password_reset_completion', ['password', 'password_confirmation']];
        yield 'password change' => ['password_change', ['current_password', 'password', 'password_confirmation']];
    }

    /**
     * Returns the same confirmation feedback as the GET for an ordinary rejected submission
     */
    public function test_that_rejected_confirmation_uses_the_published_message(): void
    {
        $schemaResponse = $this->request('GET', '/api/v1/validations/invitation_activation');
        self::assertSame(200, $schemaResponse->getStatusCode());
        $data = json_decode((string) $schemaResponse->getBody(), true, 32, JSON_THROW_ON_ERROR)['data'];
        $confirmation = $data['fields']['password_confirmation'];
        self::assertSame('passwordConfirmation', $confirmation['client_field']);
        $same = array_column($confirmation['rules'], null, 'type')['Same'];
        self::assertSame(['password'], $same['depends_on']);
        $response = $this->request('POST', '/api/v1/auth/activate', json_encode([
            'user_id'               => UserId::generate()->toString(),
            'credential'            => 'fixture-credential',
            'password'              => 'fixture-new-password',
            'password_confirmation' => 'fixture-mismatched-password'
        ], JSON_THROW_ON_ERROR), ['Content-Type' => 'application/json']);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame(
            ['body.password_confirmation' => [$same['message']]],
            json_decode((string) $response->getBody(), true, 32, JSON_THROW_ON_ERROR)['data']['fields']
        );
    }

    /**
     * Keeps a server-only email failure generic even on a field with exported rules
     */
    public function test_that_unpublished_email_format_does_not_leak_as_a_public_rule(): void
    {
        $response = $this->request(
            'POST',
            '/api/v1/auth/password-reset',
            '{"email":"not-an-email"}',
            ['Content-Type' => 'application/json']
        );

        self::assertSame(400, $response->getStatusCode());
        self::assertSame(
            ['body.email' => ['Invalid value.']],
            json_decode((string) $response->getBody(), true, 32, JSON_THROW_ON_ERROR)['data']['fields']
        );
    }

    /**
     * Rejects unknown or invalid names and unsupported methods
     */
    #[DataProvider('rejections')]
    public function test_that_public_input_rejections_are_safe(string $method, string $path, int $status): void
    {
        $response = $this->request($method, $path);
        if ($method === 'GET') {
            ApiContract::assertValidation($response, $status);
        } else {
            ApiContract::assertRoutingFailure($response, $status, 'MethodNotAllowed');
        }
        self::assertFalse($response->hasHeader('Set-Cookie'));
    }

    /**
     * Supplies invalid and unknown path inputs to the actual route
     *
     * @return iterable<string, array{string, string, int}>
     */
    public static function rejections(): iterable
    {
        yield 'unknown' => ['GET', '/api/v1/validations/unlisted', 404];
        yield 'uppercase' => ['GET', '/api/v1/validations/BadName', 400];
        yield 'too long' => ['GET', '/api/v1/validations/'.str_repeat('a', 65), 400];
        yield 'dot traversal' => ['GET', '/api/v1/validations/..%2Fprivate', 404];
        yield 'encoded separator' => ['GET', '/api/v1/validations/sample%2Fform', 404];
        yield 'wrong method' => ['POST', '/api/v1/validations/login', 405];
    }

    /**
     * Keeps installation failures out of the HTTP body and logs
     */
    public function test_that_an_unavailable_validation_directory_returns_a_safe_failure(): void
    {
        $directory = sys_get_temp_dir().'/missing-validations-'.bin2hex(random_bytes(8));
        $response = $this->request('GET', '/api/v1/validations/login', formDirectory: $directory);
        ApiContract::assertValidation($response, 500);
        self::assertSame('Internal server error.', json_decode((string) $response->getBody(), true)['message']);
        self::assertFalse($response->hasHeader('Set-Cookie'));
        self::assertCount(1, $this->failureRecords->getRecords());
        self::assertSame([
            'http_status'    => 500,
            'exception_type' => RuntimeException::class
        ], $this->failureRecords->getRecords()[0]->context);
        self::assertSame(Level::Error, $this->failureRecords->getRecords()[0]->level);
        self::assertStringNotContainsString($directory, $this->failureRecords->getRecords()[0]->message);
    }

    /**
     * Rejects extra request input without changing the public read exemption
     */
    public function test_that_request_body_and_query_are_not_accepted(): void
    {
        $body = $this->request('GET', '/api/v1/validations/login', 'fixture', ['Content-Type' => 'text/plain']);
        ApiContract::assertValidation($body, 400);
        self::assertSame('fail', json_decode((string) $body->getBody(), true)['status']);
        $query = $this->request('GET', '/api/v1/validations/login?extra=value');
        ApiContract::assertValidation($query, 400);
        self::assertSame('fail', json_decode((string) $query->getBody(), true)['status']);
    }

    /**
     * Sends a real request through the installed Slim routes
     *
     * @param string                $method
     * @param string                $path
     * @param string                $body
     * @param array<string, string> $headers
     * @param string|null           $formDirectory
     */
    private function request(
        string $method,
        string $path,
        string $body = '',
        array $headers = [],
        ?string $formDirectory = null
    ): ResponseInterface {
        $app = require dirname(__DIR__, 3).'/bootstrap/app.php';
        $this->failureRecords = new TestHandler(Level::Error);
        $app->getContainer()?->get('http.failure.logger')->setHandlers([$this->failureRecords]);
        if ($formDirectory !== null) {
            $app->getContainer()?->set(PublicFormFiles::class, static fn (): PublicFormFiles =>
                new PublicFormFiles($formDirectory));
        }
        $request = (new ServerRequestFactory())->createServerRequest($method, 'https://agent-os.test'.$path)
            ->withBody((new StreamFactory())->createStream($body));
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        return $app->handle($request);
    }
}
