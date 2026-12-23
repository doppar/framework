<?php

namespace Phaseolies\Console\Commands;

use Phaseolies\Console\Schedule\Command;
use Phaseolies\Launchers\PackageManifest;

class PackageDiscoverCommand extends Command
{
    /**
     * The name of the console command.
     *
     * @var string
     */
    protected $name = 'package:discover';

    /**
     * The description of the console command.
     *
     * @var string
     */
    protected $description = 'Find the launchers of the installed packages and cache them';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle(): int
    {
        return $this->executeWithTiming(function (): int {
            $manifest = new PackageManifest(base_path());
            $packages = $manifest->discover();

            foreach ($packages as $package => $launchers) {
                $this->line("  <fg=green>{$package}</> <fg=white>" . implode(', ', $launchers) . '</>');
            }

            if ($packages === []) {
                $this->displayInfo('No installed package has a launcher.');

                return Command::SUCCESS;
            }

            if (!$manifest->isCached()) {
                $this->displayError('The launchers could not be cached. Make storage/framework/cache writable.');

                return Command::FAILURE;
            }

            $this->displaySuccess('Package launchers discovered successfully.');

            return Command::SUCCESS;
        });
    }
}
