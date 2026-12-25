<?php

/**
 * Checks of the bootstrap/app.php patcher. Runs on every supported PHP: php tests/app-file.php
 */

require __DIR__.'/../src/Console/AppFile.php';

use Sitroz\LaraBridge\Console\AppFile;

$classic = "<?php\n\n\$app = new Application(\n    realpath(__DIR__.'/../')\n);\n\n/*\n| return \$app;\n*/\n\nreturn \$app;\n";
$configure = "<?php\n\nuse Illuminate\\Foundation\\Application;\n\nreturn Application::configure(basePath: dirname(__DIR__))\n"
    ."    ->withMiddleware(function (Middleware \$middleware) {\n        return \"{\$x}\";\n    })->create();\n";

$files = [
    'classic' => $classic,
    'classic without a new line at the end' => rtrim($classic),
    'classic in one line' => "<?php \$app = make(); return \$app;",
    'configure' => $configure,
    'configure without a new line at the end' => rtrim($configure),
    'configure assigned to $app' => str_replace('return Application', '$app = Application', $configure)."\nreturn \$app;\n",
    'other variable' => "<?php\n\$application = make();\nreturn \$application;\n",
];
$failed = 0;

function same($name, $expected, $actual)
{
    global $failed;

    if ($expected !== $actual) {
        $failed++;
        echo "FAIL $name\n--- expected\n", var_export($expected, true), "\n--- actual\n", var_export($actual, true), "\n";
    }
}

foreach ($files as $name => $content) {
    foreach (["\n", "\r\n"] as $eol) {
        $content = str_replace("\n", $eol, str_replace("\r\n", "\n", $content));
        $patched = AppFile::patch($content);
        same("$name: is patched", true, AppFile::isPatched($patched) && !AppFile::isPatched($content));
        same("$name: is valid", true, strpos($patched, 'LaraBridge::init($app)') < strrpos($patched, 'return $app;'));
        same("$name: is restored", $content, AppFile::unpatch($patched));
        same("$name: own code at the end is kept", $content.'// own', AppFile::unpatch($patched.'// own'));
    }
}

// Own code between the Laravel statement and our block: it needs $app, so $app stays.
$own = "\n\$app->useStoragePath('/tmp');\n";
$patched = str_replace("->create();\n", "->create();\n$own", AppFile::patch($configure));
$expected = str_replace('return Application', '$app = Application', $configure).$own."\nreturn \$app;\n";
same('own code before the block is kept', $expected, AppFile::unpatch($patched));

// The comment of the block was deleted by hand.
$patched = preg_replace('~/\*\n\|-+\n\| Laralib.*?\*/\n~s', '', AppFile::patch($classic));
same('block without the comment is found', false, AppFile::isPatched(AppFile::unpatch($patched)));

same('nothing to patch', null, AppFile::patch("<?php\n\necho 1;\n"));
same('unknown code is not touched', null, AppFile::unpatch("<?php\nfoo(\\Sitroz\\LaraBridge\\LaraBridge::init(\$app));\nreturn \$app;\n"));

echo $failed ? "FAILED: $failed\n" : "PASSED\n";
exit($failed ? 1 : 0);
