<?php

namespace Phaseolies\Console\Commands;

use Closure;
use Phaseolies\Console\Schedule\Command;
use Phaseolies\Console\Support\InteractsWithFrontendScaffoldState;
use Phaseolies\Launchers\PackageManifest;
use RuntimeException;
use Symfony\Component\Process\Process;

class FrontendInstallCommand extends Command
{
    use InteractsWithFrontendScaffoldState;

    /**
     * @var string
     */
    protected $name = 'frontend:install {--force : Overwrite existing frontend files} {--install : Install dependencies after scaffolding}';

    /**
     * @var string
     */
    protected $description = 'Install a Vite-powered client frontend stack for Doppar';

    /**
     * The launcher registered by the Inertia bridge package.
     */
    protected const INERTIA_LAUNCHER = 'Doppar\\InertiaBridge\\InertiaLauncher';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle(): int
    {
        return $this->executeWithTiming(function () {
            $this->renderInstallationWelcome();

            if (!$this->confirm('Shall we set up the frontend for you?', true)) {
                $this->newLine();
                $this->displayInfo('Frontend installation aborted.');

                return Command::SUCCESS;
            }

            $cssStack = strtolower($this->choice(
                'Which CSS stack do you want to install?',
                ['Tailwind', 'Bootstrap', 'None'],
                0
            ));

            $framework = strtolower($this->choice(
                'Which client framework do you want to use?',
                ['Vanilla', 'React', 'Vue', 'Svelte'],
                0
            ));

            $inertia = $this->usesClientFramework($framework) && $this->confirm(
                'Do you want to use Inertia?',
                false
            );

            $ssr = $inertia && $this->confirm(
                'Do you want server-side rendering (SSR)?',
                false
            );

            $typescript = $this->confirm(
                'Do you want TypeScript support?',
                in_array($framework, ['react', 'vue', 'svelte'], true)
            );

            $installDependencies = (bool) ($this->option('install') ?: $this->confirm(
                'Do you want to install frontend dependencies now?',
                false
            ));

            $packageManager = $installDependencies
                ? strtolower($this->choice('Which package manager should be used?', ['npm', 'pnpm', 'yarn'], 0))
                : 'npm';

            $requiresBridge = $inertia && !class_exists(self::INERTIA_LAUNCHER);

            if ($requiresBridge && !$this->requireInertiaBridge()) {
                $inertia = $ssr = $requiresBridge = false;
            }

            $options = [
                'cssStack' => $cssStack,
                'framework' => $framework,
                'inertia' => $inertia,
                'ssr' => $ssr,
                'typescript' => $typescript,
                'installDependencies' => $installDependencies,
                'packageManager' => $packageManager,
                'force' => (bool) $this->option('force'),
            ];

            $state = $this->resumeFrontendScaffoldState($options);

            if ($requiresBridge) {
                $state['composer'] = array_values(array_unique([...$state['composer'] ?? [], 'doppar/inertia-bridge']));
                $this->saveFrontendScaffoldState($state);
            }

            try {
                $this->trackFrontendDirectories($state, $inertia);
                $this->ensureClientDirectories();
                $this->prepareDependencyArtifacts($state, $packageManager, $installDependencies);
                $this->writeFrontendFiles($options, $state);
                $manualSteps = $inertia ? $this->installInertiaServerSide($state, $ssr) : [];

                if ($installDependencies) {
                    $this->rememberFrontendDirectoryLifecycle($state, base_path('node_modules'));
                    $this->installNodeDependencies($packageManager);
                    $this->rememberFrontendFileChecksum($state, $this->dependencyLockFile($packageManager));
                }
            } finally {
                $this->saveFrontendScaffoldState($state);
            }

            $this->displaySuccess('Frontend scaffolding installed successfully.');
            $this->line('<fg=cyan>Client folder</>  : <fg=white>' . client_path() . '</>');
            $this->line('<fg=cyan>Entry file</>     : <fg=white>' . $this->entryFilePath($framework, $typescript) . '</>');

            if (!$inertia) {
                $this->line('<fg=cyan>Usage in Odo</>  : <fg=white>#vite(\'' . $this->entryFilePath($framework, $typescript) . '\')</>');

                return Command::SUCCESS;
            }

            $this->line('<fg=cyan>Pages folder</>   : <fg=white>' . client_path('js/Pages') . '</>');
            $this->line('<fg=cyan>Root view</>      : <fg=white>templates/views/app.odo.php</>');

            if ($ssr) {
                $this->line('<fg=cyan>SSR server</>     : <fg=white>' . $packageManager . ' run build && php pool inertia:start-ssr</>');
            }

            foreach ($manualSteps as $step) {
                $this->displayWarning($step);
            }

            return Command::SUCCESS;
        });
    }

