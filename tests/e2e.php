<?php

/**
 * End-to-end test: install the package into a clean Laravel, use it from legacy PHP files, remove it.
 *
 *   php tests/e2e.php --laravel=13
 *   php tests/e2e.php --laravel=5.4 --php=/path/to/php5.6 --composer=/path/to/composer.phar --work=/tmp/e2e
 *
 * --laravel   Laravel branch: 5.4 ... 5.8, 6 ... 13
 * --php       PHP that runs Laravel (default: the PHP that runs this script)
 * --composer  composer.phar (default: searched in PATH)
 * --work      Working directory. The clean Laravel is kept there and reused by the next run.
 *
 * This script itself needs PHP 7.4+, the tested Laravel may run on an older one (see --php).
 * Everything happens inside the working directory. The first run downloads Laravel with Composer.
 */

const PACKAGE = 'sitroz/laravel-legacy-bridge';

$options = getopt('', ['laravel:', 'php:', 'composer:', 'work:']);
$laravel = $options['laravel'] ?? exit("Usage: php tests/e2e.php --laravel=13 [--php=...] [--composer=...] [--work=...]\n");
$major = (int) $laravel;
$php = $options['php'] ?? PHP_BINARY;
$composer = $options['composer'] ?? find_composer();
$package = dirname(__DIR__);
// The space is intentional: paths with spaces have to work.
$work = ($options['work'] ?? sys_get_temp_dir().'/larabridge e2e')."/laravel-$laravel";
$app = "$work/laravel";
$failed = 0;

@mkdir($work, 0777, true);
$work = str_replace('\\', '/', realpath($work));
$app = "$work/laravel";

// region environment

/*
 * "composer" found in PATH by laraBridge:remove is our proxy, "php" found in PATH always fails:
 * the package has to use the PHP it is running on.
 */
$bin = "$work/bin";
@mkdir($bin);
$proxy = __DIR__.'/composer-proxy.php';
file_put_contents("$bin/composer.bat", "@\"".PHP_BINARY."\" \"$proxy\" %*\r\n");
file_put_contents("$bin/php.bat", "@exit /b 97\r\n");
file_put_contents("$bin/composer", "#!/bin/sh\nexec '".PHP_BINARY."' '$proxy' \"\$@\"\n");
file_put_contents("$bin/php", "#!/bin/sh\nexit 97\n");
chmod("$bin/composer", 0755);
chmod("$bin/php", 0755);

putenv("PATH=$bin".PATH_SEPARATOR.getenv('PATH'));
putenv("LARABRIDGE_E2E_COMPOSER=$composer");
putenv("LARABRIDGE_E2E_PHP=$php");
putenv('COMPOSER_NO_INTERACTION=1');
putenv('COMPOSER_NO_AUDIT=1');
putenv('COMPOSER_NO_SECURITY_BLOCKING=1'); // old Laravel versions have known advisories
putenv('COMPOSER_MEMORY_LIMIT=-1');

// endregion

$phpVersion = trim(run([$php, '-r', 'echo PHP_VERSION;'])[1]);
echo "Laravel $laravel, PHP $phpVersion\n";

// region clean Laravel

if (!is_dir("$work/clean")) {
    remove_dir($app);
    must('create project', composer([
        'create-project', '--no-install', '--no-dev', '--prefer-dist', '--ignore-platform-req=php',
        "laravel/laravel=$laravel.*", 'laravel',
    ], $work));
    must('set platform', composer(['config', 'platform.php', $phpVersion]));
    foreach (['kylekatarnls/update-helper', 'symfony/thanks', 'pestphp/pest-plugin'] as $plugin) {
        must('set plugins', composer(['config', "allow-plugins.$plugin", 'false']));
    }
    must('install dependencies', composer(['update', '--no-dev', '--prefer-dist', '--no-progress']));

    $env = file_get_contents("$app/.env.example");
    $env = preg_replace('/^(SESSION_DRIVER|CACHE_DRIVER|CACHE_STORE)=.*$/m', '$1=file', $env);
    file_put_contents("$app/.env", preg_replace('/^(QUEUE_DRIVER|QUEUE_CONNECTION)=.*$/m', '$1=sync', $env));
    must('generate key', artisan(['key:generate']));

    foreach (project_files() as $file) {
        @mkdir(dirname("$work/clean/$file"), 0777, true);
        copy("$app/$file", "$work/clean/$file");
    }
}

