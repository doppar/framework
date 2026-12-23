<?php

namespace Tests\Unit\Console;

require_once __DIR__ . '/Support/CommandTestEnvironment.php';

use Phaseolies\Console\Commands\FrontendInstallCommand;
use Phaseolies\Console\Commands\FrontendUninstallCommand;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Console\Support\CommandTestEnvironment as Env;
use Tests\Unit\Console\Support\InteractsWithFakeCommandIO;

class FrontendInertiaInstallTest extends TestCase
{
    private string $previousDirectory;

    private const APP_CONFIG = <<<'PHP'
<?php

return [
    "launchers" => [
        App\Launchers\AppLauncher::class,
        \Doppar\Insight\ProfilerLauncher::class // profiler
    ],
];

PHP;

    private const GATEWAY = <<<'PHP'
<?php

class Gateway
{
    public array $middlewareGroups = [
        'web' => [
            \Phaseolies\Middleware\CsrfTokenMiddleware::class
        ],
        'api' => [],
    ];
}

PHP;

    private const WELCOME_CONTROLLER = <<<'PHP'
<?php

class WelcomeController
{
    public function welcome()
    {
        return view('welcome');
    }
}

PHP;

    protected function setUp(): void
    {
        parent::setUp();

        Env::reset();
        $this->previousDirectory = (string) getcwd();
        chdir(Env::path());

        $this->put('runtime/config/app.php', self::APP_CONFIG);
        $this->put('src/Http/Gateway.php', self::GATEWAY);
        $this->put('src/Http/Controllers/WelcomeController.php', self::WELCOME_CONTROLLER);
        $this->put('env.toml', "APP_NAME = \"Doppar\"\n");
        $this->put('templates/views/welcome.odo.php', "welcome\n");
    }

    protected function tearDown(): void
    {
        chdir($this->previousDirectory);
        Env::cleanup();

        parent::tearDown();
    }