    /**
     * Render the frontend installer welcome banner.
     *
     * @return void
     */
    protected function renderInstallationWelcome(): void
    {
        $this->newLine();

        foreach ($this->installationWelcomeBannerLines() as $line) {
            $this->line($line);
        }

        $this->newLine();
    }

    /**
     * Ensure the expected client and storage directories exist.
     *
     * @return void
     */
    protected function ensureClientDirectories(): void
    {
        foreach (
            [
                client_path(),
                client_path('css'),
                client_path('js'),
                storage_path('framework'),
            ] as $directory
        ) {
            if (!is_dir($directory)) {
                mkdir($directory, 0777, true);
            }
        }
    }

    /**
     * Write all generated frontend files.
     *
     * @param array<string, mixed> $options
     * @return void
     */
    protected function writeFrontendFiles(array $options, array &$state): void
    {
        $framework = $options['framework'];
        $inertia = $options['inertia'];
        $typescript = $options['typescript'];
        $cssStack = $options['cssStack'];
        $force = $options['force'];

        $files = [
            base_path('package.json') => $this->packageJson($framework, $cssStack, $typescript, $inertia, $options['ssr']),
            base_path('vite.config.js') => $this->viteConfig($framework, $typescript, $inertia, $options['ssr']),
            client_path('css/app.css') => $this->clientCss($cssStack),
            client_path('js/' . $this->bootstrapFilename($typescript)) => $this->bootstrapFile($cssStack, $typescript),
            client_path('js/' . $this->entryFilename($framework, $typescript)) => $this->entryFile($framework, $cssStack, $typescript, $inertia),
        ];

        if ($inertia) {
            $files[base_path('templates/views/app.odo.php')] = $this->renderFrontendStub('views/inertia/app.stub', [
                'entry' => $this->entryFilePath($framework, $typescript),
            ]);
        } else {
            $files[base_path('templates/views/layouts/app.odo.php')] = $this->appLayoutView($framework, $typescript);
            $files[base_path('templates/views/welcome.odo.php')] = $this->welcomeView($framework, $typescript);
        }

        if ($cssStack === 'tailwind') {
            $files[base_path('postcss.config.js')] = $this->postcssConfig();
        }

        if ($typescript) {
            $files[base_path('tsconfig.json')] = $this->tsconfig($framework);
        }

        foreach ($this->frameworkComponentFiles($framework, $typescript, $inertia) as $path => $contents) {
            $files[$path] = $contents;
        }

        foreach ($files as $path => $contents) {
            $this->writeFile($path, $contents, $force, $state);
        }
    }

    /**
     * Build the terminal welcome banner lines.
     *
     * @return array<int, string>
     */
    protected function installationWelcomeBannerLines(): array
    {
        return [
            '<fg=white;bg=blue>  Welcome to the <options=bold>Doppar Frontend</> installation wizard.  </>',
            '',
            '<fg=#807DFC;options=bold>██████╗  ██████╗ ██████╗ ██████╗  █████╗ ██████╗</>',
            '<fg=#807DFC;options=bold>██╔══██╗██╔═══██╗██╔══██╗██╔══██╗██╔══██╗██╔══██╗</>',
            '<fg=#807DFC;options=bold>██║  ██║██║   ██║██████╔╝██████╔╝███████║██████╔╝</>',
            '<fg=#807DFC;options=bold>██║  ██║██║   ██║██╔═══╝ ██╔═══╝ ██╔══██║██╔══██╗</>',
            '<fg=#807DFC;options=bold>██████╔╝╚██████╔╝██║     ██║     ██║  ██║██║  ██║</>',
            '<fg=#807DFC;options=bold>╚═════╝  ╚═════╝ ╚═╝     ╚═╝     ╚═╝  ╚═╝╚═╝  ╚═╝</>',
            '',
            '<fg=yellow>We will now walk through your frontend stack setup step by step.</>',
        ];
    }

