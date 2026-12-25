<?php

namespace Sitroz\LaraBridge\Console;

use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

class RemoveCommand extends BaseCommand
{
    const SUCCESS = 0;
    const FAILURE = 1;

    protected $signature = 'laraBridge:remove
        {--force : Do not ask for confirmation}
        {--keep-package : Restore Laravel files, but do not run "composer remove"}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = "Remove package (should execute before removing by composer)";

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        if (!$this->option('force') && !$this->confirm('Would you like to remove package?')) {
            $this->line('Nothing has been changed. Use the option --force to remove without a confirmation');
            return self::SUCCESS;
        }

        if (!$this->restoreAppFile()) {
            return self::FAILURE;
        }

        foreach (['config/app.php', 'bootstrap/providers.php'] as $file) {
            if (!$this->removeProvider($file)) {
                return self::FAILURE;
            }
        }

        $this->removePublishedFile('bootstrap/init.php');
        $this->removePublishedFile('config/laraBridge.php');

        return $this->removePackageUsingComposer() ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Take our code out of bootstrap/app.php, changes made by the user are kept.
     *
     * @return bool
     */
    private function restoreAppFile()
    {
        $path = base_path('bootstrap/app.php');
        $raw = file_get_contents($path);

        if (AppFile::isPatched($raw)) {
            $content = AppFile::unpatch($raw);
            if ($content === NULL) {
                $this->error(
                    "Unable to remove '\Sitroz\LaraBridge\LaraBridge::init(\$app);' from bootstrap/app.php. " .
                    'Delete it manually and run the command again'
                );
                return FALSE;
            }
            if (!$this->replaceContent($path, $raw, $content, 'bootstrap/app.php')) {
                return FALSE;
            }
        }

        // backup files of version 1.0
        foreach (glob($path.'.larabridge-*.bak') ?: [] as $backupFile) {
            unlink($backupFile);
        }

        return TRUE;
    }

    /**
     * Remove LaraBridgeServiceProvider from the list of providers.
     *
     * @param string $file
     * @return bool
     */
    private function removeProvider($file)
    {
        $path = base_path($file);
        if (!file_exists($path)) {
            return TRUE;
        }

        $raw = file_get_contents($path);
        if (strpos($raw, 'LaraBridgeServiceProvider') === FALSE) {
            return TRUE;
        }

        $content = preg_replace([
            // exactly what register-script.php adds
            '/\n\n[ \t]*\/\*[ \t]*\n[ \t]*\* Package LaraBridge: auto registered provider[ \t]*\n[ \t]*\*\/[ \t]*\n' .
            '[ \t]*Sitroz\\\\LaraBridge\\\\LaraBridgeServiceProvider::class,?/',
            // a line added manually
            '/^[ \t]*\\\\?(Sitroz\\\\LaraBridge\\\\)?LaraBridgeServiceProvider::class,?[ \t]*(\r?\n|$)/m',
            '/^use Sitroz\\\\LaraBridge\\\\LaraBridgeServiceProvider;[ \t]*(\r?\n|$)/m',
        ], '', $raw);

        if (strpos($content, 'LaraBridgeServiceProvider::class') !== FALSE) {
            $this->error("Unable to remove LaraBridgeServiceProvider from $file. Delete it manually and run the command again");
            return FALSE;
        }

        return $this->replaceContent($path, $raw, $content, $file);
    }

    /**
     * Write the new content and check the application, roll back if it is broken.
     *
     * @return bool
     */
    private function replaceContent($path, $raw, $content, $name)
    {
        file_put_contents($path, $content);

        if ($this->runApplicationTest()) {
            $this->twoColumnDetail("Restoring file [$name]", '<fg=green;options=bold>DONE</>');
            return TRUE;
        }

        file_put_contents($path, $raw);
        $this->twoColumnDetail("Restoring file [$name]", '<fg=red;options=bold>ERROR</>');
        $this->error("Laravel does not work without our code in $name, the file is left as it was");

        return FALSE;
    }

    /**
     * Delete a file published by the installation, unless the user has changed it.
     *
     * @param string $file
     * @return void
     */
    private function removePublishedFile($file)
    {
        $path = base_path($file);
        if (!file_exists($path)) {
            return;
        }

        if ($this->normalizedContent($path) !== $this->normalizedContent(__DIR__.'/../../'.$file)) {
            $this->twoColumnDetail(
                "File [$file] differs from the original, delete it yourself if you do not need it",
                '<fg=yellow;options=bold>KEPT</>'
            );
            return;
        }

        unlink($path);
        $this->twoColumnDetail("Deleting file [$file]", '<fg=green;options=bold>DONE</>');
    }

    private function normalizedContent($path)
    {
        return str_replace("\r\n", "\n", file_get_contents($path));
    }

    /**
     * @return bool
     */
    private function removePackageUsingComposer()
    {
        if ($this->option('keep-package') || !(
            $this->option('force') ||
            $this->confirm("Would you like to run command 'composer remove sitroz/laravel-legacy-bridge'?")
        )) {
            $this->line("Run 'composer remove sitroz/laravel-legacy-bridge' later to complete uninstallation");
            return TRUE;
        }

        $this->line('Removing package using composer. Please wait');

        $process = new Process(['composer', 'remove', 'sitroz/laravel-legacy-bridge']);
        $process->setWorkingDirectory(base_path());
        $process->setTimeout(null);

        try {
            $process->mustRun();
        } catch (ProcessFailedException $exception) {
            $this->error('The process has been failed.');
            $this->error($exception->getMessage());
            return FALSE;
        }

        $this->line('Package removed successfully');

        return TRUE;
    }
}
