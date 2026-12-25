<?php

namespace Sitroz\LaraBridge\Console;

use Sitroz\LaraBridge\LaraBridgeServiceProvider;

class InstallationCommand extends BaseCommand
{
    const SUCCESS = 0;
    const FAILURE = 1;

    protected $signature = 'laraBridge:install {--force : Overwrite any existing files}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = "Install scripts and publish files interactively";

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        if ($this->isInstalled()){
            $this->info('We detected our scripts. There is nothing to do');
        }elseif ($this->confirm('Would you like to install package?', TRUE)){
            return $this->handleInstallation();
        }

        return self::SUCCESS;
    }

    private function handleInstallation()
    {
        $this->line('Run install');

        $published = array_filter([base_path('bootstrap/init.php'), config_path('laraBridge.php')], function ($file) {
            return !file_exists($file);
        });
        $this->call('vendor:publish', [
            '--provider' => LaraBridgeServiceProvider::class,
            '--force' => $this->option('force'),
        ]);

        $this->info('Modifying files');

        if ($this->modifyAppFile()) {
            $this->info('Installation completed successfully');
            return self::SUCCESS;
        }

        // init.php is useless without our code in app.php
        foreach ($published as $file) {
            if (file_exists($file)) {
                unlink($file);
            }
        }
        $this->error('Installation failed');

        return self::FAILURE;
    }

    /**
     * @return bool TRUE if the package is installed
     */
    private function modifyAppFile()
    {
        $path = base_path('bootstrap/app.php');
        $raw = file_get_contents($path);

        if (AppFile::isPatched($raw)) {
            $this->error('The file bootstrap/app.php has already been modified, but the package has not been initialized.');
            $this->line('The code may be commented out.');
            $this->showManualInstruction();
            return FALSE;
        }

        $content = AppFile::patch($raw);
        if ($content === NULL) {
            $this->error('There is no "return" of the application in bootstrap/app.php.');
            $this->showManualInstruction();
            return FALSE;
        }

        $backupFilePath = $this->createBackupFile($raw, $path);
        file_put_contents($path, $content);
        $this->twoColumnDetail('Modifying file [bootstrap/app.php]', '<fg=green;options=bold>DONE</>');

        if ($this->runApplicationTest()) {
            unlink($backupFilePath);
            return TRUE;
        }

        $this->restoreFromBackUpFile($path, $backupFilePath);

        return FALSE;
    }

    private function showManualInstruction()
    {
        $this->newLine();
        $this->line('To use LaraBridge the file '.base_path('bootstrap/app.php').' should contain such code before "return $app;":');
        $this->line("if (class_exists(\Sitroz\LaraBridge\LaraBridge::class)){\n".
            '    \Sitroz\LaraBridge\LaraBridge::init($app);'."\n".
            "}");
        $this->newLine();
    }
}
