<?php

namespace Phaseolies;

use Composer\Script\Event;
use Phaseolies\Launchers\PackageManifest;

class Installer
{
    public static function postCreateProject(Event $event)
    {
        $io = $event->getIO();

        $io->write("<info>🎉 Setting up doppar skeleton application...</info>");

        if (!file_exists('env.toml')) {
            copy('env.toml.example', 'env.toml');
            $io->write("<comment>  ✓ Created env.toml file from env.toml.example</comment>");
        }
    }

    /**
     * Find the launchers of the installed packages.
     *
     * @param Event $event
     * @return void
     */
    public static function postAutoloadDump(Event $event): void
    {
        foreach ((new PackageManifest((string) getcwd()))->discover() as $package => $launchers) {
            $event->getIO()->write("<info>Discovered launcher:</info> {$package}");
        }
    }
}
