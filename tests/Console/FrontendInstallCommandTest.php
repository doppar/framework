<?php

namespace Tests\Unit\Console;

use Phaseolies\Console\Commands\FrontendInstallCommand;
use Phaseolies\Console\Commands\FrontendUninstallCommand;
use PHPUnit\Framework\TestCase;

class FrontendInstallCommandTest extends TestCase
{
    public function testReactTypescriptUsesMainEntryFile(): void
    {
        $command = new FrontendInstallCommand();

        $filenameMethod = new \ReflectionMethod($command, 'entryFilename');
        $pathMethod = new \ReflectionMethod($command, 'entryFilePath');

        $this->assertSame('main.tsx', $filenameMethod->invoke($command, 'react', true));
        $this->assertSame('templates/client/js/main.tsx', $pathMethod->invoke($command, 'react', true));
    }

    public function testVanillaWelcomeUsesSharedAppLayout(): void
    {
        $command = new FrontendInstallCommand();
        $method = new \ReflectionMethod($command, 'welcomeView');

        $welcome = $method->invoke($command, 'vanilla', false);

        $this->assertStringContainsString("#extends('layouts.app')", $welcome);
        $this->assertStringContainsString('#section(\'content\')', $welcome);
        $this->assertStringContainsString('<h1 class="doppar-heading">Let\'s build something.</h1>', $welcome);
        $this->assertStringNotContainsString('<!DOCTYPE html>', $welcome);
    }

    public function testInstallerWelcomeBannerIncludesDopparBranding(): void
    {
        $command = new FrontendInstallCommand();
        $method = new \ReflectionMethod($command, 'installationWelcomeBannerLines');

        $lines = $method->invoke($command);
        $banner = implode("\n", $lines);

        $this->assertStringContainsString('Welcome to the <options=bold>Doppar Frontend</> installation wizard.', $banner);
        $this->assertStringContainsString('██████╗', $banner);
        $this->assertStringContainsString('We will now walk through your frontend stack setup step by step.', $banner);
    }

    public function testClientFrameworkWelcomeUsesSharedLayoutShell(): void
    {
        $command = new FrontendInstallCommand();
        $welcomeMethod = new \ReflectionMethod($command, 'welcomeView');
        $layoutMethod = new \ReflectionMethod($command, 'appLayoutView');

        $welcome = $welcomeMethod->invoke($command, 'vue', true);
        $layout = $layoutMethod->invoke($command, 'vue', true);

        $this->assertStringContainsString("#extends('layouts.app')", $welcome);
        $this->assertStringContainsString('#section(\'content\')', $welcome);
        $this->assertStringContainsString('<div id="app"></div>', $welcome);
        $this->assertStringContainsString("#vite('templates/client/js/main.ts')", $layout);
        $this->assertStringContainsString('<meta name="csrf-token" content="[[ csrf_token() ]]" />', $layout);
        $this->assertStringContainsString('window.__DOPPAR_FRONTEND__', $layout);
        $this->assertStringContainsString('csrfToken: "[[ csrf_token() ]]"', $layout);
        $this->assertStringContainsString("#yield('content')", $layout);
        $this->assertStringNotContainsString('<div id="app"></div>', $layout);
    }

    public function testVanillaAppLayoutUsesAppEntrypoint(): void
    {
        $command = new FrontendInstallCommand();
        $method = new \ReflectionMethod($command, 'appLayoutView');

        $layout = $method->invoke($command, 'vanilla', true);

        $this->assertStringContainsString("#vite('templates/client/js/app.ts')", $layout);
        $this->assertStringContainsString("#yield('content')", $layout);
    }

    public function testViteConfigTargetsMainReactEntrypoint(): void
    {
        $command = new FrontendInstallCommand();
        $method = new \ReflectionMethod($command, 'viteConfig');
        $entryMethod = new \ReflectionMethod($command, 'entryFile');

        $config = $method->invoke($command, 'react', true);
        $entryFile = $entryMethod->invoke($command, 'react', 'none', true);

        $this->assertStringContainsString("input: ['templates/client/js/main.tsx']", $config);
        $this->assertStringContainsString("publicDir: false", $config);
        $this->assertStringContainsString('fs.writeFileSync(hotFile, `${protocol}://${host}:${address.port}`);', $config);
        $this->assertStringContainsString("import './bootstrap';", $entryFile);
        $this->assertStringContainsString("import App from './App';", $entryFile);
    }

