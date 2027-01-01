<?php

declare(strict_types=1);

use App\Adapter\CredentialDelivery\CanonicalCredentialLink;
use App\Adapter\Http\Web\ClientAssetManifest;
use App\Adapter\Http\Web\PublicRuntimeConfiguration;
use App\Adapter\Validation\PublicFormFiles;

try {
    require_once '/app/vendor/autoload.php';
    if ($argv[1] === 'nginx') {
        $origin = (string) getenv('APP_BROWSER_ORIGIN');
        // Validate against the same grammar before interpolating into NGINX configuration.
        new CanonicalCredentialLink($origin, '/activate');
        $authority = substr($origin, strlen('https://'));
        [$host, $port] = explode(':', $authority, 2) + [1 => '443'];
        echo strtr(file_get_contents('/etc/fight/nginx.conf'), [
            '@AUTHORITY@' => $authority,
            '@HOST@'      => $host,
            '@PORT@'      => $port
        ]);
        exit;
    }

    if (
        !in_array(getenv('APP_ENV'), ['staging', 'prod', 'production'], true)
        || !in_array(getenv('APP_SWAGGER_ALLOWED_ENVIRONMENTS'), [false, '[]'], true)
    ) {
        throw new RuntimeException();
    }

    // Keep the HTTP startup graph authoritative, including its DB and Resend checks.
    require '/app/bootstrap/app.php';
    if (
        $container->get(PublicRuntimeConfiguration::class)->appDebug
        || $container->get(ClientAssetManifest::class)->read() === null
        || !is_readable('/app/var/openapi/openapi.json')
        || !is_readable('/app/'.PublicFormFiles::DIRECTORY)
    ) {
        throw new RuntimeException();
    }
} catch (Throwable) {
    fwrite(STDERR, "Production startup refused. Check runtime settings, schema and packaged assets.\n");
    exit(1);
}