foreach (project_files() as $file) {
    unlink("$app/$file");
}
foreach (project_files("$work/clean") as $file) {
    @mkdir(dirname("$app/$file"), 0777, true);
    copy("$work/clean/$file", "$app/$file");
}
must('reset vendor', composer(['install', '--no-dev', '--prefer-dist', '--no-progress']));
must('clean artisan works', artisan(['list']));
$clean = snapshot();

// endregion

create_legacy_project("$work/legacy");

// region require

$repository = ['type' => 'path', 'url' => $package, 'options' => ['symlink' => false, 'versions' => [PACKAGE => '1.1.0']]];
must('add repository', composer(['config', 'repositories.larabridge', json_encode($repository, JSON_UNESCAPED_SLASHES)]));
$result = composer(['require', PACKAGE.':*', '--update-no-dev', '--no-progress']);
check('composer require', $result[0] === 0, $result[1]);
if ($result[0] !== 0) {
    finish();
}

$result = artisan(['list']);
$discovered = strpos($result[1], 'laraBridge:install') !== false;
check('artisan works after require', $result[0] === 0, $result[1]);
check('provider is '.($laravel === '5.4' ? 'not discovered (no discovery in 5.4)' : 'discovered'), $discovered === ($laravel !== '5.4'));

// endregion

// region first round: register by script, CRLF files, keep the package

register_by_script();
convert_eol('bootstrap/app.php', "\r\n");
$crlf = file_get_contents("$app/bootstrap/app.php");
install('CRLF');

$config = "$app/config/laraBridge.php";
file_put_contents($config, str_replace("'use_router' => FALSE", "'use_router' => TRUE", file_get_contents($config)));
file_put_contents("$app/bootstrap/app.php.larabridge-1.bak", $crlf); // version 1.0 leaves such files

$before = snapshot();
$result = artisan(['laraBridge:remove', '--no-interaction']);
check('remove changes nothing without a confirmation', $result[0] === 0 && $before === snapshot(), $result[1]);

$result = artisan(['laraBridge:remove', '--force', '--keep-package']);
check('CRLF: remove', $result[0] === 0, $result[1]);
check('CRLF: bootstrap/app.php is restored', $crlf === file_get_contents("$app/bootstrap/app.php"));
check('CRLF: changed config is kept', is_file($config));
check('CRLF: package is kept', is_dir("$app/vendor/".PACKAGE));
@unlink($config);
convert_eol('bootstrap/app.php', "\n");
check_restored('CRLF');

// endregion

// region second round: full cycle

register_by_script();
install('LF');
$installed = snapshot();
$result = artisan(['laraBridge:install', '--no-interaction']);
check('second install changes nothing', $result[0] === 0 && $installed === snapshot(), $result[1]);

$result = run([$php, __DIR__.'/app-file.php']);
check('bootstrap/app.php patcher', $result[0] === 0, $result[1]);

check_http();

$edit = "\n// my own line\n";
file_put_contents("$app/bootstrap/app.php", $edit, FILE_APPEND);
$result = artisan(['laraBridge:remove', '--force']);
check('remove with composer', $result[0] === 0, $result[1]);
$require = json_decode(file_get_contents("$app/composer.json"), true)['require'];
check('package is removed', !is_dir("$app/vendor/".PACKAGE) && !isset($require[PACKAGE]));
$content = file_get_contents("$app/bootstrap/app.php");
check('own changes in bootstrap/app.php are kept', substr($content, -strlen($edit)) === $edit);
file_put_contents("$app/bootstrap/app.php", substr($content, 0, -strlen($edit)));
check_restored('LF');
$result = artisan(['list']);
check('artisan works after remove', $result[0] === 0, $result[1]);

