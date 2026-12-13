<?php

declare(strict_types=1);

namespace Fight\Runtime;

/**
 * Class DirectHttps
 *
 * Manages the main checkout's explicit direct localhost TLS flow
 */
final readonly class DirectHttps
{
    private const ORIGIN = 'https://localhost:18443';

    /**
     * Constructs DirectHttps
     *
     * Refuses linked checkout paths before direct TLS operations
     */
    public function __construct(private string $root)
    {
        Native::require(Installation::resolve($root)->main === $root, 'Direct HTTPS requires the main checkout');
    }

    /**
     * Runs a direct TLS operation on the main checkout
     */
    public function operate(string $action): void
    {
        $composeArguments = [$this->root.'/bin/runtime', 'docker', 'compose', '--profile', 'https'];
        if ($action === 'down') {
            $this->stop($composeArguments);

            return;
        }
        $directory = $this->root.'/var/https/certs';
        Native::require(Native::canonical($directory) === $directory && !is_link($directory), 'Aliased TLS directory');
        $certificatePath = $directory.'/localhost.pem';
        $privateKeyPath = $directory.'/localhost-key.pem';
        foreach ([$certificatePath, $privateKeyPath] as $path) {
            Native::require(!Native::exists($path) || (is_file($path) && !is_link($path)), 'Invalid TLS file path');
        }
        if ($action === 'setup') {
            $this->settings($composeArguments);
            $override = getenv('APP_BROWSER_ORIGIN');
            Native::require(
                $override === false || $override === self::ORIGIN,
                'Unset the shell APP_BROWSER_ORIGIN override before local HTTPS setup'
            );
            $environmentPath = $this->root.'/.env';
            $before = Native::read($environmentPath);
            $content = self::configured($before);
            Native::require(
                Native::text(['mkcert', '-version'], $this->root) === 'v1.4.4',
                'This local setup is qualified with mkcert v1.4.4'
            );
            echo "Enroll/reuse mkcert CA trust on this host; a system password prompt may appear.\n";
            echo "Only a localhost leaf is generated. The shared CA remains outside this repository.\n";
            Native::run(['mkcert', '-install'], $this->root);
            Native::mkdir($directory);
            Native::require(chmod(dirname($directory), 0700) && chmod($directory, 0700), 'Cannot protect TLS path');
            Native::run(
                ['mkcert', '-cert-file', $certificatePath, '-key-file', $privateKeyPath, 'localhost'],
                $this->root
            );
            Native::require(
                chmod($certificatePath, 0600) && chmod($privateKeyPath, 0600),
                'Cannot protect direct TLS files'
            );
            Native::require(
                !is_link($environmentPath) && Native::read($environmentPath) === $before,
                'TLS leaf created but .env changed'
            );
            Native::writePrivate($environmentPath, $content);
            echo "Updated only APP_BROWSER_ORIGIN in .env; existing key preserved.\n";
            echo "Ready. Start or refresh the complete stack with ./bin/up\n";

            return;
        }
        if ($action === 'status') {
            Native::require(
                ($this->settings($composeArguments)['APP_BROWSER_ORIGIN'] ?? null) === self::ORIGIN,
                'Local HTTPS requires APP_BROWSER_ORIGIN='.self::ORIGIN.'. Run ./bin/https setup or correct the origin.'
            );
            Native::run(['openssl', 'x509', '-in', $certificatePath, '-noout', '-subject', '-dates'], $this->root);
            Native::run([...$composeArguments, 'ps', 'https', 'https_php'], $this->root);
            Ingress::probe($this->root, self::ORIGIN, [], false, retry: false);
            echo "HTTPS root and CSRF bootstrap verified with the curl client's trust store: ".self::ORIGIN."\n";

            return;
        }
        $this->stop($composeArguments);
        if ($action === 'remove') {
            foreach ([$certificatePath, $privateKeyPath] as $path) {
                Native::require(!file_exists($path) || unlink($path), 'Cannot remove direct TLS leaf/key');
            }
            echo "Removed local leaf files. Preserved .env, databases and shared mkcert CA trust.\n";
            echo "For explicit GLOBAL trust removal, review mkcert -uninstall; it affects other projects.\n";
        }
    }

    /**
     * Changes only the origin and refuses dotenv syntax this tool cannot preserve
     */
    private static function configured(string $before): string
    {
        $failure = 'HTTPS setup supports only single-line .env assignments and comments; inspect .env privately.';
        Native::require(preg_match('//u', $before) === 1, $failure);
        $lines = [];
        $quoted = <<<'REGEX'
~^(?:'(?:[^'\\\r\n]|\\[^\r\n])*'|"(?:[^"\\\r\n]|\\[^\r\n])*")[ \t]*(?:#.*)?$~D
REGEX;
        foreach (explode("\n", $before) as $line) {
            $check = str_ends_with($line, "\r") ? substr($line, 0, -1) : $line;
            $trimmed = trim($check, " \t");
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                $lines[] = $line;
                continue;
            }
            $assignment = '/^[ \t]*(?:export[ \t]+)?([A-Za-z_][A-Za-z0-9_]*)[ \t]*=[ \t]*(.*)$/D';
            Native::require(preg_match($assignment, $check, $match) === 1, $failure);
            $value = ltrim($match[2]);
            if (str_starts_with($value, "'") || str_starts_with($value, '"')) {
                Native::require(preg_match($quoted, $value) === 1, $failure);
            }
            if ($match[1] !== 'APP_BROWSER_ORIGIN') {
                $lines[] = $line;
            }
        }
        $content = implode("\n", $lines);

        if ($content !== '' && !str_ends_with($content, "\n")) {
            $content .= "\n";
        }

        return $content.'APP_BROWSER_ORIGIN='.self::ORIGIN."\n";
    }

    /**
     * Validates the effective settings without printing secrets from Compose or dotenv
     *
     * @phpstan-param list<string> $composeArguments
     * @return array<string,mixed>
     */
    private function settings(array $composeArguments): array
    {
        $environmentPath = $this->root.'/.env';
        Native::require(
            is_file($environmentPath) && !is_link($environmentPath),
            'Create a regular .env file before HTTPS setup'
        );
        Native::text(['git', 'check-ignore', '--quiet', '.env'], $this->root);
        $model = Native::query([...$composeArguments, 'config', '--format', 'json'], $this->root);
        $settings = $model['services']['https_php']['environment'] ?? [];
        $secrets = $this->root.'/var/runtime/secrets/application.json';
        if (is_file($secrets)) {
            Native::require(Native::canonical($secrets) === $secrets, 'Aliased application settings refused');
            $settings = array_replace($settings, json_decode(Native::read($secrets), true, flags: JSON_THROW_ON_ERROR));
        }
        $mac = $settings['APP_CSRF_MAC_KEY'] ?? null;
        Native::require(
            is_string($mac) && preg_match('/^(?:[0-9a-f]{2}){32,}$/D', $mac) === 1,
            'Configure a valid independent APP_CSRF_MAC_KEY before HTTPS setup'
        );

        return $settings;
    }

    /**
     * Removes only the direct TLS services after stopping them
     *
     * @phpstan-param list<string> $composeArguments
     */
    private function stop(array $composeArguments): void
    {
        Native::run([...$composeArguments, 'stop', 'https', 'https_php'], $this->root);
        Native::run([...$composeArguments, 'rm', '--force', 'https', 'https_php'], $this->root);
    }
}