    public function testViteConfigResolvesBuiltChunksRelativeToTheBuild(): void
    {
        $command = new FrontendInstallCommand();
        $method = new \ReflectionMethod($command, 'viteConfig');

        $config = $method->invoke($command, 'react', false);

        $this->assertStringContainsString("base: command === 'build' ? './' : '/',", $config);
        $this->assertStringNotContainsString('@inertiajs/vite', $config);
    }

    public function testInertiaViteConfigRegistersInertiaPluginWithSsrEntry(): void
    {
        $command = new FrontendInstallCommand();
        $method = new \ReflectionMethod($command, 'viteConfig');

        $ssr = $method->invoke($command, 'vue', true, true, true);
        $client = $method->invoke($command, 'svelte', false, true, false);

        $this->assertStringContainsString("import inertia from '@inertiajs/vite';", $ssr);
        $this->assertStringContainsString("inertia({ ssr: 'templates/client/js/main.ts' }),", $ssr);
        $this->assertStringContainsString('inertia({ ssr: false }),', $client);
    }

    public function testInertiaPackageJsonAddsAdapterAndSsrBuild(): void
    {
        $command = new FrontendInstallCommand();
        $method = new \ReflectionMethod($command, 'packageJson');

        $ssr = $method->invoke($command, 'react', 'none', true, true, true);
        $client = $method->invoke($command, 'vue', 'none', false, true, false);

        $this->assertStringContainsString('"@inertiajs/react": "^3.0.0"', $ssr);
        $this->assertStringContainsString('"@inertiajs/vite": "^3.0.0"', $ssr);
        $this->assertStringContainsString('"build": "vite build && vite build --ssr --outDir storage/framework/ssr"', $ssr);
        $this->assertStringContainsString('"@inertiajs/vue3": "^3.0.0"', $client);
        $this->assertStringContainsString('"build": "vite build"', $client);
    }

    public function testInertiaEntryFileCreatesInertiaApp(): void
    {
        $command = new FrontendInstallCommand();
        $method = new \ReflectionMethod($command, 'entryFile');

        $entry = $method->invoke($command, 'svelte', 'none', true, true);

        $this->assertStringContainsString("import { createInertiaApp } from '@inertiajs/svelte';", $entry);
        $this->assertStringContainsString("pages: './Pages',", $entry);
        $this->assertStringContainsString("if (typeof window !== 'undefined') {", $entry);
    }

    public function testInertiaLauncherIsAppendedToApplicationLaunchers(): void
    {
        $command = new FrontendInstallCommand();
        $method = new \ReflectionMethod($command, 'registerInertiaLauncher');

        $config = "<?php\n\nreturn [\n    \"launchers\" => [\n        App\\Launchers\\AppLauncher::class,\n        \\Doppar\\Insight\\ProfilerLauncher::class\n    ],\n];\n";

        $patched = $method->invoke($command, $config);

        $this->assertStringContainsString("        \\Doppar\\Insight\\ProfilerLauncher::class,\n        \\Doppar\\InertiaBridge\\InertiaLauncher::class,\n    ],", $patched);
        $this->assertSame($patched, $method->invoke($command, $patched));
        $this->assertNull($method->invoke($command, "<?php\n\nreturn [];\n"));
    }

    public function testTrailingCommaIsPlacedBeforeTrailingComments(): void
    {
        $command = new FrontendInstallCommand();
        $method = new \ReflectionMethod($command, 'withTrailingComma');

        $this->assertSame("\n    A::class, // note", $method->invoke($command, "\n    A::class // note\n"));
        $this->assertSame("\n    A::class, # note", $method->invoke($command, "\n    A::class # note"));
        $this->assertSame("\n    A::class, /* note */", $method->invoke($command, "\n    A::class /* note */"));
        $this->assertSame("\n    A::class, // note", $method->invoke($command, "\n    A::class, // note"));
        $this->assertSame("\n    A::class,", $method->invoke($command, "\n    A::class"));
        $this->assertSame("\n    // A::class", $method->invoke($command, "\n    // A::class\n"));
        $this->assertSame('', $method->invoke($command, "\n"));
    }

