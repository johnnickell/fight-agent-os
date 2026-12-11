<?php

declare(strict_types=1);

use Deptrac\Deptrac\Contract\Config\Collector\BoolConfig;
use Deptrac\Deptrac\Contract\Config\Collector\ClassLikeConfig;
use Deptrac\Deptrac\Contract\Config\Collector\DirectoryConfig;
use Deptrac\Deptrac\Contract\Config\Collector\PhpInteralConfig;
use Deptrac\Deptrac\Contract\Config\DeptracConfig;
use Deptrac\Deptrac\Contract\Config\Layer;
use Deptrac\Deptrac\Contract\Config\Ruleset;

return static function (DeptracConfig $config): void {
    $configuredPaths = getenv('DEPTRAC_PATHS');
    $defaultPaths = [__DIR__.'/src', __DIR__.'/config', __DIR__.'/bootstrap', __DIR__.'/public', __DIR__.'/scripts'];
    $paths = $configuredPaths === false || $configuredPaths === '' ? $defaultPaths : array_map(
        static fn (string $path): string => str_starts_with($path, '/') ? $path : __DIR__.'/'.$path,
        explode(PATH_SEPARATOR, $configuredPaths)
    );

    // Vendor is not scanned as source. Use Composer's optimized class map to identify actual PSR interfaces.
    $classMap = require __DIR__.'/vendor/composer/autoload_classmap.php';
    $psrInterfaces = [];
    foreach (array_keys($classMap) as $class) {
        if (is_string($class) && str_starts_with($class, 'Psr\\') && interface_exists($class)) {
            $psrInterfaces[] = $class;
        }
    }
    if ($psrInterfaces === []) {
        throw new RuntimeException('PSR interfaces are missing from the optimized Composer class map.');
    }
    $psrInterface = ClassLikeConfig::create('^(?:'.implode('|', $psrInterfaces).')$');

    $config
        ->paths(...$paths)
        ->layers(
            $domain = Layer::withName('Agent OS Domain')->collectors(
                ClassLikeConfig::create('^App\\Domain\\')
            ),
            $application = Layer::withName('Agent OS Application')->collectors(
                ClassLikeConfig::create('^App\\Application\\')
            ),
            $adapter = Layer::withName('Agent OS Adapter')->collectors(
                ClassLikeConfig::create('^App\\Adapter\\')
            ),
            $composition = Layer::withName('Composition')->collectors(
                DirectoryConfig::create('^'.preg_quote(__DIR__, '/').'/(?:config|bootstrap|public|scripts)/')
            ),
            $accessControlDomain = Layer::withName('Access Control Domain')->collectors(
                ClassLikeConfig::create('^Fight\\AccessControl\\Domain\\')
            ),
            $accessControlApplication = Layer::withName('Access Control Application')->collectors(
                ClassLikeConfig::create('^Fight\\AccessControl\\Application\\')
            ),
            $accessControlAdapter = Layer::withName('Access Control Adapter')->collectors(
                ClassLikeConfig::create('^Fight\\AccessControl\\Adapter\\')
            ),
            $common = Layer::withName('Fight Common')->collectors(ClassLikeConfig::create('^Fight\\Common\\')),
            $psr = Layer::withName('PSR interfaces')->collectors($psrInterface),
            $infrastructure = Layer::withName('Infrastructure')->collectors(
                ClassLikeConfig::create(
                    '^(?:cebe|Doctrine|GuzzleHttp|JsonSchema|Lcobucci|League|Monolog|OpenApi|Slim|Symfony|Twig)\\'
                ),
                BoolConfig::create([ClassLikeConfig::create('^Psr\\')], [$psrInterface])
            ),
            $phpInternals = Layer::withName('PHP internals')->collectors(
                PhpInteralConfig::create('.*')
            )
        )
        ->rulesets(
            Ruleset::forLayer($domain)->accesses(
                $domain,
                $accessControlDomain,
                $common,
                $phpInternals
            ),
            Ruleset::forLayer($application)->accesses(
                $application,
                $domain,
                $accessControlDomain,
                $accessControlApplication,
                $common,
                $psr,
                $phpInternals
            ),
            Ruleset::forLayer($adapter)->accesses(
                $adapter,
                $application,
                $domain,
                $accessControlDomain,
                $accessControlApplication,
                $accessControlAdapter,
                $common,
                $psr,
                $infrastructure,
                $phpInternals
            ),
            Ruleset::forLayer($composition)->accesses(
                $domain,
                $application,
                $adapter,
                $accessControlDomain,
                $accessControlApplication,
                $accessControlAdapter,
                $common,
                $psr,
                $infrastructure,
                $phpInternals
            ),
            Ruleset::forLayer($accessControlDomain),
            Ruleset::forLayer($accessControlApplication),
            Ruleset::forLayer($accessControlAdapter),
            Ruleset::forLayer($common),
            Ruleset::forLayer($psr),
            Ruleset::forLayer($infrastructure),
            Ruleset::forLayer($phpInternals)
        )
        ->cacheFile(__DIR__.'/var/cache/deptrac.cache');
};