    /**
     * Write a single generated file, respecting --force.
     *
     * @param string $path
     * @param string $contents
     * @param bool $force
     * @return void
     */
    protected function writeFile(string $path, string $contents, bool $force, array &$state): void
    {
        if (file_exists($path) && !$force) {
            $this->displayWarning("Skipped existing file: {$path} (use --force to overwrite)");
            return;
        }

        $this->rememberFrontendFileMutation($state, $path);

        $directory = dirname($path);
        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        file_put_contents($path, $contents);
        $this->rememberFrontendFileChecksum($state, $path);
        $this->line("  <fg=green>Wrote</> <fg=white>{$path}</>");
    }

    /**
     * Install generated dependencies using the requested package manager.
     *
     * @param string $packageManager
     * @return void
     */
    protected function installNodeDependencies(string $packageManager): void
    {
        $commands = match ($packageManager) {
            'pnpm' => ['pnpm', 'install'],
            'yarn' => ['yarn', 'install'],
            default => ['npm', 'install'],
        };

        $this->line('<fg=yellow>Installing frontend dependencies...</>');

        $process = new Process($commands, base_path());
        $process->setTimeout(600);
        $process->run(function ($type, $buffer) {
            echo $buffer;
        });

        if (!$process->isSuccessful()) {
            $this->displayWarning('Dependency installation did not complete successfully. You can retry manually.');
            return;
        }

        $this->displayInfo('Frontend dependencies installed successfully.');
    }

    /**
     * Track frontend directories so uninstall can restore the project to its previous state.
     *
     * @param array<string, mixed> $state
     * @param bool $inertia
     * @return void
     */
    protected function trackFrontendDirectories(array &$state, bool $inertia = false): void
    {
        foreach ($this->trackedFrontendDirectories($inertia) as $directory) {
            $this->rememberFrontendDirectoryLifecycle($state, $directory);
        }

        if (!$inertia) {
            $this->rememberFrontendDirectoryLifecycle($state, template_path('views/layouts'), true);
        }
    }

    /**
     * Get the frontend directories owned by the scaffold lifecycle.
     *
     * @param bool $inertia
     * @return array<int, string>
     */
    protected function trackedFrontendDirectories(bool $inertia = false): array
    {
        $directories = [
            $this->projectPath('templates/client'),
            $this->projectPath('templates/client/css'),
            $this->projectPath('templates/client/js'),
            $this->projectPath('public/build'),
        ];

        if ($inertia) {
            $directories[] = $this->projectPath('templates/client/js/Pages');
            $directories[] = $this->projectPath('storage/framework/ssr');
        }

        return $directories;
    }

    /**
     * Resolve a project-relative filesystem path without requiring a booted Application instance.
     *
     * @param string $path
     * @return string
     */
    protected function projectPath(string $path = ''): string
    {
        $basePath = rtrim(getcwd() ?: '', DIRECTORY_SEPARATOR);

        $normalizedPath = trim(str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $path), DIRECTORY_SEPARATOR);

