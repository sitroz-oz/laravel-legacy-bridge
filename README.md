Boot Laravel from any legacy PHP file with a single include

# laravel-legacy-bridge ( LaraBridge )

LaraBridge is a package designed to provide seamless integration of Laravel functionality into your existing PHP projects:
include one file, and everything Laravel has is available in your old code.

```php
<?php

include_once __DIR__ . '/../laravel/bootstrap/init.php';

$users = DB::table('users')->get();
```

## Possibilities

- **Laravel Integration**: Use the power of Laravel in any PHP project.
- **HTTP Request handling**: With `LaraBridge` you can handle HTTP requests the way Laravel does it, just include the initialization file.
- **Including your dependency files**: The package primarily aims to ensure that your function files are always loaded and accessible from anywhere: anywhere in Laravel and, of course, in your project code.
- **Does not interfere with standard Laravel behavior**: use `public/index.php` and `artisan` as usual
- **Simple disable error handling**: Laravel error handler is very strong. If you are not sure that your project does not contain any warnings or errors, you can manage it.


- **Automatic installation**: The package includes scripts for automatic registration
  `LaraBridgeServiceProvider` and Laravel loading modifications.
- **Automatic removal**: You can run a script that will completely remove the package
  and will return all modified files to their original state. Your own changes in these files are kept.
- **Verifying and Rolling Back Changes**: Installation and uninstallation scripts check that Laravel works
  after every change and roll it back if it does not, so that your project does not stop working.

## Requirements

One version of the package supports all of these:

| Laravel   | Tested on PHP | How the provider is registered |
|-----------|---------------|--------------------------------|
| 5.4       | 5.6           | `register-script.php`          |
| 5.5 - 5.8 | 7.1           | automatically                  |
| 6, 7      | 7.4           | automatically                  |
| 8         | 7.4, 8.3      | automatically                  |
| 9, 10     | 8.3           | automatically                  |
| 11        | 8.4           | automatically                  |
| 12        | 8.4, 8.5      | automatically                  |
| 13        | 8.3, 8.5      | automatically                  |

Other PHP versions supported by your Laravel are allowed too, but they have not been tested.
The tests were run on Windows with the built-in PHP web server.

## Usage

Suppose your project is located in the `/path1/path2/my-project` directory. Follow these steps:

