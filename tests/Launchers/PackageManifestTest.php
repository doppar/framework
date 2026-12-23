<?php

namespace Tests\Unit\Launchers;

use Phaseolies\Launchers\PackageManifest;
use PHPUnit\Framework\TestCase;

class PackageManifestTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/doppar-manifest-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/vendor/composer', 0755, true);
    }

    protected function tearDown(): void
    {
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }

        rmdir($this->root);
    }

    private function install(array $extras, array $root = []): void
    {
        $packages = array_map(
            static fn(string $name, mixed $extra): array => ['name' => $name] + ($extra === null ? [] : ['extra' => $extra]),
            array_keys($extras),
            $extras
        );

        file_put_contents($this->root . '/vendor/composer/installed.json', json_encode(['packages' => $packages]));
        file_put_contents($this->root . '/composer.json', json_encode($root));
        clearstatcache();
    }

    private function manifest(): PackageManifest
    {
        return new PackageManifest($this->root . '/');
    }

    public function testItFindsTheLaunchersOfInstalledPackages(): void
    {
        $this->install([
            'acme/plain' => null,
            'acme/other' => ['branch-alias' => ['dev-master' => '4.x-dev']],
            'doppar/queue' => ['doppar' => ['launchers' => ['\Doppar\Queue\QueueLauncher']]],
            'acme/service-provider' => ['doppar' => ['providers' => ['Acme\RemovedServiceProvider']]],
            'acme/string' => ['doppar' => ['launchers' => 'Acme\StringLauncher']],
            'acme/two' => ['doppar' => ['launchers' => ['Acme\One', 'Acme\Two', '\Acme\One']]],
            'acme/broken' => ['doppar' => ['launchers' => [null, 5, ['x']]]],
        ]);

        $this->assertSame([
            'doppar/queue' => ['Doppar\Queue\QueueLauncher'],
            'acme/string' => ['Acme\StringLauncher'],
            'acme/two' => ['Acme\One', 'Acme\Two'],
        ], $this->manifest()->packages());
        $this->assertCount(4, $this->manifest()->launchers());
        $this->assertTrue($this->manifest()->discovers('\Doppar\Queue\QueueLauncher'));
        $this->assertFalse($this->manifest()->discovers('Doppar\Ripple\RippleLauncher'));
    }

    public function testTheApplicationCanOptOut(): void
    {
        $extras = [
            'acme/a' => ['doppar' => ['launchers' => ['Acme\A']]],
            'acme/b' => ['doppar' => ['launchers' => ['Acme\B']]],
        ];

        $this->install($extras, ['extra' => ['doppar' => ['dont-discover' => ['acme/a']]]]);
        $this->assertSame(['Acme\B'], $this->manifest()->launchers());

        $this->install($extras, ['extra' => ['doppar' => ['dont-discover' => ['*']]]]);
        $this->assertSame([], $this->manifest()->launchers());
    }

    public function testTheListIsCachedUntilTheInstalledPackagesChange(): void
    {
        $this->install(['acme/a' => ['doppar' => ['launchers' => ['Acme\A']]]]);

        $this->assertFalse($this->manifest()->isCached());
        $this->assertSame(['Acme\A'], $this->manifest()->launchers());
        $this->assertTrue($this->manifest()->isCached());

        $cache = $this->root . '/storage/framework/cache/packages.php';
        file_put_contents($cache, str_replace('Acme', 'Cached', (string) file_get_contents($cache)));
        $this->assertSame(['Cached\A'], $this->manifest()->launchers());

        $this->install([
            'acme/a' => ['doppar' => ['launchers' => ['Acme\A']]],
            'acme/b' => ['doppar' => ['launchers' => ['Acme\B']]],
        ]);

        $this->assertFalse($this->manifest()->isCached());
        $this->assertSame(['Acme\A', 'Acme\B'], $this->manifest()->launchers());
        $this->assertSame([$cache], glob(dirname($cache) . '/*'));
    }

    public function testADamagedCacheOrPackageListIsNotFatal(): void
    {
        $this->install(['acme/a' => ['doppar' => ['launchers' => ['Acme\A']]]]);
        mkdir($this->root . '/storage/framework/cache', 0755, true);
        file_put_contents($this->root . '/storage/framework/cache/packages.php', '<?php return 1;');

        $this->assertSame(['Acme\A'], $this->manifest()->launchers());

        file_put_contents($this->root . '/vendor/composer/installed.json', '{');
        clearstatcache();

        $this->assertSame([], $this->manifest()->launchers());
    }

    public function testNothingIsWrittenWithoutInstalledPackages(): void
    {
        $this->assertSame([], $this->manifest()->launchers());
        $this->assertDirectoryDoesNotExist($this->root . '/storage');
    }

    public function testTheListIsUsedWhenItCannotBeCached(): void
    {
        $this->install(['acme/a' => ['doppar' => ['launchers' => ['Acme\A']]]]);
        file_put_contents($this->root . '/storage', '');

        $this->assertSame(['Acme\A'], $this->manifest()->launchers());
        $this->assertFalse($this->manifest()->isCached());
    }
}
