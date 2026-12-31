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
    private string $directory;
    private string $file;

    /**
     * Creates the private fixture directory
     */
    protected function setUp(): void
    {
        $this->directory = realpath(sys_get_temp_dir()).'/public-form-'.bin2hex(random_bytes(8));
        mkdir($this->directory, 0700);
        $this->file = $this->directory.'/sample.validations.json';
    }

    /**
     * Removes only this test's own files
     */
    protected function tearDown(): void
    {
        if (is_link($this->file) || is_file($this->file)) {
            unlink($this->file);
        }
        rmdir($this->directory);
    }

    /**
     * Looks up only the file belonging to a canonical name
     */
    public function test_reads_one_form_and_ignores_other_names(): void
    {
        $files = new PublicFormFiles($this->directory);
        file_put_contents($this->file, self::form());

        $response = $this->action()->handle(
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
        $this->action()->handle(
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
     * Treats an absent directory as an installation failure
     */
    public function test_rejects_missing_directory(): void
    {
        $this->expectException(RuntimeException::class);
        (new PublicFormFiles($this->directory.'/missing'))->find('sample');
    }

    /**
     * Refuses symlinked files rather than reading a different artifact
     */
    public function test_rejects_symlinked_file(): void
    {
        symlink($this->directory.'/missing', $this->file);
        $this->expectException(RuntimeException::class);
        (new PublicFormFiles($this->directory))->find('sample');
    }

    /**
     * Fails closed on damaged or unsupported artifacts
     */
    #[DataProvider('invalidFiles')]
    public function test_rejects_invalid_files(string $bytes): void
    {
        file_put_contents($this->file, $bytes);
        $this->expectException(RuntimeException::class);
        (new PublicFormFiles($this->directory))->find('sample');
    }

    /**
     * Supplies malformed per-form files, not exporter test cases
     *
     * @return iterable<string, array{string}>
     */
    public static function invalidFiles(): iterable
    {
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
     * Builds the read Action around the private fixture directory
     */
    private function action(): ReadValidationAction
    {
        return new ReadValidationAction(
            new PublicFormFiles($this->directory),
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
