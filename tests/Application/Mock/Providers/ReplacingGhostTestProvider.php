<?php

namespace Tests\Application\Mock\Providers;

use Phaseolies\Launchers\ServiceLauncher;
use Phaseolies\Launchers\GhostableLauncher;

class ReplacingGhostTestProvider extends ServiceLauncher implements GhostableLauncher
{
    public function register(): void
    {
        $this->app->singleton('ghost.service', fn() => 'replaced-value');
    }

    public function launch(): void {}

    public function ghosts(): array
    {
        return ['ghost.service'];
    }
}
