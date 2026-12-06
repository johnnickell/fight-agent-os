<?php

declare(strict_types=1);

namespace App\Adapter\Installation;

use SplFileInfo;
use Symfony\Component\Process\Exception\RuntimeException;
use Symfony\Component\Process\Process;
use UnexpectedValueException;

/**
 * Class ReadOnlyGitConfig
 *
 * Decodes bounded raw config without discovering a repository, following includes or resolving URLs
 */
final readonly class ReadOnlyGitConfig
{
    private Process $decoderTemplate;

    /**
     * Constructs ReadOnlyGitConfig
     *
     * Selects the trusted decoder at composition, never from observed configuration or a request
     */
    public function __construct(
        private SplFileInfo $decoder = new SplFileInfo('/usr/local/bin/git'),
        ?Process $decoderTemplate = null
    ) {
        // No process is started here. -i removes ambient settings; stdin supplies only raw config bytes.
        $this->decoderTemplate = $decoderTemplate ?? new Process(
            ['/usr/bin/env', '-i', 'LC_ALL=C', $decoder->getPathname(), '--git-dir=/dev/null', '--no-pager',
                'config', '--no-includes', '--file', '-', '--null', '--list'],
            '/',
            timeout: 2.0
        );
    }

    /**
     * Checks for the fixed Git binary in the trusted runtime image
     */
    public function available(): bool
    {
        return $this->decoder->isFile() && $this->decoder->isExecutable();
    }

    /**
     * Returns only fields needed by checkout observation; never returns raw marker bytes
     *
     * @return array{markers: int, worktreeConfig: bool,
     *     remotes: list<array{name: string, kind: 'url'|'pushurl', locator: string}>}
     */
    public function inspect(string $contents, bool $worktree = false): array
    {
        if (strlen($contents) > 16384 || str_contains($contents, "\0")) {
            throw new UnexpectedValueException();
        }
        $process = clone $this->decoderTemplate;
        $process->setInput($contents);
        $bytes = 0;
        try {
            $exit = $process->run(static function (string $type, string $chunk) use (&$bytes): void {
                $bytes += strlen($chunk);
                if ($type === Process::ERR || $bytes > 65536) {
                    throw new UnexpectedValueException();
                }
            });
            if ($exit !== 0) {
                throw new UnexpectedValueException();
            }

            return self::fields($process->getOutput(), $worktree);
        } catch (RuntimeException) {
            throw new UnexpectedValueException();
        } finally {
            $process->stop(0);
        }
    }

    /**
     * Projects exact key cardinality and supported, unexpanded remote locators
     *
     * @return array{markers: int, worktreeConfig: bool,
     *     remotes: list<array{name: string, kind: 'url'|'pushurl', locator: string}>}
     */
    private static function fields(string $output, bool $worktree): array
    {
        $fields = ['markers' => 0, 'worktreeConfig' => false, 'remotes' => []];
        if ($output === '') {
            return $fields;
        }
        if (!str_ends_with($output, "\0")) {
            throw new UnexpectedValueException();
        }
        foreach (explode("\0", substr($output, 0, -1)) as $entry) {
            [$key, $value] = array_pad(explode("\n", $entry, 2), 2, null);
            if ($key === 'fightagentos.checkoutlink') {
                ++$fields['markers'];
            } elseif ($key === 'extensions.worktreeconfig' && !$worktree && $value === 'true') {
                $fields['worktreeConfig'] = true;
            } elseif (
                str_starts_with($key, 'include.') || str_starts_with($key, 'includeif.')
                || str_starts_with($key, 'extensions.') || str_starts_with($key, 'url.')
                || $key === 'core.worktree' || ($key === 'core.bare' && $value !== 'false')
                || ($key === 'core.repositoryformatversion' && $value !== '0' && $value !== '1')
            ) {
                throw new UnexpectedValueException();
            } elseif (preg_match('/\Aremote\.(.+)\.(url|pushurl)\z/', $key, $match) === 1) {
                if ($worktree || $value === null || count($fields['remotes']) >= 32) {
                    throw new UnexpectedValueException();
                }
                $fields['remotes'][] = [
                    'name' => $match[1], 'kind' => $match[2] === 'url' ? 'url' : 'pushurl', 'locator' => $value
                ];
            } elseif (str_starts_with($key, 'remote.') && str_ends_with($key, '.promisor')) {
                throw new UnexpectedValueException();
            }
        }

        return $fields;
    }
}