    public function testWelcomeRouteIsRenderedThroughInertia(): void
    {
        $command = new FrontendInstallCommand();
        $method = new \ReflectionMethod($command, 'renderWelcomeWithInertia');

        $patched = $method->invoke($command, "    {\n        return view('welcome');\n    }\n");

        $this->assertStringContainsString("        return inertia('Welcome', [\n            'version' => 'v' . \\Phaseolies\\Application::VERSION,", $patched);
        $this->assertStringContainsString("            'logoUrl' => enqueue('logo.png'),\n        ]);\n    }", $patched);
        $this->assertSame($patched, $method->invoke($command, $patched));
        $this->assertNull($method->invoke($command, "        return view('home');\n"));
    }

    public function testInertiaSsrIsDisabledOnceInEnvFile(): void
    {
        $command = new FrontendInstallCommand();
        $method = new \ReflectionMethod($command, 'disableInertiaSsr');

        $this->assertSame("APP_NAME = \"Doppar\"\n\nINERTIA_SSR = false\n", $method->invoke($command, "APP_NAME = \"Doppar\"\n\n"));
        $this->assertSame("INERTIA_SSR = true\n", $method->invoke($command, "INERTIA_SSR = true\n"));
    }

    public function testInertiaMiddlewareIsAppendedToWebGroup(): void
    {
        $command = new FrontendInstallCommand();
        $method = new \ReflectionMethod($command, 'registerInertiaMiddleware');

        $gateway = "protected array \$middlewareGroups = [\n        'web' => [\n            \\Phaseolies\\Middleware\\CsrfTokenMiddleware::class,\n        ],\n        'api' => [],\n    ];";

        $patched = $method->invoke($command, $gateway);

        $this->assertStringContainsString("CsrfTokenMiddleware::class,\n            \\App\\Http\\Middleware\\HandleInertiaRequests::class,\n        ],\n        'api'", $patched);
    }

    public function testInertiaInstallTracksPagesAndSsrDirectories(): void
    {
        $command = new FrontendInstallCommand();
        $method = new \ReflectionMethod($command, 'trackedFrontendDirectories');

        $directories = array_map($this->normalizePath(...), $method->invoke($command, true));

        $this->assertContains($this->normalizePath(getcwd() . '/templates/client/js/Pages'), $directories);
        $this->assertContains($this->normalizePath(getcwd() . '/storage/framework/ssr'), $directories);
    }

    public function testClientBootstrapExposesCsrfHeaderFromMetaToken(): void
    {
        $command = new FrontendInstallCommand();
        $method = new \ReflectionMethod($command, 'bootstrapFile');

        $bootstrap = $method->invoke($command, 'bootstrap', true);

        $this->assertStringContainsString("meta[name=\"csrf-token\"]", $bootstrap);
        $this->assertStringContainsString("headers: csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}", $bootstrap);
        $this->assertStringNotContainsString('window.fetch', $bootstrap);
        $this->assertStringNotContainsString('XMLHttpRequest.prototype', $bootstrap);
        $this->assertStringNotContainsString('X-Requested-With', $bootstrap);
        $this->assertStringContainsString("import 'bootstrap/dist/js/bootstrap.bundle.min.js';", $bootstrap);
        $this->assertStringContainsString('declare global', $bootstrap);
    }

    public function testJavascriptBootstrapStubAvoidsTypescriptOnlySyntax(): void
    {
        $command = new FrontendInstallCommand();
        $method = new \ReflectionMethod($command, 'bootstrapFile');

        $bootstrap = $method->invoke($command, 'bootstrap', false);

        $this->assertStringContainsString("meta[name=\"csrf-token\"]", $bootstrap);
        $this->assertStringContainsString("headers: csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}", $bootstrap);
        $this->assertStringContainsString("import 'bootstrap/dist/js/bootstrap.bundle.min.js';", $bootstrap);
        $this->assertStringNotContainsString('declare global', $bootstrap);
    }

    public function testVuePackageJsonUsesViteSevenCompatiblePluginVersion(): void
    {
        $command = new FrontendInstallCommand();
        $method = new \ReflectionMethod($command, 'packageJson');

        $packageJson = $method->invoke($command, 'vue', 'tailwind', true);

        $this->assertStringContainsString('"vite": "^7.0.0"', $packageJson);
        $this->assertStringContainsString('"@vitejs/plugin-vue": "^6.0.0"', $packageJson);
    }

    public function testTailwindCssIncludesExplicitSourceDirectives(): void
    {
        $command = new FrontendInstallCommand();
        $method = new \ReflectionMethod($command, 'clientCss');

        $css = $method->invoke($command, 'tailwind');

        $this->assertStringContainsString('@import "tailwindcss";', $css);
        $this->assertStringContainsString('@source "../js";', $css);
        $this->assertStringContainsString('@source "../../views";', $css);
    }

