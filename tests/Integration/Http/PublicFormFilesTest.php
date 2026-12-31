<?php

declare(strict_types=1);

namespace Tests\Integration\Http;

use App\Adapter\Validation\PublicFormFiles;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Verifies reads from an installed private forms directory
 */
final class PublicFormFilesTest extends TestCase
{
    private string $directory;
    private string $file;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->directory = realpath(sys_get_temp_dir()).'/public-form-'.bin2hex(random_bytes(8));
        mkdir($this->directory, 0700);
        $this->file = $this->directory.'/sample.validations.json';
    }

    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        if (is_link($this->file) || is_file($this->file)) {
            unlink($this->file);
        }
        rmdir($this->directory);
    }

    /**
     * Reads the named artifact without returning it for a different name
     */
    public function test_reads_only_the_requested_file(): void
    {
        file_put_contents($this->file, self::form());
        $files = new PublicFormFiles($this->directory);

        self::assertSame('sample', $files->find('sample')['form_name'] ?? null);
        self::assertNull($files->find('other'));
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
     * Refuses a symlink instead of treating it as an absent form or following it
     */
    public function test_rejects_symlinked_file(): void
    {
        symlink($this->directory.'/missing', $this->file);
        $this->expectException(RuntimeException::class);
        (new PublicFormFiles($this->directory))->find('sample');
    }

    /**
     * Rejects a file larger than the reader's byte limit
     */
    public function test_rejects_oversized_file(): void
    {
        file_put_contents($this->file, str_pad(self::form(), 262145));
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Public validation file unavailable.');
        (new PublicFormFiles($this->directory))->find('sample');
    }

    /**
     * Supplies one installed form in the published artifact format
     */
    private static function form(): string
    {
        return str_replace('REVISION', str_repeat('a', 64), <<<'JSON'
            {"schema_version":1,"revision":"REVISION","form_name":"sample","fields":{
                "code":{"client_field":"code","rules":[
                    {"type":"Required","args":[],"message":"Code is required.","depends_on":[]}
                ]}
            }}
            JSON);
    }
}
