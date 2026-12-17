<?php

declare(strict_types=1);

namespace Fight\Tooling;

require_once __DIR__.'/Provider.php';
require_once __DIR__.'/Native.php';
spl_autoload_register(static function (string $class): void {
    $prefix = __NAMESPACE__.'\\';
    if (str_starts_with($class, $prefix)) {
        $name = substr($class, strlen($prefix));
        if (preg_match('/^[A-Z][A-Za-z]+$/D', $name) === 1 && is_file(__DIR__.'/'.$name.'.php')) {
            require __DIR__.'/'.$name.'.php';
        }
    }
});