    private function put(string $path, string $contents): void
    {
        $file = Env::path($path);

        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0755, true);
        }

        file_put_contents($file, $contents);
    }

    private function read(string $path): string
    {
        return (string) file_get_contents(Env::path($path));
    }

    /**
     * @param array<string, bool> $confirm
     * @param bool $composerSucceeds
     */
    private function installer(array $confirm, bool $composerSucceeds = true): FrontendInstallCommand
    {
        $command = new class extends FrontendInstallCommand
        {
            use InteractsWithFakeCommandIO;

            public array $choices = [];

            public array $composerCalls = [];

            public bool $composerSucceeds = true;

            protected function choice(string $question, array $choices, $default = null): mixed
            {
                return $this->choices[$question] ?? $choices[$default];
            }

            protected function runComposer(array $arguments): bool
            {
                $this->composerCalls[] = $arguments;

                return $this->composerSucceeds;
            }

            protected function generateInertiaMiddleware(): bool
            {
                file_put_contents(Env::path('src/Http/Middleware/HandleInertiaRequests.php'), "<?php\n");

                return true;
            }
        };

        if (!is_dir(Env::path('src/Http/Middleware'))) {
            mkdir(Env::path('src/Http/Middleware'), 0755, true);
        }
        $command->choices = ['Which client framework do you want to use?' => 'React'];
        $command->fakeConfirmAnswers = $confirm;
        $command->composerSucceeds = $composerSucceeds;

        return $command;
    }

    private function uninstaller(): FrontendUninstallCommand
    {
        return new class extends FrontendUninstallCommand
        {
            use InteractsWithFakeCommandIO;

            public array $composerCalls = [];

            protected function runComposer(array $arguments): bool
            {
                $this->composerCalls[] = $arguments;

                return true;
            }
        };
    }

    public function testInertiaInstallWiresTheApplicationAndUninstallRestoresIt(): void
    {
        $install = $this->installer([
            'Do you want to use Inertia?' => true,
            'Do you want server-side rendering (SSR)?' => false,
            'Do you want to install frontend dependencies now?' => false,
        ]);

        $this->assertSame(0, $install->handle());
        $this->assertSame([['require', 'doppar/inertia-bridge']], $install->composerCalls);

        $config = $this->read('runtime/config/app.php');
        $this->assertStringContainsString("ProfilerLauncher::class, // profiler\n        \\Doppar\\InertiaBridge\\InertiaLauncher::class,\n    ],", $config);
        $this->assertSame(0, $this->lint('runtime/config/app.php'));

        $this->assertStringContainsString("CsrfTokenMiddleware::class,\n            \\App\\Http\\Middleware\\HandleInertiaRequests::class,\n        ],", $this->read('src/Http/Gateway.php'));
        $this->assertSame(0, $this->lint('src/Http/Gateway.php'));

        $controller = $this->read('src/Http/Controllers/WelcomeController.php');
        $this->assertStringContainsString("return inertia('Welcome', [", $controller);
        $this->assertSame(0, $this->lint('src/Http/Controllers/WelcomeController.php'));

        $this->assertStringEndsWith("\n\nINERTIA_SSR = false\n", $this->read('env.toml'));
        $this->assertFileExists(Env::path('templates/views/app.odo.php'));
        $this->assertFileExists(Env::path('templates/client/js/Pages/Welcome.tsx'));
        $this->assertDirectoryDoesNotExist(Env::path('templates/views/layouts'));

        $uninstall = $this->uninstaller();

        $this->assertSame(0, $uninstall->handle());
        $this->assertSame([['remove', 'doppar/inertia-bridge']], $uninstall->composerCalls);
        $this->assertSame(self::APP_CONFIG, $this->read('runtime/config/app.php'));
        $this->assertSame(self::GATEWAY, $this->read('src/Http/Gateway.php'));
        $this->assertSame(self::WELCOME_CONTROLLER, $this->read('src/Http/Controllers/WelcomeController.php'));
        $this->assertSame("APP_NAME = \"Doppar\"\n", $this->read('env.toml'));
        $this->assertFileDoesNotExist(Env::path('src/Http/Middleware/HandleInertiaRequests.php'));
        $this->assertFileDoesNotExist(Env::path('templates/views/app.odo.php'));
    }

    public function testInertiaInstallLeavesTheLaunchersAloneWhenTheBridgeIsDiscovered(): void
    {
        $this->put('vendor/composer/installed.json', (string) json_encode(['packages' => [
            ['name' => 'doppar/inertia-bridge', 'extra' => ['doppar' => ['launchers' => ['Doppar\\InertiaBridge\\InertiaLauncher']]]],
        ]]));

        $this->assertSame(0, $this->installer($this->inertiaAnswers())->handle());
        $this->assertSame(self::APP_CONFIG, $this->read('runtime/config/app.php'));
        $this->assertStringContainsString('HandleInertiaRequests::class', $this->read('src/Http/Gateway.php'));

        $this->assertSame(0, $this->uninstaller()->handle());
        $this->assertSame(self::APP_CONFIG, $this->read('runtime/config/app.php'));
        $this->assertSame(self::GATEWAY, $this->read('src/Http/Gateway.php'));
    }

    public function testUninstallKeepsEditsMadeAfterInstall(): void
    {
        $this->assertSame(0, $this->installer($this->inertiaAnswers())->handle());

        $this->edit('runtime/config/app.php', '    "launchers" => [', "    \"debug\" => true,\n    \"launchers\" => [");
        $this->edit('src/Http/Gateway.php', "'api' => [],", "'api' => [\n            \\App\\Http\\Middleware\\Throttle::class,\n        ],");
        $this->edit('src/Http/Controllers/WelcomeController.php', "class WelcomeController\n{\n", "class WelcomeController\n{\n    public function about()\n    {\n        return view('about');\n    }\n\n");
        file_put_contents(Env::path('env.toml'), $this->read('env.toml') . "APP_DEBUG = true\n");

        $uninstall = $this->uninstaller();

        $this->assertSame(0, $uninstall->handle());
        $this->assertSame([], $uninstall->capturedWarnings);
        $this->assertSame([['remove', 'doppar/inertia-bridge']], $uninstall->composerCalls);
        $this->assertSame(str_replace(
            ['    "launchers" => [', 'ProfilerLauncher::class //'],
            ["    \"debug\" => true,\n    \"launchers\" => [", 'ProfilerLauncher::class, //'],
            self::APP_CONFIG
        ), $this->read('runtime/config/app.php'));
        $this->assertSame(0, $this->lint('runtime/config/app.php'));
        $this->assertStringNotContainsString('HandleInertiaRequests', $this->read('src/Http/Gateway.php'));
        $this->assertStringContainsString('Throttle::class', $this->read('src/Http/Gateway.php'));
        $this->assertSame(0, $this->lint('src/Http/Gateway.php'));

        $controller = $this->read('src/Http/Controllers/WelcomeController.php');
        $this->assertStringContainsString("return view('welcome');", $controller);
        $this->assertStringContainsString("return view('about');", $controller);
        $this->assertStringNotContainsString('inertia(', $controller);
        $this->assertSame("APP_NAME = \"Doppar\"\nAPP_DEBUG = true\n", $this->read('env.toml'));
    }

    public function testUninstallKeepsEntriesAddedRightAfterTheInstalledOnes(): void
    {
        $this->assertSame(0, $this->installer($this->inertiaAnswers())->handle());

        $this->edit('runtime/config/app.php', "InertiaLauncher::class,\n", "InertiaLauncher::class,\n        App\\Launchers\\BillingLauncher::class,\n");
        $this->edit('src/Http/Gateway.php', "HandleInertiaRequests::class,\n", "HandleInertiaRequests::class,\n            \\App\\Http\\Middleware\\Throttle::class,\n");

        $uninstall = $this->uninstaller();

        $this->assertSame(0, $uninstall->handle());
        $this->assertSame([], $uninstall->capturedWarnings);
        $this->assertSame([['remove', 'doppar/inertia-bridge']], $uninstall->composerCalls);

        $this->assertStringContainsString("ProfilerLauncher::class, // profiler\n        App\\Launchers\\BillingLauncher::class,\n    ],", $this->read('runtime/config/app.php'));
        $this->assertStringNotContainsString('InertiaLauncher', $this->read('runtime/config/app.php'));
        $this->assertSame(0, $this->lint('runtime/config/app.php'));

        $this->assertStringContainsString("CsrfTokenMiddleware::class,\n            \\App\\Http\\Middleware\\Throttle::class,\n        ],", $this->read('src/Http/Gateway.php'));
        $this->assertStringNotContainsString('HandleInertiaRequests', $this->read('src/Http/Gateway.php'));
        $this->assertSame(0, $this->lint('src/Http/Gateway.php'));
    }

    public function testUninstallKeepsAPhpFileWhenUndoingThePatchWouldNotParse(): void
    {
        $this->put('config.php', "<?php\n\nreturn foo(1, BAR);\n");
        $this->put('config.php.bak', "<?php\n\nreturn foo(1);\n");

        $restore = new \ReflectionMethod(FrontendUninstallCommand::class, 'restoreFrontendFile');
        $restored = $restore->invoke($this->uninstaller(), Env::path('config.php'), [
            'backup' => Env::path('config.php.bak'),
            'checksum' => 'changed',
            'patches' => [['original' => ' BAR', 'patched' => ', BAR']],
        ]);

        $this->assertFalse($restored);
        $this->assertSame("<?php\n\nreturn foo(1, BAR);\n", $this->read('config.php'));
    }

    public function testUninstallKeepsAFileWhoseInstalledLinesWereEdited(): void
    {
        $this->assertSame(0, $this->installer($this->inertiaAnswers())->handle());

        $this->edit('src/Http/Controllers/WelcomeController.php', "'Welcome', [", "'Home', [\n            'user' => auth()->user(),");
        $edited = $this->read('src/Http/Controllers/WelcomeController.php');

        $uninstall = $this->uninstaller();

        $this->assertSame(0, $uninstall->handle());
        $this->assertSame($edited, $this->read('src/Http/Controllers/WelcomeController.php'));
        $this->assertSame(self::APP_CONFIG, $this->read('runtime/config/app.php'));
        $this->assertSame([], $uninstall->composerCalls);

        $warnings = implode("\n", $uninstall->capturedWarnings);
        $this->assertStringContainsString('WelcomeController.php because it changed after frontend:install', $warnings);
        $this->assertStringContainsString('composer remove doppar/inertia-bridge', $warnings);
    }

    public function testASecondForcedInstallKeepsTheFirstInstallRecord(): void
    {
        $this->assertSame(0, $this->installer($this->inertiaAnswers())->handle());

        $again = $this->installer([
            'Do you want to use Inertia?' => false,
            'Do you want to install frontend dependencies now?' => false,
        ]);
        $again->fakeOptions['force'] = true;

        $this->assertSame(0, $again->handle());
        $this->assertSame([], $again->composerCalls);

        $uninstall = $this->uninstaller();

        $this->assertSame(0, $uninstall->handle());
        $this->assertSame([['remove', 'doppar/inertia-bridge']], $uninstall->composerCalls);
        $this->assertSame(self::APP_CONFIG, $this->read('runtime/config/app.php'));
        $this->assertSame(self::GATEWAY, $this->read('src/Http/Gateway.php'));
        $this->assertSame(self::WELCOME_CONTROLLER, $this->read('src/Http/Controllers/WelcomeController.php'));
        $this->assertSame("welcome\n", $this->read('templates/views/welcome.odo.php'));
        $this->assertFileDoesNotExist(Env::path('src/Http/Middleware/HandleInertiaRequests.php'));
        $this->assertFileDoesNotExist(Env::path('templates/client/js/Pages/Welcome.tsx'));
    }

    public function testSsrInstallKeepsSsrEnabled(): void
    {
        $install = $this->installer([
            'Do you want to use Inertia?' => true,
            'Do you want server-side rendering (SSR)?' => true,
            'Do you want to install frontend dependencies now?' => false,
        ]);

        $this->assertSame(0, $install->handle());
        $this->assertSame("APP_NAME = \"Doppar\"\n", $this->read('env.toml'));
        $this->assertStringContainsString('vite build --ssr', $this->read('package.json'));
    }

    public function testFailedBridgeInstallFallsBackToAPlainFrontend(): void
    {
        $install = $this->installer([
            'Do you want to use Inertia?' => true,
            'Do you want server-side rendering (SSR)?' => true,
            'Do you want to install frontend dependencies now?' => false,
        ], composerSucceeds: false);

        $this->assertSame(0, $install->handle());
        $this->assertStringContainsString('could not be installed', implode("\n", $install->capturedWarnings));
        $this->assertSame(self::APP_CONFIG, $this->read('runtime/config/app.php'));
        $this->assertSame(self::GATEWAY, $this->read('src/Http/Gateway.php'));
        $this->assertFileExists(Env::path('templates/client/js/App.tsx'));
        $this->assertFileDoesNotExist(Env::path('templates/client/js/Pages/Welcome.tsx'));
        $this->assertStringNotContainsString('@inertiajs', $this->read('package.json'));

        $uninstall = $this->uninstaller();

        $this->assertSame(0, $uninstall->handle());
        $this->assertSame([], $uninstall->composerCalls);
    }

    public function testUninstallKeepsALayoutsDirectoryThatExistedBefore(): void
    {
        mkdir(Env::path('templates/views/layouts'), 0755, true);

        $install = $this->installer([
            'Do you want to use Inertia?' => false,
            'Do you want to install frontend dependencies now?' => false,
        ]);
        $install->fakeOptions['force'] = true;

        $this->assertSame(0, $install->handle());
        $this->assertFileExists(Env::path('templates/views/layouts/app.odo.php'));

        $this->assertSame(0, $this->uninstaller()->handle());
        $this->assertDirectoryExists(Env::path('templates/views/layouts'));
        $this->assertFileDoesNotExist(Env::path('templates/views/layouts/app.odo.php'));
    }

    public function testUninstallRemovesALayoutsDirectoryItCreated(): void
    {
        $install = $this->installer([
            'Do you want to use Inertia?' => false,
            'Do you want to install frontend dependencies now?' => false,
        ]);

        $this->assertSame(0, $install->handle());
        $this->assertSame(0, $this->uninstaller()->handle());
        $this->assertDirectoryDoesNotExist(Env::path('templates/views/layouts'));
    }

    /**
     * @return array<string, bool>
     */
    private function inertiaAnswers(): array
    {
        return [
            'Do you want to use Inertia?' => true,
            'Do you want server-side rendering (SSR)?' => false,
            'Do you want to install frontend dependencies now?' => false,
        ];
    }

    private function edit(string $path, string $search, string $replace): void
    {
        $contents = $this->read($path);
        $this->assertSame(1, substr_count($contents, $search));
        file_put_contents(Env::path($path), str_replace($search, $replace, $contents));
    }

    private function lint(string $path): int
    {
        exec(PHP_BINARY . ' -l ' . escapeshellarg(Env::path($path)) . ' 2>&1', $output, $status);

        return $status;
    }
}
