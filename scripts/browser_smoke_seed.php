<?php

declare(strict_types=1);

use App\Adapter\Console\SafeConsoleApplication;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

require dirname(__DIR__).'/vendor/autoload.php';
$container = require dirname(__DIR__).'/config/services.php';
$application = $container->get(SafeConsoleApplication::class);
$application->setAutoExit(false);
$output = new BufferedOutput();
$status = $application->run(new ArrayInput([
    'command'   => 'access:bootstrap:admin',
    'email'     => 'browser-smoke@example.test',
    '--confirm' => true
]), $output);
if ($status !== 0) {
    fwrite(STDERR, $output->fetch());
    exit($status);
}
exit($application->run(new ArrayInput([
    'command'    => 'credential:delivery',
    'operation'  => 'run',
    '--internal' => true
]), $output));
