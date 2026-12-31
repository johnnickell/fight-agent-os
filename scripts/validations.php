<?php

declare(strict_types=1);

use App\Adapter\Validation\PublicFormFiles;
use Fight\Common\Adapter\Validation\ValidationExporter;
use Slim\App;
use Slim\Psr7\Factory\ResponseFactory;

require dirname(__DIR__).'/vendor/autoload.php';

$mode = $_SERVER['argv'][1] ?? 'check';
if (count($_SERVER['argv']) > 2 || !in_array($mode, ['export', 'check'], true)) {
    fwrite(STDERR, "Usage: ./bin/validations [export|check]\n");
    exit(2);
}

try {
    $root = dirname(__DIR__);
    $app = new App(new ResponseFactory());
    require $root.'/config/routes/01-api-v1.php';
    $actions = [];
    foreach ($app->getRouteCollector()->getRoutes() as $route) {
        $callable = $route->getCallable();
        if (!is_string($callable) || !str_ends_with($callable, ':handle')) {
            throw new RuntimeException('An API route requires a declared Action handle method.');
        }
        $action = substr($callable, 0, -strlen(':handle'));
        if (!class_exists($action)) {
            throw new RuntimeException('An API route references an unknown Action.');
        }
        $actions[$action] = $action;
    }
    $directory = $root.'/'.PublicFormFiles::DIRECTORY;
    if (is_link($root.'/var') || is_link(dirname($directory))) {
        throw new RuntimeException('Validation output must use a private local directory.');
    }
    if ($mode === 'export') {
        ValidationExporter::export($actions, $directory);
    } else {
        ValidationExporter::check($actions, $directory);
    }
    fwrite(STDOUT, sprintf("Validation %s passed: %s\n", $mode, PublicFormFiles::DIRECTORY));
} catch (Throwable) {
    fwrite(STDERR, sprintf("Validation %s failed; retained output is not current proof.\n", $mode));
    exit(1);
}
