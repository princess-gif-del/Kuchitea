<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

class InstallKuChiTea extends Command
{
    protected $signature = 'kuchitea:install {--reset : Rebuild the database and replace its current data}';
    protected $description = 'Create the Ku Chi Tea database, schema, sample branches, menu, demo accounts and sample orders';

    public function handle(): int
    {
        $script = app_path('LegacySite/install.php');
        $command = [PHP_BINARY, $script];
        if ($this->option('reset')) {
            $command[] = '--reset';
            $this->components->warn('Reset mode will replace the existing Ku Chi Tea data.');
        }

        $process = new Process($command, base_path());
        $process->setTimeout(300);
        $process->run();

        $output = trim(strip_tags($process->getOutput().$process->getErrorOutput()));
        if ($output !== '') {
            $this->line($output);
        }

        if (!$process->isSuccessful()) {
            $this->components->error('Installation failed. Check the database settings in .env and make sure MySQL is running.');
            return self::FAILURE;
        }

        $this->components->info('Ku Chi Tea database setup command finished. Review the output above before opening the site.');
        return self::SUCCESS;
    }
}
