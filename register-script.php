<?php

/**
 * This script is responsible for auto-registering the LaraBridgeServiceProvider in a Laravel application.
 *
 * The script performs the following operations:
 * 1. Checks if the LaraBridgeServiceProvider is already registered.
 * 2. If not, it finds the appropriate position to insert the provider registration in the `config/app.php`
 *    or `bootstrap/providers.php` file.
 * 3. Adds the provider and updates the configuration file.
 * 4. Verifies if the provider was registered successfully, and if not, rolls back the changes.
 *
 * @package laravel-legacy-brigde
 * @author Oleg Zaitsev [ sitroz@live.ru ]
 */


# region Func
function afterLast($string, $needle, $offset = 0){
    $pos = mb_strrpos($string, $needle, $offset);
    if ($pos === FALSE){
        return $string;
    }

    return mb_substr($string, $pos + mb_strlen($needle));
}
function before($string, $needle){
    $pos = mb_strpos($string, $needle);
    if ($pos === FALSE){
        return $string;
    }

    return mb_substr($string, 0, $pos);
}

function paste_into_position($string, $position, $content)
{
    return mb_substr($string, 0, $position).
        $content.
        mb_substr($string, $position);
}

function getOffsetString($configContent)
{
    $beforeAppProvider = before($configContent, 'AppServiceProvider::class');
    $providerSingleString = afterLast($beforeAppProvider, "\n");

    preg_match('/^(\s*)/', $providerSingleString, $matches);
    $spacesCount = strlen($matches[1]);

    return str_pad('', $spacesCount);
}

function getCodeString($offsetString){
    $codeLines = [
        "/* ",
        " * Package LaraBridge: auto registered provider",
        " */",
        "Sitroz\LaraBridge\LaraBridgeServiceProvider::class,",
    ];
    return "\n\n".$offsetString.implode("\n".$offsetString, $codeLines);
}

function findPositionToPaste($configContent)
{
    $posAppProvider = mb_strpos($configContent, 'AppServiceProvider::class');
    $posCloseArray = mb_strpos($configContent, "]", $posAppProvider);

    $arrayPart = mb_substr($configContent, $posAppProvider, $posCloseArray-$posAppProvider);

    return $posAppProvider + mb_strrpos($arrayPart, "\n");
}

function getLineNumberAtPosition($string, $position)
{
    $contentBeforeInsert = substr($string, 0, $position);
    return substr_count($contentBeforeInsert, "\n") + 1;
}

function assertArtisanRegisteredCommand($laravelPath){
    $artisanPath = $laravelPath.DIRECTORY_SEPARATOR.'artisan';
    $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($artisanPath) . ' list';
    exec($command, $output, $return_var);

    if ($return_var !== 0){
        throw new \Exception('Artisan broken');
    }

    $isMatch = FALSE;
    foreach ($output as $string) {
        if (strpos($string, 'laraBridge')) {
            $isMatch = TRUE;
            break;
        }
    }

    return $isMatch;
}

#endregion

// vendor/sitroz/laravel-legacy-bridge
$laravelPath = dirname(dirname(dirname(__DIR__)));
if (!file_exists($laravelPath.DIRECTORY_SEPARATOR.'artisan')) {
    // the package is a symlink
    $laravelPath = getcwd();
}

// make sure laravel works and changes required
try {
    if (assertArtisanRegisteredCommand($laravelPath)) {
        echo 'LaraBridgeServiceProvider already registered.' . "\n";
        echo "No changes need.";
        exit(0);
    }
} catch (Exception $e) {
    echo 'Something went wrong. Unable to modify config file in auto mode.'."\n";
    echo $e->getMessage()."\n";
    exit(1);
}

# region modifying content

$appConfigPath = $laravelPath.
    DIRECTORY_SEPARATOR.'config'.
    DIRECTORY_SEPARATOR.'app.php';

// Since Laravel 11 providers are listed in a separate file
$providersPath = $laravelPath.
    DIRECTORY_SEPARATOR.'bootstrap'.
    DIRECTORY_SEPARATOR.'providers.php';
if (file_exists($providersPath)) {
    $appConfigPath = $providersPath;
}

$configContent = file_get_contents($appConfigPath);

if (strpos($configContent, 'AppServiceProvider::class') === FALSE) {
    echo 'Unable to find the list of service providers in '.$appConfigPath."\n";
    echo 'Add this line to it: Sitroz\LaraBridge\LaraBridgeServiceProvider::class,'."\n";
    exit(1);
}

$position = findPositionToPaste($configContent);

$spacesOffset = getOffsetString($configContent);
$codeString = getCodeString($spacesOffset);

$modifiedConfig = paste_into_position($configContent, $position, $codeString);

$line = getLineNumberAtPosition($configContent, $position);

echo "LaraBridgeServiceProvider has been added to the array of your service providers." .
    "\nFile : " .$appConfigPath.
    "\nLine : " . ($line+2);


file_put_contents($appConfigPath, $modifiedConfig);

#endregion

# region test and rollback if it needs

try {
    $isRegistered = assertArtisanRegisteredCommand($laravelPath);
} catch (Exception $e) {
    $isRegistered = FALSE;
}
if (!$isRegistered) {
    file_put_contents($appConfigPath, $configContent);
    echo "\n".'Something went wrong. Unable to modify config file in auto mode.'."\n";
    echo "The changes are reverted\n";
    exit(1);
}

# endregion

echo "\n\n".'Run the next installation command: php artisan laraBridge:install '."\n";