// endregion

finish();

// region steps

function register_by_script()
{
    global $app, $php, $laravel;

    if ($laravel !== '5.4') { // pretend that package discovery is turned off
        file_put_contents("$app/bootstrap/cache/packages.php", '<?php return [];');
        @unlink("$app/bootstrap/cache/services.php");
    }

    $file = is_file("$app/bootstrap/providers.php") ? 'bootstrap/providers.php' : 'config/app.php';
    $script = "$app/vendor/".PACKAGE.'/register-script.php';
    $result = run([$php, $script], $app);
    $count = substr_count(file_get_contents("$app/$file"), 'LaraBridgeServiceProvider::class');
    check("register-script adds the provider to $file", $result[0] === 0 && $count === 1, $result[1]);
    $result = run([$php, $script], $app);
    $again = substr_count(file_get_contents("$app/$file"), 'LaraBridgeServiceProvider::class');
    check('register-script does not add it twice', $result[0] === 0 && $again === $count, $result[1]);
}

function install($name)
{
    global $app;

    $result = artisan(['laraBridge:install'], "yes\n");
    check("$name: install", $result[0] === 0, $result[1]);
    if ($result[0] !== 0) {
        finish();
    }
    check("$name: files are published", is_file("$app/bootstrap/init.php") && is_file("$app/config/laraBridge.php"));
    check("$name: no backup files are left", glob("$app/bootstrap/*.bak") === []);
    $result = artisan(['laraBridge:test']);
    check("$name: package is initialized", $result[0] === 0, $result[1]);
}

function check_restored($name)
{
    global $clean;

    $now = snapshot();
    $changed = array_keys(array_diff_assoc($now, $clean) + array_diff_assoc($clean, $now));
    check("$name: all Laravel files are restored", $changed === [], implode("\n", $changed));
}

