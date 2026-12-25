## INSTALLATION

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
