<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use App\Adapter\Http\Action\Api\V1\Validations\ReadValidationAction;
use App\Adapter\Http\Responder\Api\V1\Validations\ReadValidationResponder;
use App\Adapter\Validation\PublicFormFiles;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Slim\Exception\HttpBadRequestException;
use Slim\Exception\HttpNotFoundException;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;

/**
 * Verifies the private file reader's lookup and rejection behavior
 */
final class PublicFormFilesTest extends TestCase
{
    /**
     * Looks up only the file belonging to a canonical name
     */
    public function test_reads_one_form_and_ignores_other_names(): void
    {
        $files = new PublicFormFiles(static fn (string $name): ?string => $name === 'sample' ? self::form() : null);

        $response = $this->action($files)->handle(
            (new ServerRequestFactory())->createServerRequest('GET', '/api/v1/validations/sample'),
            (new ResponseFactory())->createResponse(),
            ['form_name' => 'sample']
        );
        $schema = json_decode((string) $response->getBody(), true, 32, JSON_THROW_ON_ERROR)['data'];
        self::assertSame(200, $response->getStatusCode());
        self::assertSame(str_repeat('a', 64), $schema['revision']);
        self::assertSame('Code is required.', $schema['fields']['code']['rules'][0]['message']);
        self::assertSame(['code'], $schema['fields']['confirmation']['rules'][0]['depends_on']);
        self::assertNull($files->find('other'));
    }

    /**
     * Rejects malformed names before consulting the artifact source
     */
    public function test_malformed_name_does_not_reach_source(): void
    {
        $files = new PublicFormFiles(static fn () => self::fail('Malformed name reached the source.'));

        self::assertNull($files->find('Sample'));
    }

    /**
     * Maps malformed and unknown names to different HTTP outcomes
     *
     * @param string $name
     * @param string $exception
     *
     * @phpstan-param class-string<\Throwable> $exception
     */
    #[DataProvider('unknownNames')]
    public function test_distinguishes_malformed_and_unknown_form_names(string $name, string $exception): void
    {
        $this->expectException($exception);
        $this->action(new PublicFormFiles(static fn (): ?string => null))->handle(
            (new ServerRequestFactory())->createServerRequest('GET', '/api/v1/validations/'.$name),
            (new ResponseFactory())->createResponse(),
            ['form_name' => $name]
        );
    }

    /**
     * Supplies the expected outcomes for single-form lookups
     *
     * @return iterable<string, array{string, class-string<\Throwable>}>
     */
    public static function unknownNames(): iterable
    {
        yield 'malformed' => ['Malformed', HttpBadRequestException::class];
        yield 'unknown' => ['unlisted', HttpNotFoundException::class];
    }

    /**
     * Fails closed on damaged or unsupported artifacts
     */
    #[DataProvider('invalidFiles')]
    public function test_rejects_invalid_files(string|false $bytes): void
    {
        $this->expectException(RuntimeException::class);
        (new PublicFormFiles(static fn (): string|false => $bytes))->find('sample');
    }

    /**
     * Supplies malformed per-form files, not exporter test cases
     *
     * @return iterable<string, array{string|false}>
     */
    public static function invalidFiles(): iterable
    {
        yield 'read failed' => [false];
        yield 'oversized' => [str_repeat(' ', 262145)];
        yield 'invalid JSON' => ['{'];
        yield 'wrong name' => [str_replace('sample', 'other', self::form())];
        yield 'bad revision' => [str_replace(str_repeat('a', 64), 'invalid', self::form())];
        yield 'bad field' => [str_replace('client_field', 'unknown_key', self::form())];
        yield 'bad message' => [str_replace('Code is required.', '<unexpected>', self::form())];
        yield 'unsupported rule' => [str_replace('Required', 'Regex', self::form())];
        yield 'missing comparison peer' => [str_replace('"args":["code"]', '"args":["other"]', self::form())];
    }

    /**
     * Builds the read Action around the in-memory fixture source
     */
    private function action(PublicFormFiles $files): ReadValidationAction
    {
        return new ReadValidationAction(
            $files,
            new ReadValidationResponder(new JSendResponseFactory(new ResponseFactory(), new StreamFactory()))
        );
    }

    /**
     * Supplies a versioned file in the exporter's wire format
     */
    private static function form(): string
    {
        return str_replace('REVISION', str_repeat('a', 64), <<<'JSON'
            {"schema_version":1,"revision":"REVISION","form_name":"sample","fields":{
                "code":{"client_field":"code","rules":[
                    {"type":"Required","args":[],"message":"Code is required.","depends_on":[]},
                    {"type":"Type","args":["string"],"message":"Enter text.","depends_on":[]},
                    {"type":"MinLength","args":["2"],"message":"Enter two characters.","depends_on":[]}
                ]},
                "confirmation":{"client_field":"confirmation","rules":[
                    {"type":"Same","args":["code"],"message":"Codes must match.","depends_on":["code"]}
                ]}
            }}
            JSON);
    }
}
