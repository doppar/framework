<?php

namespace Phaseolies\Console\Commands;

use Phaseolies\Application;
use Phaseolies\Console\Schedule\Command;
use Phaseolies\Launchers\PackageManifest;
use Symfony\Component\Process\Process;

class DopparInstallCommand extends Command
{
    /**
     * The name of the console command.
     *
     * @var string
     */
    protected $name = 'package:install';

    /**
     * The description of the console command.
     *
     * @var string
     */
    protected $description = 'Install doppar packages interactively with user prompts';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle(): int
    {
        if ($this->confirm('Do you want to install authentication?', false)) {
            $this->installAuthentication();
        }

        if ($this->confirm('Do you want to install dopapr axios?', false)) {
            $this->installAxios();
        }

        $this->info('Doppar installation completed.');
        $this->newLine();
        $this->info('Version: v' . Application::VERSION);

        return Command::SUCCESS;
    }

    /**
     * Install doppar foyer
     *
     * @return void
     */
    protected function installAuthentication(): void
    {
        $this->info('Installing doppar foyer...');

        $process = new Process(['composer', 'require', 'doppar/foyer']);
        $process->setTimeout(300);

        $process->run(function ($type, $buffer) {
            echo $buffer;
        });

        if (!$process->isSuccessful()) {
            $this->error('Foyer could not be installed.');

            return;
        }

        $this->info('Foyer installed successfully.');

        if (!(new PackageManifest(base_path()))->discovers('Doppar\Foyer\FoyerLauncher')) {
            $this->line('Add \Doppar\Foyer\FoyerLauncher::class to the launchers in runtime/config/app.php.');
        }

        $this->line('Now run: php pool auth:install');
    }

    /**
     * Install doppar axios
     *
     * @return void
     */
    protected function installAxios(): void
    {
        $this->info('Installing doppar axios...');

        $process1 = new Process(['composer', 'require', 'doppar/axios']);
        $process1->setTimeout(300);

        $process1->run(function ($type, $buffer) {
            echo $buffer;
        });

        $this->info('Axios installed successfully.');
    }
}
