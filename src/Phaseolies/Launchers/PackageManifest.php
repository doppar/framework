<?php

namespace Phaseolies\Launchers;

class PackageManifest
{
    /**
     * @var string
     */
    private string $installedPath;

    /**
     * @var string
     */
    private string $composerPath;

    /**
     * @var string
     */
    private string $cachePath;

    /**
     * @param string $basePath
     */
    public function __construct(string $basePath)
    {
        $basePath = rtrim($basePath, '\/');

        $this->installedPath = $basePath . '/vendor/composer/installed.json';
        $this->composerPath = $basePath . '/composer.json';
        $this->cachePath = $basePath . '/storage/framework/cache/packages.php';
    }

    /**
     * Get the launchers of all discovered packages.
     *
     * @return array<int, string>
     */
    public function launchers(): array
    {
        return array_values(array_unique(array_merge(...array_values($this->packages()))));
    }

    /**
     * Get the discovered packages with their launchers.
     *
     * @return array<string, array<int, string>>
     */
    public function packages(): array
    {
        return $this->cached() ?? $this->discover();
    }

    /**
     * Read the installed packages again and cache their launchers.
     *
     * @return array<string, array<int, string>>
     */
    public function discover(): array
    {
        clearstatcache();

        $key = $this->key();

        if ($key === null) {
            return [];
        }

        $ignored = (array) ($this->read($this->composerPath)['extra']['doppar']['dont-discover'] ?? []);
        $packages = [];

        foreach ($this->read($this->installedPath)['packages'] ?? [] as $package) {
            $name = $package['name'] ?? null;
            $launchers = (array) ($package['extra']['doppar']['launchers'] ?? []);

            if (!is_string($name) || in_array('*', $ignored, true) || in_array($name, $ignored, true)) {
                continue;
            }

            $launchers = array_map(
                static fn(string $launcher): string => ltrim($launcher, '\\'),
                array_filter($launchers, is_string(...))
            );

            if ($launchers !== []) {
                $packages[$name] = array_values(array_unique($launchers));
            }
        }

        $this->store(['key' => $key, 'packages' => $packages]);

        return $packages;
    }

    /**
     * Determine if a launcher is loaded without being listed in the configuration.
     *
     * @param string $launcher
     * @return bool
     */
    public function discovers(string $launcher): bool
    {
        return in_array(ltrim($launcher, '\\'), array_merge(...array_values($this->discover())), true);
    }

    /**
     * Determine if the cached list belongs to the installed packages.
     *
     * @return bool
     */
    public function isCached(): bool
    {
        return $this->cached() !== null;
    }

    /**
     * Get the cached list while it belongs to the installed packages.
     *
     * @return array<string, array<int, string>>|null
     */
    private function cached(): ?array
    {
        $cached = is_file($this->cachePath) ? include $this->cachePath : null;

        return is_array($cached) && isset($cached['key'], $cached['packages']) && $cached['key'] === $this->key()
            ? $cached['packages']
            : null;
    }

    /**
     * Identify the current state of the installed packages.
     *
     * @return string|null
     */
    private function key(): ?string
    {
        if (!is_file($this->installedPath)) {
            return null;
        }

        $key = $this->installedPath;

        foreach ([$this->installedPath, $this->composerPath] as $path) {
            $key .= is_file($path) ? '|' . filemtime($path) . '|' . filesize($path) : '|';
        }

        return $key;
    }

    /**
     * Read a JSON file.
     *
     * @param string $path
     * @return array<string, mixed>
     */
    private function read(string $path): array
    {
        $contents = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        return is_array($contents) ? $contents : [];
    }

    /**
     * Write the list to the cache.
     *
     * @param array<string, mixed> $manifest
     * @return void
     */
    private function store(array $manifest): void
    {
        $directory = dirname($this->cachePath);

        if ((!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) || !is_writable($directory)) {
            return;
        }

        $temporary = $this->cachePath . '.tmp.' . bin2hex(random_bytes(6));

        if (@file_put_contents($temporary, '<?php return ' . var_export($manifest, true) . ';') === false || !@rename($temporary, $this->cachePath)) {
            @unlink($temporary);

            return;
        }

        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($this->cachePath, true);
        }
    }
}
