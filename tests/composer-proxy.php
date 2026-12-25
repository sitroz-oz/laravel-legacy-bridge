<?php

/**
 * Runs Composer for tests/e2e.php.
 *
 * Composer may need a newer PHP than the tested Laravel, so Composer scripts are off
 * and what they do for Laravel is done here with the right PHP.
 */

$arguments = array_slice($argv, 1);
$composer = getenv('LARABRIDGE_E2E_COMPOSER');
$php = getenv('LARABRIDGE_E2E_PHP');

function execute(array $command)
{
    return proc_close(proc_open($command, [STDIN, STDOUT, STDERR], $pipes, null, null, ['bypass_shell' => true]));
}

$changesVendor = in_array($arguments[0], ['install', 'update', 'require', 'remove'], true);
if ($changesVendor || $arguments[0] === 'create-project') {
    $arguments[] = '--no-scripts';
}

$code = execute(array_merge([PHP_BINARY, $composer], $arguments));

if ($code === 0 && $changesVendor) {
    foreach (['packages', 'services', 'config', 'compiled'] as $cache) {
        @unlink("bootstrap/cache/$cache.php");
    }
    if (is_file('vendor/laravel/framework/src/Illuminate/Foundation/Console/PackageDiscoverCommand.php')) {
        $code = execute([$php, 'artisan', 'package:discover']);
    }
}

exit($code);
