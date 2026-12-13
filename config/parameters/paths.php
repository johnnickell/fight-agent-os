<?php

declare(strict_types=1);

use Fight\Common\Application\Service\Container;

return static function (Container $container): void {
    $rootDirectory = dirname(__DIR__, 2);
    $container['app.project_dir'] = $rootDirectory;
    $container['app.bin_dir'] = sprintf('%s/bin', $rootDirectory);
    $container['app.bootstrap_dir'] = sprintf('%s/bootstrap', $rootDirectory);
    $container['app.config_dir'] = sprintf('%s/config', $rootDirectory);
    $container['app.etc_dir'] = sprintf('%s/etc', $rootDirectory);
    $container['app.planning_dir'] = sprintf('%s/planning', $rootDirectory);
    $container['app.public_dir'] = sprintf('%s/public', $rootDirectory);
    $container['app.scripts_dir'] = sprintf('%s/scripts', $rootDirectory);
    $container['app.src_dir'] = sprintf('%s/src', $rootDirectory);
    $container['app.tests_dir'] = sprintf('%s/tests', $rootDirectory);
    $container['app.templates_dir'] = sprintf('%s/templates', $rootDirectory);
    $container['app.vendor_dir'] = sprintf('%s/vendor', $rootDirectory);
    $container['app.storage_dir'] = sprintf('%s/var/storage', $rootDirectory);
    $databaseUrl = getenv('DATABASE_URL');
    if ($databaseUrl === false || $databaseUrl === '') {
        throw new RuntimeException('DATABASE_URL must be configured.');
    }

    $container['app.database_url'] = $databaseUrl;
};