        return $normalizedPath === ''
            ? $basePath
            : $basePath . DIRECTORY_SEPARATOR . $normalizedPath;
    }

    /**
     * Get the relative client entry file path used by Vite and the directive.
     *
     * @param string $framework
     * @param bool $typescript
     * @return string
     */
    protected function entryFilePath(string $framework, bool $typescript): string
    {
        return 'templates/client/js/' . $this->entryFilename($framework, $typescript);
    }

    /**
     * Determine the generated client entry filename.
     *
     * @param string $framework
     * @param bool $typescript
     * @return string
     */
    protected function entryFilename(string $framework, bool $typescript): string
    {
        if ($framework === 'react') {
            return $typescript ? 'main.tsx' : 'main.jsx';
        }

        if (in_array($framework, ['vue', 'svelte'], true)) {
            return $typescript ? 'main.ts' : 'main.js';
        }

        return $typescript ? 'app.ts' : 'app.js';
    }

    /**
     * Generate the package.json contents.
     *
     * @param string $framework
     * @param string $cssStack
     * @param bool $typescript
     * @param bool $inertia
     * @param bool $ssr
     * @return string
     */
    protected function packageJson(string $framework, string $cssStack, bool $typescript, bool $inertia = false, bool $ssr = false): string
    {
        $dependencies = [];
        $devDependencies = [
            'vite' => '^7.0.0',
        ];

        if ($framework === 'react') {
            $dependencies['react'] = '^19.0.0';
            $dependencies['react-dom'] = '^19.0.0';
            $devDependencies['@vitejs/plugin-react'] = '^5.0.0';
        }

        if ($framework === 'vue') {
            $dependencies['vue'] = '^3.5.0';
            $devDependencies['@vitejs/plugin-vue'] = '^6.0.0';
        }

        if ($framework === 'svelte') {
            $dependencies['svelte'] = '^5.0.0';
            $devDependencies['@sveltejs/vite-plugin-svelte'] = '^6.0.0';
        }

        if ($inertia) {
            $dependencies[$this->inertiaPackage($framework)] = '^3.0.0';
            $devDependencies['@inertiajs/vite'] = '^3.0.0';
        }

        if ($cssStack === 'bootstrap') {
            $dependencies['bootstrap'] = '^5.3.3';
        }

        if ($cssStack === 'tailwind') {
            $devDependencies['postcss'] = '^8.4.49';
            $devDependencies['tailwindcss'] = '^4.0.0';
            $devDependencies['@tailwindcss/postcss'] = '^4.0.0';
        }

        if ($typescript) {
            $devDependencies['typescript'] = '^5.7.0';

            if ($framework === 'react') {
                $devDependencies['@types/react'] = '^19.0.0';
                $devDependencies['@types/react-dom'] = '^19.0.0';
            }
        }

        ksort($dependencies);
        ksort($devDependencies);

        return $this->renderFrontendStub('configs/package.stub', [
            'buildScript' => $ssr ? 'vite build && vite build --ssr --outDir storage/framework/ssr' : 'vite build',
            'dependenciesBlock' => $this->renderPackageEntries($dependencies),
            'devDependenciesBlock' => $this->renderPackageEntries($devDependencies),
        ]);
    }

    /**
     * Generate the Vite configuration file.
     *
     * @param string $framework
     * @param bool $typescript
     * @param bool $inertia
     * @param bool $ssr
     * @return string
     */
    protected function viteConfig(string $framework, bool $typescript, bool $inertia = false, bool $ssr = false): string
    {
        $entry = $this->entryFilePath($framework, $typescript);

        [$imports, $plugins] = match ($framework) {
            'react' => [["import react from '@vitejs/plugin-react';"], ['react()']],
            'vue' => [["import vue from '@vitejs/plugin-vue';"], ['vue()']],
            'svelte' => [["import { svelte } from '@sveltejs/vite-plugin-svelte';"], ['svelte()']],
            default => [[], []],
        };

        if ($inertia) {
            $imports[] = "import inertia from '@inertiajs/vite';";
            $plugins[] = 'inertia({ ssr: ' . ($ssr ? "'{$entry}'" : 'false') . ' })';
        }

        $plugins[] = 'dopparHotFile()';

        return $this->renderFrontendStub('configs/vite.stub', [
            'pluginImport' => implode("\n", $imports),
            'pluginArray' => implode("\n", array_map(fn(string $plugin) => "        {$plugin},", $plugins)),
            'entry' => $entry,
        ]);
    }

    /**
     * Get the Inertia client adapter package for the framework.
     *
     * @param string $framework
     * @return string
     */
    protected function inertiaPackage(string $framework): string
    {
        return $framework === 'vue' ? '@inertiajs/vue3' : '@inertiajs/' . $framework;
    }

    /**
     * Generate the client stylesheet.
     *
     * @param string $cssStack
     * @return string
     */
    protected function clientCss(string $cssStack): string
    {
        return $this->getFrontendStubContent('css/' . $cssStack . '.stub');
    }

    /**
     * Generate the main entry file.
     *
     * @param string $framework
     * @param string $cssStack
     * @param bool $typescript
     * @param bool $inertia
     * @return string
     */
    protected function entryFile(string $framework, string $cssStack, bool $typescript, bool $inertia = false): string
    {
        if ($inertia) {
            return $this->renderFrontendStub('entries/inertia.stub', [
                'inertiaPackage' => $this->inertiaPackage($framework),
                'appOptions' => $framework === 'react' ? "\n    strictMode: true," : '',
            ]);
        }

        $bootstrapImport = "import './bootstrap';\n";

        return $this->renderFrontendStub(
            'entries/' . $this->entryStubName($framework, $typescript),
            ['bootstrapImport' => $bootstrapImport]
        );
    }

    /**
     * Generate framework component files.
     *
     * The welcome component reads its runtime details from the window when mounted
     * on its own, and from the page props when it is an Inertia page.
     *
     * @param string $framework
     * @param bool $typescript
     * @param bool $inertia
     * @return array<string, string>
     */
    protected function frameworkComponentFiles(string $framework, bool $typescript, bool $inertia = false): array
    {
        $windowRuntime = 'const runtime = window.__DOPPAR_FRONTEND__ ?? {};';

        [$file, $stub, $replacements] = match ($framework) {
            'react' => [
                $typescript ? '.tsx' : '.jsx',
                $typescript ? 'react.tsx.stub' : 'react.jsx.stub',
                $inertia
                    ? ['runtimeSetup' => '', 'componentName' => 'Welcome', 'componentProps' => $typescript ? 'runtime: DopparRuntime' : 'runtime']
                    : [
                        'runtimeSetup' => ($typescript
                            ? 'const runtime = (window as Window & { __DOPPAR_FRONTEND__?: DopparRuntime }).__DOPPAR_FRONTEND__ ?? {};'
                            : $windowRuntime) . "\n\n",
                        'componentName' => 'App',
                        'componentProps' => '',
                    ],
            ],
            'vue' => [
                '.vue',
                'vue.stub',
                ['runtimeSetup' => $inertia
                    ? "const runtime = defineProps(['version', 'phpVersion', 'logoUrl']);\ndefineOptions({ inheritAttrs: false });"
                    : $windowRuntime],
            ],
            'svelte' => [
                '.svelte',
                'svelte.stub',
                ['runtimeSetup' => $inertia ? 'const runtime = $props();' : $windowRuntime],
            ],
            default => [null, null, []],
        };

        if ($file === null) {
            return [];
        }

        return [
            client_path('js/' . ($inertia ? 'Pages/Welcome' : 'App') . $file) => $this->renderFrontendStub('components/' . $stub, $replacements),
        ];
    }

    /**
     * Wire the Inertia launcher, middleware and welcome page into the application.
     *
     * @param array<string, mixed> $state
     * @param bool $ssr
     * @return array<int, string>
     */
    protected function installInertiaServerSide(array &$state, bool $ssr = false): array
    {
        if (
            !(new PackageManifest(base_path()))->discovers(self::INERTIA_LAUNCHER)
            && !$this->patchFrontendFile($state, base_path('runtime/config/app.php'), fn(string $contents) => $this->registerInertiaLauncher($contents))
        ) {
            return [
                'Register \\' . self::INERTIA_LAUNCHER . '::class in the "launchers" array of runtime/config/app.php.',
                'Create the Inertia middleware with `php pool inertia:middleware`.',
                'Add \\App\\Http\\Middleware\\HandleInertiaRequests::class to the "web" middleware group in src/Http/Gateway.php.',
                "Render the welcome page with inertia('Welcome') from your home route.",
            ];
        }

        $middleware = base_path('src/Http/Middleware/HandleInertiaRequests.php');

        if (!is_file($middleware)) {
            $this->rememberFrontendFileMutation($state, $middleware);

            if (!$this->generateInertiaMiddleware() || !is_file($middleware)) {
                return [
                    'Create the Inertia middleware with `php pool inertia:middleware`.',
                    'Add \\App\\Http\\Middleware\\HandleInertiaRequests::class to the "web" middleware group in src/Http/Gateway.php.',
                    "Render the welcome page with inertia('Welcome') from your home route.",
                ];
            }

            $this->rememberFrontendFileChecksum($state, $middleware);
            $this->line("  <fg=green>Wrote</> <fg=white>{$middleware}</>");
        }

        if (!$ssr) {
            $this->patchFrontendFile($state, base_path('env.toml'), fn(string $contents) => $this->disableInertiaSsr($contents));
        }

        $steps = [];

        if (!$this->patchFrontendFile($state, base_path('src/Http/Gateway.php'), fn(string $contents) => $this->registerInertiaMiddleware($contents))) {
            $steps[] = 'Add \\App\\Http\\Middleware\\HandleInertiaRequests::class to the "web" middleware group in src/Http/Gateway.php.';
        }

        if (!$this->patchFrontendFile($state, base_path('src/Http/Controllers/WelcomeController.php'), fn(string $contents) => $this->renderWelcomeWithInertia($contents))) {
            $steps[] = "Render the welcome page with inertia('Welcome') from your home route.";
        }

        return $steps;
    }

    /**
     * Generate the Inertia middleware in a fresh process that loads the bridge launcher.
     *
     * @return bool
     */
    protected function generateInertiaMiddleware(): bool
    {
        return (new Process([PHP_BINARY, base_path('pool'), 'inertia:middleware'], base_path()))->run() === 0;
    }

    /**
     * Install the Inertia bridge package with Composer.
     *
     * @return bool
     */
    protected function requireInertiaBridge(): bool
    {
        $this->line('<fg=yellow>Installing doppar/inertia-bridge...</>');

        if ($this->runComposer(['require', 'doppar/inertia-bridge'])) {
            return true;
        }

        $this->displayWarning('doppar/inertia-bridge could not be installed, so the frontend is set up without Inertia. Run `composer require doppar/inertia-bridge` and `php pool frontend:install --force` to add it.');

        return false;
    }

    /**
     * Turn off Inertia SSR for an app built without an SSR entry.
     *
     * @param string $contents
     * @return string
     */
    protected function disableInertiaSsr(string $contents): string
    {
        if (preg_match('/^\s*INERTIA_SSR\s*=/m', $contents)) {
            return $contents;
        }

        return rtrim($contents) . "\n\nINERTIA_SSR = false\n";
    }

    /**
     * Append the Inertia launcher to the application launchers.
     *
     * @param string $contents
     * @return string|null
     */
    protected function registerInertiaLauncher(string $contents): ?string
    {
        if (str_contains($contents, 'InertiaLauncher::class')) {
            return $contents;
        }

        return $this->appendToArray($contents, '([\'"])launchers\2\s*=>\s*\[', '\\' . self::INERTIA_LAUNCHER . '::class');
    }

    /**
     * Apply a patch to an existing application file, keeping a backup for uninstall.
     *
     * @param array<string, mixed> $state
     * @param string $path
     * @param Closure(string): ?string $patch
     * @return bool
     */
    protected function patchFrontendFile(array &$state, string $path, Closure $patch): bool
    {
        if (!is_file($path)) {
            return false;
        }

        $contents = (string) file_get_contents($path);
        $patched = $patch($contents);

        if ($patched === null) {
            return false;
        }

        if ($patched !== $contents) {
            $this->rememberFrontendFileMutation($state, $path);
            file_put_contents($path, $patched);
            $this->rememberFrontendFilePatch($state, $path, $contents, $patched);
            $this->rememberFrontendFileChecksum($state, $path);
            $this->line("  <fg=green>Updated</> <fg=white>{$path}</>");
        }

        return true;
    }

    /**
     * Append the Inertia middleware to the "web" middleware group.
     *
     * @param string $contents
     * @return string|null
     */
    protected function registerInertiaMiddleware(string $contents): ?string
    {
        if (str_contains($contents, 'HandleInertiaRequests::class')) {
            return $contents;
        }

        return $this->appendToArray($contents, '\$middlewareGroups\s*=\s*\[\s*([\'"])web\2\s*=>\s*\[', '\App\Http\Middleware\HandleInertiaRequests::class');
    }

    /**
     * Append an entry to the multi-line PHP array opened by the given pattern.
     *
     * The pattern must contain exactly one capture group.
     *
     * @param string $contents
     * @param string $opening
     * @param string $entry
     * @return string|null
     */
    protected function appendToArray(string $contents, string $opening, string $entry): ?string
    {
        $patched = preg_replace_callback(
            '/(' . $opening . ')([^\]]*?)(\R([ \t]*))\]/',
            fn(array $match) => $match[1] . $this->withTrailingComma($match[3]) . "\n" . $match[5] . "    {$entry}," . $match[4] . ']',
            $contents,
            1,
            $count
        );

        return $count === 1 ? $patched : null;
    }

    /**
     * Ensure the last entry of PHP array entries ends with a comma.
     *
     * @param string $entries
     * @return string
     */
    protected function withTrailingComma(string $entries): string
    {
        $offset = 0;
        $end = null;
        $last = null;

        foreach (token_get_all('<?php ' . $entries) as $token) {
            $text = is_array($token) ? $token[1] : $token;
            $offset += strlen($text);

            if (!is_array($token) || !in_array($token[0], [T_OPEN_TAG, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                $last = $text;
                $end = $offset - 6;
            }
        }

        if ($end === null || $last === ',') {
            return rtrim($entries);
        }

        return rtrim(substr($entries, 0, $end) . ',' . substr($entries, $end));
    }

    /**
     * Render the default welcome page through Inertia.
     *
     * @param string $contents
     * @return string|null
     */
    protected function renderWelcomeWithInertia(string $contents): ?string
    {
        if (str_contains($contents, "inertia('Welcome'")) {
            return $contents;
        }

        $patched = preg_replace_callback(
            "/^([ \t]*)return view\('welcome'\);/m",
            fn(array $match) => $match[1] . "return inertia('Welcome', [\n"
                . $match[1] . "    'version' => 'v' . \\Phaseolies\\Application::VERSION,\n"
                . $match[1] . "    'phpVersion' => 'PHP ' . PHP_VERSION,\n"
                . $match[1] . "    'logoUrl' => enqueue('logo.png'),\n"
                . $match[1] . ']);',
            $contents,
            -1,
            $count
        );

        return $count === 1 ? $patched : null;
    }

    /**
     * Generate the shared client bootstrap file.
     *
     * @param string $cssStack
     * @param bool $typescript
     * @return string
     */
    protected function bootstrapFile(string $cssStack, bool $typescript): string
    {
        $bootstrapVendorImport = $cssStack === 'bootstrap'
            ? "import 'bootstrap/dist/js/bootstrap.bundle.min.js';\n"
            : '';

        return $this->renderFrontendStub(
            'entries/' . ($typescript ? 'bootstrap.ts.stub' : 'bootstrap.js.stub'),
            [
                'bootstrapVendorImport' => $bootstrapVendorImport,
            ]
        );
    }

    /**
     * Generate the PostCSS configuration.
     *
     * @return string
     */
    protected function postcssConfig(): string
    {
        return $this->getFrontendStubContent('configs/postcss.stub');
    }

    /**
     * Generate a TypeScript configuration tuned for the chosen stack.
     *
     * @param string $framework
     * @return string
     */
    protected function tsconfig(string $framework): string
    {
        return $this->renderFrontendStub('configs/tsconfig.stub', [
            'jsxOption' => $framework === 'react' ? '        "jsx": "react-jsx",' : '',
        ]);
    }

    /**
     * Track dependency-related files so uninstall can restore them.
     *
     * @param array<string, mixed> $state
     * @param string $packageManager
     * @param bool $installDependencies
     * @return void
     */
    protected function prepareDependencyArtifacts(array &$state, string $packageManager, bool $installDependencies): void
    {
        if (!$installDependencies) {
            return;
        }

        $this->rememberFrontendFileMutation($state, $this->dependencyLockFile($packageManager));
    }

    /**
     * Get the lock file written by the given package manager.
     *
     * @param string $packageManager
     * @return string
     */
    protected function dependencyLockFile(string $packageManager): string
    {
        return match ($packageManager) {
            'pnpm' => base_path('pnpm-lock.yaml'),
            'yarn' => base_path('yarn.lock'),
            default => base_path('package-lock.json'),
        };
    }

    /**
     * Determine whether the selected stack uses a client-rendered welcome screen.
     *
     * @param string $framework
     * @return bool
     */
    protected function usesClientFramework(string $framework): bool
    {
        return in_array($framework, ['react', 'vue', 'svelte'], true);
    }

    /**
     * Build the welcome view contents for the selected stack.
     *
     * @param string $framework
     * @param bool $typescript
     * @return string
     */
    protected function welcomeView(string $framework, bool $typescript): string
    {
        if ($this->usesClientFramework($framework)) {
            return $this->getFrontendStubContent('views/welcome/client.stub');
        }

        return $this->getFrontendStubContent('views/welcome/plain.stub');
    }

    /**
     * Build the client-backed app layout view.
     *
     * @param string $framework
     * @param bool $typescript
     * @return string
     */
    protected function appLayoutView(string $framework, bool $typescript): string
    {
        return $this->renderFrontendStub('views/layouts/app.stub', [
            'entry' => $this->entryFilePath($framework, $typescript),
        ]);
    }

    /**
     * Resolve the shared bootstrap filename for the chosen stack.
     *
     * @param bool $typescript
     * @return string
     */
    protected function bootstrapFilename(bool $typescript): string
    {
        return $typescript ? 'bootstrap.ts' : 'bootstrap.js';
    }

    /**
     * Resolve the entry stub filename for the chosen stack.
     *
     * @param string $framework
     * @param bool $typescript
     * @return string
     */
    protected function entryStubName(string $framework, bool $typescript): string
    {
        return match ($framework) {
            'react' => $typescript ? 'react.ts.stub' : 'react.js.stub',
            'vue' => 'vue.stub',
            'svelte' => $typescript ? 'svelte.ts.stub' : 'svelte.js.stub',
            default => 'vanilla.stub',
        };
    }

    /**
     * Render a frontend scaffold stub with placeholder replacements.
     *
     * @param string $stubName
     * @param array<string, string> $replacements
     * @return string
     */
    protected function renderFrontendStub(string $stubName, array $replacements = []): string
    {
        $content = $this->getFrontendStubContent($stubName);

        foreach ($replacements as $key => $value) {
            $content = str_replace('{{ ' . $key . ' }}', $value, $content);
        }

        return $content;
    }

    /**
     * Load a frontend scaffold stub from disk.
     *
     * @param string $stubName
     * @return string
     */
    protected function getFrontendStubContent(string $stubName): string
    {
        $stubPath = __DIR__
            . DIRECTORY_SEPARATOR . 'stubs'
            . DIRECTORY_SEPARATOR . 'frontend'
            . DIRECTORY_SEPARATOR . str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $stubName);

        if (!file_exists($stubPath)) {
            throw new RuntimeException('Stub not found: ' . $stubPath);
        }

        return (string) file_get_contents($stubPath);
    }

    /**
     * Render a map of package versions as a JSON block.
     *
     * @param array<string, string> $packages
     * @return string
     */
    protected function renderPackageEntries(array $packages): string
    {
        if ($packages === []) {
            return '';
        }

        $lines = [];

        foreach ($packages as $package => $version) {
            $lines[] = '        "' . $package . '": "' . $version . '"';
        }

        return "\n" . implode(",\n", $lines) . "\n    ";
    }
}