function check_http()
{
    global $app, $work;

    $config = file_get_contents("$app/config/laraBridge.php");
    $routes = file_get_contents("$app/routes/web.php");
    file_put_contents("$app/routes/web.php", $routes.<<<'PHP'


Route::any('{any}', function () {
    return '[routed /'.ltrim(request()->path(), '/').' '.legacy_function().']';
})->where('any', '^(?!.*nomatch).+$');
PHP
    );
    $configure = function (array $replace) use ($app, $config) {
        $replace["'requirements' => ["] = "'requirements' => ['legacy/requirement.php',";
        file_put_contents("$app/config/laraBridge.php", strtr($config, $replace));
    };
    $router = ["'use_router' => FALSE" => "'use_router' => TRUE"];
    $rewrite = $router + ["'rewrite_path_info' => FALSE" => "'rewrite_path_info' => TRUE"];

    $url = serve("$work/legacy");

    $configure([]);
    expect($url, 'include init.php', '/basic.php', '[db=2 collection=6 requirement=legacy]');
    expect($url, 'errors disabled: legacy code goes on', '/warning.php', '[after warning]');
    expect($url, 'router disabled: legacy code goes on', '/test.php/p1', '[legacy test.php]');

    $configure(["'disabled' => TRUE" => "'disabled' => FALSE"]);
    expect($url, 'errors enabled: Laravel stops the script', '/warning.php', '!500');

    $configure(["'name' => NULL" => "'name' => 'withErrors'", "'value' => NULL" => "'value' => 'secret'"]);
    expect($url, 'errors by parameter: off', '/warning.php', '[after warning]');
    expect($url, 'errors by parameter: wrong value', '/warning.php?withErrors=no', '[after warning]');
    expect($url, 'errors by parameter: on', '/warning.php?withErrors=secret', '!500');

    $configure($router);
    foreach ([
        '/test.php/nomatch' => '[legacy test.php]',
        '/index.php/p1/p2' => '[routed /p1/p2 legacy]',
        '/test.php/p1/p2' => '[routed /p1/p2 legacy]',
        '/dir1/dir2/index.php/p1/p2' => '[routed /p1/p2 legacy]',
        '/dir1/dir2/page.php/p1/p2' => '[routed /p1/p2 legacy]',
    ] as $path => $expected) {
        expect($url, "router $path", $path, $expected);
    }

    $configure($rewrite);
    foreach ([
        '/test.php/nomatch' => '[legacy test.php]',
        '/index.php/p1/p2' => '[routed /p1/p2 legacy]',
        '/test.php' => '[routed /test legacy]',
        '/test.php/p1/p2' => '[routed /test/p1/p2 legacy]',
        '/dir1/dir2/index.php' => '[routed /dir1/dir2 legacy]',
        '/dir1/dir2/index.php/p1/p2' => '[routed /dir1/dir2/p1/p2 legacy]',
        '/dir1/dir2/page.php' => '[routed /dir1/dir2/page legacy]',
        '/dir1/dir2/page.php/p1/p2' => '[routed /dir1/dir2/page/p1/p2 legacy]',
    ] as $path => $expected) {
        expect($url, "router with rewrite $path", $path, $expected);
    }

    $configure([]);
    expect(serve("$app/public"), 'public/index.php works as usual', '/index.php/p1', '[routed /p1 legacy]');

    file_put_contents("$app/config/laraBridge.php", $config);
    file_put_contents("$app/routes/web.php", $routes);
}

function create_legacy_project($dir)
{
    $files = [
        'requirement.php' => "<?php\nfunction legacy_function() { return 'legacy'; }\n",
        // includes init.php twice on purpose
        'basic.php' => <<<'PHP'
<?php
include __DIR__.'/../laravel/bootstrap/init.php';
include __DIR__.'/../laravel/bootstrap/init.php';
config(['database.connections.probe' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
$rows = Illuminate\Support\Facades\DB::connection('probe')->select('select 1 + 1 as s');
echo '[db='.$rows[0]->s.' collection='.collect([1, 2, 3])->sum().' requirement='.legacy_function().']';
PHP
        ,
        'warning.php' => <<<'PHP'
<?php
include_once __DIR__.'/../laravel/bootstrap/init.php';
$a = [];
echo $a[1];
echo '[after', ' warning]'; // in two parts: the error page of Laravel shows this source
PHP
        ,
    ];
    foreach (['index.php', 'test.php', 'dir1/dir2/index.php', 'dir1/dir2/page.php'] as $file) {
        $up = str_repeat('/..', substr_count($file, '/') + 1);
        $files[$file] = "<?php\ninclude_once __DIR__.'$up/laravel/bootstrap/init.php';\necho '[legacy $file]';\n";
    }
    foreach ($files as $file => $content) {
        @mkdir(dirname("$dir/$file"), 0777, true);
        file_put_contents("$dir/$file", $content);
    }
}

// endregion

// region helpers

/** Run a command, return [exit code, output without colors]. */
function run(array $command, $cwd = null, $input = '')
{
    $output = tmpfile();
    $process = proc_open($command, [['pipe', 'r'], $output, $output], $pipes, $cwd, null, ['bypass_shell' => true]);
    fwrite($pipes[0], $input);
    fclose($pipes[0]);
    $code = proc_close($process);
    rewind($output);

    return [$code, preg_replace('/\x1b\[[0-9;]*m/', '', stream_get_contents($output))];
}

function artisan(array $arguments, $input = '')
{
    global $app, $php;

    return run(array_merge([$php, 'artisan'], $arguments), $app, $input);
}

function composer(array $arguments, $cwd = null)
{
    global $app;

    return run(array_merge([PHP_BINARY, __DIR__.'/composer-proxy.php'], $arguments), $cwd ?: $app);
}

/** Start the built-in web server, it is stopped at the end of the test. */
function serve($root)
{
    global $php, $work;
    static $servers = [];

    $socket = stream_socket_server('tcp://127.0.0.1:0');
    $address = stream_socket_get_name($socket, false);
    fclose($socket);

    $log = fopen("$work/server.log", 'a');
    $server = proc_open([$php, '-d', 'display_errors=1', '-S', $address, '-t', $root], [['pipe', 'r'], $log, $log], $pipes, $root, null, ['bypass_shell' => true]);
    $servers[] = $server;
    register_shutdown_function(function () use ($server) {
        proc_terminate($server);
    });

    for ($i = 0; $i < 50; $i++) {
        if ($connection = @stream_socket_client("tcp://$address", $code, $message, 1)) {
            fclose($connection);
            break;
        }
        usleep(100000);
    }

    return "http://$address";
}

/** $expected is a part of the body or "!code" for an HTTP status. */
function expect($url, $name, $path, $expected)
{
    $context = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 30]]);
    $body = (string) @file_get_contents($url.$path, false, $context);
    $status = isset($http_response_header) ? $http_response_header[0] : 'no response';
    $ok = $expected[0] === '!'
        ? strpos($status, ' '.substr($expected, 1)) !== false && strpos($body, '[after warning]') === false
        : strpos($body, $expected) !== false;
    check($name, $ok, "$path: $status, expected $expected\n".trim(preg_replace('/\s+/', ' ', strip_tags($body))));
}