    public function testFrontendInstallTracksResourcesClientDirectories(): void
    {
        $command = new FrontendInstallCommand();
        $method = new \ReflectionMethod($command, 'trackedFrontendDirectories');

        $directories = array_map($this->normalizePath(...), $method->invoke($command));

        $this->assertContains($this->normalizePath(getcwd() . '/templates/client'), $directories);
        $this->assertContains($this->normalizePath(getcwd() . '/templates/client/css'), $directories);
        $this->assertContains($this->normalizePath(getcwd() . '/templates/client/js'), $directories);
    }

    public function testFrontendUninstallCommandIsRegisteredWithExpectedSignature(): void
    {
        $command = new FrontendUninstallCommand();
        $reflection = new \ReflectionProperty($command, 'name');

        $this->assertStringStartsWith('frontend:uninstall', $reflection->getValue($command));
        $this->assertTrue($command->getDefinition()->hasOption('clean-node-modules'));
    }

    public function testFrontendUninstallStripsInjectedViteMarkersFromLayouts(): void
    {
        $command = new FrontendUninstallCommand();
        $method = new \ReflectionMethod($command, 'stripPatchedFrontendMarkup');

        $contents = <<<ODO
<html>
<head>
    <!-- DOPPAR_FRONTEND_VITE_START -->
    #vite('templates/client/js/main.tsx')
    <!-- DOPPAR_FRONTEND_VITE_END -->
</head>
<body>
    <div id="app"></div>
</body>
</html>
ODO;

        $updated = $method->invoke($command, $contents);

        $this->assertStringNotContainsString('DOPPAR_FRONTEND_VITE_START', $updated);
        $this->assertStringNotContainsString("#vite('templates/client/js/main.tsx')", $updated);
        $this->assertStringNotContainsString('<div id="app"></div>', $updated);
    }

    public function testFrontendUninstallLegacyDirectoriesIncludeResourcesClient(): void
    {
        $command = new FrontendUninstallCommand();
        $method = new \ReflectionMethod($command, 'legacyFrontendDirectories');

        $directories = array_map($this->normalizePath(...), $method->invoke($command));

        $this->assertContains($this->normalizePath(getcwd() . '/templates/client'), $directories);
        $this->assertContains($this->normalizePath(getcwd() . '/client'), $directories);
    }

    public function testFrontendUninstallDetectsGeneratedPackageJsonTemplate(): void
    {
        $command = new FrontendUninstallCommand();
        $method = new \ReflectionMethod($command, 'isGeneratedPackageJson');

        $generated = <<<'JSON'
{
    "private": true,
    "type": "module",
    "scripts": {
        "dev": "vite",
        "build": "vite build",
        "preview": "vite preview"
    },
    "dependencies": {
        "react": "^19.0.0",
        "react-dom": "^19.0.0"
    },
    "devDependencies": {
        "@vitejs/plugin-react": "^4.3.0",
        "vite": "^7.0.0"
    }
}
JSON;

        $custom = <<<'JSON'
{
    "private": true,
    "type": "module",
    "scripts": {
        "dev": "vite",
        "build": "vite build",
        "preview": "vite preview"
    },
    "dependencies": {
        "axios": "^1.0.0"
    },
    "devDependencies": {
        "vite": "^7.0.0"
    }
}
JSON;

        $this->assertTrue($method->invoke($command, $generated));
        $this->assertFalse($method->invoke($command, $custom));
    }

    public function testFrontendUninstallDetectsGeneratedPackageJsonTemplateWithHtmx(): void
    {
        $command = new FrontendUninstallCommand();
        $method = new \ReflectionMethod($command, 'isGeneratedPackageJson');

        $generated = <<<'JSON'
{
    "private": true,
    "type": "module",
    "scripts": {
        "dev": "vite",
        "build": "vite build",
        "preview": "vite preview"
    },
    "dependencies": {
        "bootstrap": "^5.3.3",
        "htmx.org": "^2.0.9"
    },
    "devDependencies": {
        "vite": "^7.0.0"
    }
}
JSON;

        $this->assertTrue($method->invoke($command, $generated));
    }

    private function normalizePath(string $path): string
    {
        return str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $path);
    }
}