1. [Install Laravel](https://laravel.com/docs/) next to your project, for example in the `/path1/path2/laravel` directory. The name of the folder containing Laravel does not matter.

2. Install and configure the `laravel-legacy-bridge` package using Composer in `/path1/path2/laravel`.

3. Create a file `/path1/path2/my-project/bridgeExample.php` with the following content:
    ```php
    <?php
    
    include_once __DIR__ . '/../laravel/bootstrap/init.php';
    
    dump('Hello world from Laravel!');
    ```

4. You can include `bootstrap/init.php` in any file.

To make this more elegant and maintainable, we recommend to define a `LARAVEL_INIT` constant equal to `path/to/bootstrap/init.php` and add it to the global PHP constants.
Then your `bridgeExample.php` will be like:
```php
<?php

include_once LARAVEL_INIT;

dump('Hello world from Laravel!');
 ```

## Installation

Here we suppose you have a laravel installation. If laravel is not installed, start from the topic before.

1. Install the package via composer
   ```CLI 
   composer require sitroz/laravel-legacy-bridge
   ```

2. **Laravel 5.4 only** (or if package discovery is turned off): register `LaraBridgeServiceProvider`
   ```CLI
   php ./vendor/sitroz/laravel-legacy-bridge/register-script.php
   ```
   or add it to your providers manually (`config/app.php`, since Laravel 11 `bootstrap/providers.php`)
   ```PHP
   Sitroz\LaraBridge\LaraBridgeServiceProvider::class,
   ```

3. Run the artisan command to embed the code into the standard files and push other files
   ```CLI
   php artisan laraBridge:install
   ```

4. Open `config/laraBridge.php` file and set your old boot files or other parameters as you wish

5. Include `.../laravel/bootstrap/init.php` file in any php file outside the Laravel folder
   You can also include your boot file in the LaraBridge configuration and include `init.php`
   to your boot file, protection against recursive includes is configured here.

### What is changed in Laravel

| File                                          | What happens                                                                     |
|-----------------------------------------------|----------------------------------------------------------------------------------|
| `bootstrap/app.php`                           | a few lines before `return $app;`                                                |
| `bootstrap/init.php`                          | new, this is the file you include                                                |
| `config/laraBridge.php`                       | new, settings                                                                    |
| `config/app.php` or `bootstrap/providers.php` | the provider, only if you ran `register-script.php`                              |

Since Laravel 11 `bootstrap/app.php` returns the application at once, so `return Application::configure(...)`
becomes `$app = Application::configure(...)` with `return $app; // LaraBridge` at the end.

## UNINSTALL

```CLI
php artisan laraBridge:remove
```

The command takes its code out of the files listed above, deletes `bootstrap/init.php` and `config/laraBridge.php`
and runs `composer remove sitroz/laravel-legacy-bridge`. If you have changed one of these two files, it is kept.

- `--force`: do not ask for confirmation
- `--keep-package`: restore the files, but do not run Composer

Remove `include .../bootstrap/init.php` from your legacy files yourself.

## Error Handling

Laravel itself handles exceptions and renders an exception-page.
If you are not sure that your application is 100% stable
and work without errors/warnings/etc. , this behavior should be disabled so that the application
does not break by using laravel. LaraBridge disables it by default.

Important: you can disable error handling only for HTTP requests, CLI-scripts behaviour won't be changed.

For example:
```PHP
include_once __DIR__ . '/laravel/bootstrap/init.php';

$a[0] = 'Hello';
$a[2] = 'World';

echo $a[0].$a[1].$a[2]; // With Laravel error handling your script will be stopped here

function smthImportant(){ 
    echo 'doing our important stuff';
}

smthImportant();
```

With error handling `smthImportant` won't be done.

### Disabling

The config parameter `laraBridge.handling_exceptions.disabled` is `TRUE` by default:
you will see a warning and `smthImportant` will be done. Set it to `FALSE` to use the Laravel error handler.

### Enable Parameter
However, if you want to use an ErrorHandler, you can choose the `name` and the `secret` in
`laraBridge.handling_exceptions.enable_param` config. Then you can enable handler for a single request you do.

Param usage: `http://example.com/index.php?name=secret`

To protect it from unauthorized use, you can control the configuration value from the ServiceProviders.


Using laravel router to handle your requests.
-------------------------------------------------------------------------

LaraBridge provides the ability to handle HTTP requests to any files through a laravel router if you set `laraBridge.use_router` to `True`.

### How it works

When router is turned on, laravel will try to find matching route.
In success case Router will handle request, send a response just after "include .../init.php" and will be finished.

Mismatch with registered routes not cause any errors/exceptions.
The script will continue it's work properly as usual.

There is an extra option `rewrite_path_info`. When it sets to `True` the path from domain to filename will be added to router path.
The exception to this rule is the `index.php` file: the `/index.php` substring will be ignored.

### Routing examples table

| URL to file with included init.php    | Default Router Path | Router path with 'rewrite_path_info' option |
|---------------------------------------|---------------------|---------------------------------------------|
| example.com/index.php                 | /                   | /                                           |
| example.com/index.php/p1/p2           | /p1/p2              | /p1/p2                                      |
| example.com/test.php                  | /                   | /test                                       |
| example.com/test.php/p1/p2            | /p1/p2              | /test/p1/p2                                 | 
| example.com/dir1/dir2/index.php       | /                   | /dir1/dir2                                  |
| example.com/dir1/dir2/index.php/p1/p2 | /p1/p2              | /dir1/dir2/p1/p2                            |
| example.com/dir1/dir2/page.php        | /                   | /dir1/dir2/page                             |
| example.com/dir1/dir2/page.php/p1/p2  | /p1/p2              | /dir1/dir2/page/p1/p2                       |

## Tests

The end-to-end test installs a clean Laravel into a temporary directory, adds the package, opens legacy pages
over HTTP, removes the package and compares all files with the original ones:

```CLI
php tests/e2e.php --laravel=13
php tests/e2e.php --laravel=5.4 --php=/path/to/php5.6 --composer=/path/to/composer.phar
```

The script itself needs PHP 7.4 or newer, `--php` is the PHP for the tested Laravel.

## Contribution to the project

Your contribution is welcome! Please send pull requests and create issues to improve this package.

## License

This project is licensed under MIT terms. Details can be found in the LICENSE file.