function check($name, $ok, $details = '')
{
    global $failed;

    echo $ok ? '  ok    ' : '  FAIL  ', $name, "\n";
    if (!$ok) {
        $failed++;
        echo '        ', str_replace("\n", "\n        ", substr(trim($details), 0, 1500)), "\n";
    }
}

function must($name, array $result)
{
    if ($result[0] !== 0) {
        echo "Cannot prepare the test: $name\n", $result[1], "\n";
        exit(2);
    }
}

function finish()
{
    global $failed, $laravel, $phpVersion;

    echo $failed ? "FAILED: $failed" : 'PASSED', " (Laravel $laravel, PHP $phpVersion)\n";
    exit($failed ? 1 : 0);
}

/** Project files without dependencies and caches. */
function project_files($root = null)
{
    global $app;

    $root = $root ?: $app;
    $filter = function ($file) use ($root) {
        $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));

        return !in_array($path, ['vendor', 'storage', 'bootstrap/cache', '.git'], true);
    };
    $directory = new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS);
    $files = [];
    foreach (new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator($directory, $filter)) as $file) {
        $files[] = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
    }
    sort($files);

    return $files;
}

function snapshot()
{
    global $app;

    $snapshot = [];
    foreach (project_files() as $file) {
        if ($file !== 'composer.json' && $file !== 'composer.lock') {
            $snapshot[$file] = md5_file("$app/$file");
        }
    }

    return $snapshot;
}

function convert_eol($file, $eol)
{
    global $app;

    $content = str_replace("\r\n", "\n", file_get_contents("$app/$file"));
    file_put_contents("$app/$file", str_replace("\n", $eol, $content));
}

function remove_dir($dir)
{
    if (!is_dir($dir)) {
        return;
    }
    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($files as $file) {
        $file->isDir() && !$file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }
    rmdir($dir);
}

function find_composer()
{
    foreach (['composer.phar', 'composer'] as $name) {
        foreach (explode(PATH_SEPARATOR, getenv('PATH')) as $dir) {
            if (is_file("$dir/$name")) {
                return "$dir/$name";
            }
        }
    }

    exit("Composer is not found, use --composer=/path/to/composer.phar\n");
}

// endregion
