<?php

declare(strict_types=1);

use App\Adapter\Installation\ApprovedRootAccess;
use App\Adapter\Installation\BoundedHttpBody;
use App\Adapter\Installation\DatabaseCapabilityCheck;
use App\Adapter\Persistence\PostgresConnection;
use App\Application\Installation\CapabilityReason;

require dirname(__DIR__).'/vendor/autoload.php';

try {
    $capability = $argv[1] ?? '';
    $httpUrl = match ($capability) {
        'https_ingress' => (string) getenv('APP_BROWSER_ORIGIN').'/',
        'planning_storage' => 'http://seaweedfs:8333/',
        'mailpit' => 'http://mailcatcher:8025/readyz',
        default => null,
    };
    if ($httpUrl !== null) {
        $retainBody = $capability === 'planning_storage';
        $body = new BoundedHttpBody($retainBody);
        $curl = curl_init($httpUrl);
        $options = [
            CURLOPT_PROTOCOLS_STR  => 'http,https',
            CURLOPT_PROXY          => '',
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT_MS     => 1250,
            CURLOPT_MAXFILESIZE    => BoundedHttpBody::LIMIT,
            CURLOPT_WRITEFUNCTION  => static fn(CurlHandle $handle, string $chunk): int => $body->write($chunk)
        ];
        if ($curl === false || !curl_setopt_array($curl, $options)) {
            exit(255);
        }
        if (curl_exec($curl) === false) {
            exit($body->exceededLimit() ? CURLE_FILESIZE_EXCEEDED : curl_errno($curl));
        }
        $type = (string) curl_getinfo($curl, CURLINFO_CONTENT_TYPE);
        if (strlen($type) > 255 || strpbrk($type, "\r\n") !== false) {
            exit(CURLE_WEIRD_SERVER_REPLY);
        }
        if ($retainBody) {
            echo $body->contents(), "\n";
        }
        echo curl_getinfo($curl, CURLINFO_RESPONSE_CODE), ' ', $type;
        exit;
    }
    if ($capability === 'approved_roots') {
        echo json_encode(new ApprovedRootAccess()->observe(), JSON_THROW_ON_ERROR);
        exit;
    }
    $url = getenv('DATABASE_URL');
    if ($url === false || $url === '') {
        echo CapabilityReason::NOT_CONFIGURED->value;
        exit;
    }
    $connection = PostgresConnection::fromUrl($url);
    $check = new DatabaseCapabilityCheck();
    echo match ($capability) {
        'postgresql' => $check->version($connection),
        'migrations' => $check->migrations(
            $connection,
            glob(dirname(__DIR__).'/database/migrations/Version*.php')
        )->value,
        default => CapabilityReason::UNSUPPORTED->value,
    };
} catch (Throwable) {
    // Never serialize paths, connection URLs, SQL, exceptions or stack traces across the process boundary.
    exit(255);
}
