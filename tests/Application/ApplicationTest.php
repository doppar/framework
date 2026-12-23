<?php

namespace Tests\Unit\Application;

use ReflectionClass;
use Tests\Support\Gateway;
use Phaseolies\Application;
use Phaseolies\Auth\ActorManager;
use Phaseolies\DI\Container;
use Phaseolies\Http\DispatchResult;
use Phaseolies\Http\Request;
use Phaseolies\Http\Response;
use Phaseolies\Http\Exceptions\HttpException;
use Phaseolies\Config\Config;
use Phaseolies\Http\Response\RedirectResponse;
use Phaseolies\Support\Router;
use Phaseolies\Support\Session;
use Phaseolies\Console\Console;
use Tests\Application\Mock\Providers\GhostableTestProvider;
use Tests\Application\Mock\Providers\ReplacingGhostTestProvider;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use Phaseolies\Support\StringService;
use Phaseolies\Support\View\Factory as ViewFactory;

if (!class_exists('App\Http\Gateway')) {
    class_alias(Gateway::class, 'App\Http\Gateway');
}

function base_path($path = '')
{
    return '/test/path' . ($path ? '/' . $path : '');
}

function config($key = null, $default = null)
{
    return $default;
}

function env($key, $default = null)
{
    return $default;
}

function app($abstract = null, array $parameters = [])
{
    return \Phaseolies\DI\Container::getInstance()->make($abstract, $parameters);
}

class ErrorHandler
{
    public static function handle()
    {
        // No-op for testing
    }
}

#[AllowMockObjectsWithoutExpectations]
final class ApplicationTest extends TestCase
{
    private Application $app;
    private string $tempBasePath;

    protected function setUp(): void
    {
        $container = new Container();
        $container->flush();
        $container->bind('config', fn() => Config::class);

        // Create a temporary directory structure
        $this->tempBasePath = sys_get_temp_dir() . '/phaseolies_app_test_' . uniqid();
        $this->createDirectoryStructure();

        // Create application instance without calling constructor
        $this->app = $this->getMockBuilder(Application::class)
            ->onlyMethods([
                'registerCoreProviders',
                'bootCoreProviders',
                'withConfiguration',
                'withExceptionHandler'
            ])
            ->disableOriginalConstructor()
            ->getMock();

        // Set up the mock methods to do nothing
        $this->app->method('registerCoreProviders')->willReturnSelf();
        $this->app->method('bootCoreProviders')->willReturnSelf();
        $this->app->method('withConfiguration')->willReturnSelf();
        $this->app->method('withExceptionHandler')->willReturnSelf();

        // Now call the parent constructor manually without the problematic initialization.
        // The constructor itself calls withBasePath() (not stubbed above), which sets the
        // base path for testing as a side effect.
        $reflection = new ReflectionClass(Application::class);
        $constructor = $reflection->getConstructor();
        $constructor->invoke($this->app, $this->tempBasePath);
    }

    protected function tearDown(): void
    {
        GhostableTestProvider::resetState();
        $this->app->flush();
        Container::forgetInstance();

        // Config::$configFiles is memoized process-wide and never
        // invalidated on its own; a couple of tests in this class touch
        // the real Config class against $this->tempBasePath (see
        // testTerminateResetsRuntimeConfigOverrides), and without this,
        // that memoized file list would dangle once tempBasePath is
        // deleted below — corrupting Config for whichever test runs next
        // in this same PHPUnit process.
        Config::clearCache();

        $this->deleteDirectory($this->tempBasePath);
    }

    private function createDirectoryStructure(): void
    {
        $dirs = [
            '/runtime/config',
            '/runtime',
            '/schema/migrations',
            '/public',
            '/storage',
            '/templates',
            '/templates/lang',
            '/src',
        ];

        foreach ($dirs as $dir) {
            $path = $this->tempBasePath . $dir;

            if (!is_dir($path)) {
                mkdir($path, 0777, true);
            }
        }

        // Create minimal config file
        file_put_contents($this->tempBasePath . '/runtime/config/app.php', "<?php return [
            'env' => 'testing',
            'locale' => 'en',
            'fallback_locale' => 'en',
            'providers' => [],
            'aliases' => [],
        ];");
    }

    private function deleteDirectory(string $dir): void
    {
        if (!is_dir($dir)) return;

        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($files as $file) {
            if ($file->isDir()) {
                rmdir($file->getRealPath());
            } else {
                unlink($file->getRealPath());
            }
        }

        rmdir($dir);
    }

    private function setProtectedProperty($object, $property, $value): void
    {
        $reflection = new ReflectionClass($object);
        $property = $reflection->getProperty($property);
        $property->setValue($object, $value);
    }

    private function getProtectedProperty($object, $property)
    {
        $reflection = new ReflectionClass($object);
        $property = $reflection->getProperty($property);
        return $property->getValue($object);
    }

    private function callProtectedMethod($object, $method, $args = [])
    {
        $reflection = new ReflectionClass($object);
        $method = $reflection->getMethod($method);
        return $method->invokeArgs($object, $args);
    }

    public function testApplicationVersionConstant(): void
    {
        $this->assertGreaterThan('2.9.6-beta.18', Application::VERSION);
    }

    public function testApplicationIsContainerInstance(): void
    {
        $this->assertInstanceOf(\Phaseolies\DI\Container::class, $this->app);
    }

    public function testPathMethodsReturnCorrectPaths(): void
    {
        $stringService = app(StringService::class);
        $this->assertStringEndsWith('/templates/views', $stringService->urlHarmonize($this->app->templatesPath('views')));
        $this->assertStringEndsWith('/templates/client/js/pages', $stringService->urlHarmonize($this->app->clientPath('js\\pages')));
        $this->assertStringEndsWith('/runtime/cache', $stringService->urlHarmonize($this->app->bootstrapPath('cache')));
        $this->assertStringEndsWith('/schema/migrations', $stringService->urlHarmonize($this->app->schemaPath('migrations')));
        $this->assertStringEndsWith('/public/assets', $stringService->urlHarmonize($this->app->publicPath('assets')));
        $this->assertStringEndsWith('/storage/logs', $stringService->urlHarmonize($this->app->storagePath('logs')));
        $this->assertStringEndsWith('/runtime/config/app.php', $stringService->urlHarmonize($this->app->configPath('app.php')));
        $this->assertStringEndsWith('/templates/lang/en', $stringService->urlHarmonize($this->app->langPath('en')));
    }

    public function testPathCaching(): void
    {
        $firstCall = $this->app->configPath();
        $secondCall = $this->app->configPath();

        $this->assertSame($firstCall, $secondCall);
    }

    public function testEnvironmentFileManagement(): void
    {
        $this->assertSame('env.toml', $this->app->environmentFile());

        $result = $this->app->loadEnvironmentFrom('.env.testing');
        $this->assertSame($this->app, $result);
        $this->assertSame('.env.testing', $this->app->environmentFile());
    }

    public function testCoreProvidersAreLoaded(): void
    {
        $providers = $this->callProtectedMethod($this->app, 'loadCoreProviders');

        $this->assertIsArray($providers);
        $this->assertContains(\Phaseolies\Launchers\RouteLauncher::class, $providers);
        $this->assertContains(\Phaseolies\Launchers\LanguageLauncher::class, $providers);
    }

    public function testGhostableProvidersAreQueuedOutsideConsole(): void
    {
        GhostableTestProvider::resetState();

        $this->setProtectedProperty($this->app, 'isRunningInConsole', false);

        $this->callProtectedMethod($this->app, 'registerProviders', [
            [GhostableTestProvider::class],
        ]);

        $this->assertTrue($this->app->has('ghost.service'));
        $this->assertSame([], $this->app->getProviders());
        $this->assertSame(0, GhostableTestProvider::$registerCount);
    }

    public function testGhostServiceResolutionLoadsQueuedProviderAndBootsIt(): void
    {
        GhostableTestProvider::resetState();

        $this->setProtectedProperty($this->app, 'isRunningInConsole', false);
        $this->setProtectedProperty($this->app, 'providersBooted', true);

        $this->callProtectedMethod($this->app, 'registerProviders', [
            [GhostableTestProvider::class],
        ]);

        $this->assertSame('ghost-value', $this->app->make('ghost.service'));
        $this->assertSame('booted', $this->app->make('ghost.booted'));
        $this->assertSame(1, GhostableTestProvider::$registerCount);
        $this->assertSame(1, GhostableTestProvider::$bootCount);
        $this->assertInstanceOf(
            GhostableTestProvider::class,
            $this->app->getProvider(GhostableTestProvider::class)
        );
    }

    public function testGhostServiceCanBeResolvedFirstThroughItsAlias(): void
    {
        GhostableTestProvider::resetState();

        $this->setProtectedProperty($this->app, 'isRunningInConsole', false);
        $this->setProtectedProperty($this->app, 'providersBooted', true);

        $this->callProtectedMethod($this->app, 'registerProviders', [
            [GhostableTestProvider::class],
        ]);

        $this->assertSame('ghost-value', $this->app->make('ghost.alias'));
        $this->assertSame(1, GhostableTestProvider::$registerCount);
    }

    public function testGhostServiceCanBeResolvedDuringProviderRegistration(): void
    {
        GhostableTestProvider::resetState();
        GhostableTestProvider::$resolveDuringRegister = true;

        $this->setProtectedProperty($this->app, 'isRunningInConsole', false);

        $this->callProtectedMethod($this->app, 'registerProviders', [
            [GhostableTestProvider::class],
        ]);

        $this->assertSame('ghost-value', $this->app->make('ghost.service'));
        $this->assertSame(1, GhostableTestProvider::$registerCount);
    }

    public function testServicesBoundAfterAGhostProviderKeepPrecedenceWhenItLoads(): void
    {
        $this->setProtectedProperty($this->app, 'isRunningInConsole', false);
        $this->setProtectedProperty($this->app, 'providersBooted', true);
        $this->callProtectedMethod($this->app, 'registerProviders', [[GhostableTestProvider::class]]);

        $this->app->singleton('ghost.service', fn() => 'app-value');

        $this->assertSame('app-value', $this->app->make('ghost.alias'));
        $this->assertSame('app-value', $this->app->make('ghost.service'));
        $this->assertSame('booted', $this->app->make('ghost.booted'));
    }

    public function testAnAliasNameBoundAfterAGhostProviderKeepsPrecedence(): void
    {
        $this->setProtectedProperty($this->app, 'isRunningInConsole', false);
        $this->setProtectedProperty($this->app, 'providersBooted', true);
        $this->callProtectedMethod($this->app, 'registerProviders', [[GhostableTestProvider::class]]);

        $this->app->singleton('ghost.alias', fn() => 'app-value');

        $this->assertSame('ghost-value', $this->app->make('ghost.service'));
        $this->assertSame('app-value', $this->app->make('ghost.alias'));
    }

    public function testAGhostProviderReplacesServicesBoundBeforeIt(): void
    {
        $this->setProtectedProperty($this->app, 'isRunningInConsole', false);
        $this->setProtectedProperty($this->app, 'providersBooted', true);
        $this->app->singleton('ghost.service', fn() => 'core-value');
        $this->callProtectedMethod($this->app, 'registerProviders', [[GhostableTestProvider::class]]);

        $this->assertSame('ghost-value', $this->app->make('ghost.alias'));
    }

    public function testALaterGhostProviderReplacesTheServiceOfAnEarlierOne(): void
    {
        $this->setProtectedProperty($this->app, 'isRunningInConsole', false);
        $this->setProtectedProperty($this->app, 'providersBooted', true);
        $this->callProtectedMethod($this->app, 'registerProviders', [[
            GhostableTestProvider::class,
            ReplacingGhostTestProvider::class,
        ]]);

        $this->assertSame('replaced-value', $this->app->make('ghost.alias'));
    }

    public function testDiscoveredLaunchersSkipTheOnesTheApplicationLists(): void
    {
        mkdir($this->tempBasePath . '/vendor/composer', 0755, true);
        file_put_contents($this->tempBasePath . '/vendor/composer/installed.json', json_encode(['packages' => [
            ['name' => 'acme/a', 'extra' => ['doppar' => ['launchers' => ['Acme\\A']]]],
            ['name' => 'acme/b', 'extra' => ['doppar' => ['launchers' => ['Acme\\B']]]],
        ]]));

        $launchers = $this->callProtectedMethod($this->app, 'discoverLaunchers', [['\\Acme\\B', 'App\\AppLauncher']]);

        $this->assertSame(['Acme\\A'], array_values($launchers));
    }

    public function testGhostableProvidersRemainEagerInConsole(): void
    {
        GhostableTestProvider::resetState();

        $this->setProtectedProperty($this->app, 'isRunningInConsole', true);

        $this->callProtectedMethod($this->app, 'registerProviders', [
            [GhostableTestProvider::class],
        ]);

        $this->assertSame(1, GhostableTestProvider::$registerCount);
        $this->assertCount(1, $this->app->getProviders());
    }

    public function testSingletonBindings(): void
    {
        $this->callProtectedMethod($this->app, 'bindSingletonClasses');

        // Test path bindings
        $this->assertSame($this->app->langPath(), $this->app->make('path.lang'));
        $this->assertSame($this->app->configPath(), $this->app->make('path.config'));
        $this->assertSame($this->app->publicPath(), $this->app->make('path.public'));

        // Test core singleton bindings
        $this->assertInstanceOf(Request::class, $this->app->make('request'));
        $this->assertInstanceOf(Router::class, $this->app->make('route'));
        $this->assertInstanceOf(Console::class, $this->app->make('console'));
        $this->assertInstanceOf(ViewFactory::class, $this->app->make('view'));
    }

    public function testRouterIsInitialized(): void
    {
        $this->callProtectedMethod($this->app, 'bindSingletonClasses');

        $router = $this->app->router;
        $this->assertInstanceOf(Router::class, $router);
        $this->assertSame($router, $this->app->make('route'));
    }

    public function testRunningInConsoleDetection(): void
    {
        $this->assertTrue($this->app->runningInConsole());
    }

    public function testBootStatusTracking(): void
    {
        $this->assertFalse($this->app->isBooted());
        $this->assertFalse($this->app->hasBeenBootstrapped());

        $this->setProtectedProperty($this->app, 'booted', true);
        $this->setProtectedProperty($this->app, 'hasBeenBootstrapped', true);

        $this->assertTrue($this->app->isBooted());
        $this->assertTrue($this->app->hasBeenBootstrapped());
    }

    public function testRelaxablePathsManagement(): void
    {
        $paths = ['/api/*', '/webhook/*'];

        $result = $this->app->setRelaxablePaths($paths);
        $this->assertSame($this->app, $result);
        $this->assertSame($paths, $this->app->getRelaxablePaths());
    }

    public function testMakeMethodResolvesDependencies(): void
    {
        $this->callProtectedMethod($this->app, 'bindSingletonClasses');

        $request = $this->app->make(Request::class);

        $this->assertInstanceOf(Request::class, $request);
    }

    public function testUnitTestDetection(): void
    {
        $result = $this->app->isRunningUnitTests();

        $this->assertIsBool($result);
    }

    public function testExceptionHandlerInitialization(): void
    {
        $result = $this->app->withExceptionHandler();

        $this->assertSame($this->app, $result);
    }

    public function testConfigurationInitialization(): void
    {
        $result = $this->app->withConfiguration();

        $this->assertSame($this->app, $result);
    }

    public function testHandleReturnsResolvedResponse(): void
    {
        $request = new Request();
        $response = new Response('handled');

        $router = $this->createMock(Router::class);
        $router->expects($this->once())
            ->method('resolve')
            ->with($this->app, $request)
            ->willReturn($response);

        $this->app->router = $router;

        $handled = $this->app->handle($request);

        $this->assertSame($response, $handled);
    }

    public function testHandleRejectsUnparseableBodyWithBadRequest(): void
    {
        $request = new class () extends Request {
            public function __construct()
            {
                parent::__construct();
                $this->malformedRequestError = new \RuntimeException('Invalid JSON data in request body.');
            }
        };

        $router = $this->createMock(Router::class);
        $router->expects($this->never())->method('resolve');
        $this->app->router = $router;

        try {
            $this->app->handle($request);
            $this->fail('Expected a 400 Bad Request exception.');
        } catch (\Phaseolies\Http\Exceptions\BadRequestHttpException $e) {
            $this->assertSame(400, $e->getStatusCode());
            $this->assertSame('Invalid JSON data in request body.', $e->getMessage());
        }
    }

    public function testHandleRethrowsAnInvalidMethodOverrideAsIs(): void
    {
        $request = new Request(server: ['REQUEST_METHOD' => 'POST', 'HTTP_X_HTTP_METHOD_OVERRIDE' => 'BOGUS']);

        $router = $this->createMock(Router::class);
        $router->expects($this->never())->method('resolve');
        $this->app->router = $router;

        try {
            $this->app->handle($request);
            $this->fail('Expected a 400 Bad Request exception.');
        } catch (\Phaseolies\Http\Exceptions\BadRequestHttpException $e) {
            $this->assertSame($request->getMalformedRequestError(), $e);
            $this->assertSame('Invalid HTTP method override: BOGUS.', $e->getMessage());
        }
    }

    public function testDispatchReturnsTerminableResult(): void
    {
        $request = new Request();

        $response = $this->getMockBuilder(Response::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['prepare', 'send'])
            ->getMock();

        $response->expects($this->once())
            ->method('prepare')
            ->with($request)
            ->willReturnSelf();

        $response->expects($this->once())
            ->method('send')
            ->with()
            ->willReturnSelf();

        $router = $this->createMock(Router::class);
        $router->expects($this->once())
            ->method('resolve')
            ->with($this->app, $request)
            ->willReturn($response);

        $this->app->router = $router;

        $captured = [];

        $this->app->terminating(
            function (
                Request $requestArg,
                ?Response $responseArg,
                ?\Throwable $exception
            ) use (&$captured): void {
                $captured = [$requestArg, $responseArg, $exception];
            }
        );

        $result = $this->app->dispatch($request);

        $this->assertInstanceOf(DispatchResult::class, $result);

        $result->terminate();

        $this->assertSame($response, $result->response());
        $this->assertNull($result->exception());
        $this->assertSame($request, $captured[0]);
        $this->assertSame($response, $captured[1]);
        $this->assertNull($captured[2]);
    }

    public function testDispatchStillTerminatesWhenResultIsIgnored(): void
    {
        $request = new Request();

        $response = $this->getMockBuilder(Response::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['prepare', 'send'])
            ->getMock();

        $response->expects($this->once())
            ->method('prepare')
            ->with($request)
            ->willReturnSelf();

        $response->expects($this->once())
            ->method('send')
            ->with()
            ->willReturnSelf();

        $router = $this->createMock(Router::class);
        $router->expects($this->once())
            ->method('resolve')
            ->with($this->app, $request)
            ->willReturn($response);

        $this->app->router = $router;

        $captured = [];

        $this->app->terminating(function (
            Request $requestArg,
            ?Response $responseArg,
            ?\Throwable $exception
        ) use (&$captured): void {
            $captured = [$requestArg, $responseArg, $exception];
        });

        $this->app->dispatch($request);

        $this->assertSame($request, $captured[0]);
        $this->assertSame($response, $captured[1]);
        $this->assertNull($captured[2]);
    }

    public function testDispatchRebindsCurrentRequestBeforeResolvingRoutes(): void
    {
        $oldRequest = new Request();
        $newRequest = new Request();

        $this->app->instance('request', $oldRequest);

        $response = $this->getMockBuilder(Response::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['prepare', 'send'])
            ->getMock();

        $response->expects($this->once())
            ->method('prepare')
            ->with($newRequest)
            ->willReturnSelf();

        $response->expects($this->once())
            ->method('send')
            ->with()
            ->willReturnSelf();

        $router = $this->createMock(Router::class);
        $router->expects($this->once())
            ->method('resolve')
            ->with($this->app, $newRequest)
            ->willReturnCallback(function () use ($oldRequest, $newRequest, $response) {
                $this->assertSame($newRequest, app('request'));
                $this->assertSame($newRequest, app(Request::class));
                $this->assertNotSame($oldRequest, app('request'));

                return $response;
            });

        $this->app->router = $router;

        $this->app->dispatch($newRequest);
    }

    public function testDispatchResultDoesNotTerminateTwiceAfterExplicitTermination(): void
    {
        $request = new Request();
        $response = new Response('ok');
        $calls = 0;

        $this->app->terminating(function () use (&$calls): void {
            $calls++;
        });

        $result = new DispatchResult($this->app, $request, $response);

        $result->terminate();
        unset($result);

        $this->assertSame(1, $calls);
    }

    public function testTerminateProvidesLifecycleContextToNamedParameters(): void
    {
        $request = new Request();
        $response = new Response('ok');
        $exception = new HttpException(500, 'Lifecycle failed');

        $captured = [];

        $this->app->terminating(function ($request, $response, $exception) use (&$captured): void {
            $captured = compact('request', 'response', 'exception');
        });

        $this->app->terminate($request, $response, $exception);

        $this->assertSame($request, $captured['request']);
        $this->assertSame($response, $captured['response']);
        $this->assertSame($exception, $captured['exception']);
    }

    public function testTerminatingCallbackCanTypeHintAnArbitraryContainerService(): void
    {
        // Beyond request/response/exception, a terminating callback
        // parameter that doesn't match the lifecycle context by type
        // or name should be resolved from the container like any
        // other injected dependency, not just default-valued or
        // rejected outright.
        $captured = null;

        $this->app->terminating(function (StringService $strings) use (&$captured): void {
            $captured = $strings;
        });

        $this->app->terminate(new Request(), new Response('ok'));

        $this->assertInstanceOf(StringService::class, $captured);
    }

    public function testTerminateCleansRequestScopedServicesAfterCallbacks(): void
    {
        $_SESSION = [];

        $request = new Request();
        $response = new Response('ok');
        $session = new Session();
        $redirect = new RedirectResponse();

        $auth = $this->getMockBuilder(ActorManager::class)
            ->onlyMethods(['forgetActors'])
            ->getMock();

        $auth->expects($this->once())
            ->method('forgetActors');

        $this->app->instance('request', $request);
        $this->app->instance('response', $response);
        $this->app->instance('session', $session);
        $this->app->instance('redirect', $redirect);
        $this->app->instance('auth', $auth);

        $seenInsideCallback = [];

        $this->app->terminating(function () use (&$seenInsideCallback): void {
            $seenInsideCallback = [
                'request' => $this->app->hasInstance('request'),
                'response' => $this->app->hasInstance('response'),
                'session' => $this->app->hasInstance('session'),
                'redirect' => $this->app->hasInstance('redirect'),
                'auth' => $this->app->hasInstance('auth'),
            ];
        });

        $this->app->terminate($request, $response);

        $this->assertSame([
            'request' => true,
            'response' => true,
            'session' => true,
            'redirect' => true,
            'auth' => true,
        ], $seenInsideCallback);

        $this->assertFalse($this->app->hasInstance('request'));
        $this->assertFalse($this->app->hasInstance('response'));
        $this->assertFalse($this->app->hasInstance('session'));
        $this->assertFalse($this->app->hasInstance('redirect'));
        $this->assertTrue($this->app->hasInstance('auth'));
    }

    public function testTerminateStillCleansRequestScopedServicesWithoutCallbacks(): void
    {
        $_SESSION = [];

        $request = new Request();
        $response = new Response('ok');

        $this->app->instance('request', $request);
        $this->app->instance('response', $response);
        $this->app->instance('session', new Session());
        $this->app->instance('redirect', new RedirectResponse());

        $this->app->terminate($request, $response);

        $this->assertFalse($this->app->hasInstance('request'));
        $this->assertFalse($this->app->hasInstance('response'));
        $this->assertFalse($this->app->hasInstance('session'));
        $this->assertFalse($this->app->hasInstance('redirect'));
    }

    /**
     * Worker-mode regression: a class bound *while handling a request*
     * (mirroring what Router::resolveFormRequestValidationClass() and
     * #[Bind]/#[Resolver] attributes do mid-dispatch for FormRequest
     * classes and route dependencies) must not silently turn into a
     * permanent cross-request singleton. Under a persistent worker
     * (Swoole/FrankenPHP/RoadRunner) reusing one Application across many
     * requests, the second request must get its own fresh instance rather
     * than the first request's — see Container::snapshotBootBindings()
     * and Application::cleanupRequestScopedServices().
     */
    public function testDynamicRequestScopedBindingIsNotReusedAcrossDispatches(): void
    {
        $response = $this->getMockBuilder(Response::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['prepare', 'send'])
            ->getMock();
        $response->method('prepare')->willReturnSelf();
        $response->method('send')->willReturnSelf();

        $seenInstances = [];

        $router = $this->createMock(Router::class);
        $router->method('resolve')->willReturnCallback(function () use ($response, &$seenInstances) {
            if (!$this->app->has(WorkerModeDummyFormRequest::class)) {
                $this->app->singleton(WorkerModeDummyFormRequest::class, fn() => new WorkerModeDummyFormRequest());
            }

            $seenInstances[] = $this->app->make(WorkerModeDummyFormRequest::class);

            return $response;
        });
        $this->app->router = $router;

        $this->app->dispatch(new Request());
        $this->app->terminate(new Request(), $response);

        $this->app->dispatch(new Request());
        $this->app->terminate(new Request(), $response);

        $this->assertCount(2, $seenInstances);
        $this->assertNotSame(
            $seenInstances[0],
            $seenInstances[1],
            'A binding registered while handling one request must not be reused by the next request under a persistent worker.'
        );

        // The binding definition itself is fine to keep (cheap, and lets
        // the next request resolve fresh) — only the *resolved instance*
        // must not survive.
        $this->assertTrue($this->app->has(WorkerModeDummyFormRequest::class));
    }

    /**
     * Worker-mode regression: Config::set()/Application::setLocale() calls
     * made while handling one request (e.g. from middleware) must not
     * leak into whichever request the same persistent worker serves next.
     */
    public function testTerminateResetsRuntimeConfigOverrides(): void
    {
        // Establish a known baseline via the same reset path terminate()
        // uses, regardless of what state earlier tests in this process
        // left Config in. Config::get() ensures initialize() has run
        // (Config::all() alone does not, and will warn on a null cache
        // file path if called first in a fresh process).
        Config::get('app.locale');
        Config::resetRuntimeOverrides();
        $bootState = Config::all();

        Config::set('app.locale', '__worker_leak_probe__');
        $this->assertSame('__worker_leak_probe__', Config::get('app.locale'));

        $this->app->terminate(new Request(), new Response('ok'));

        $this->assertSame(
            $bootState,
            Config::all(),
            'A config mutation made while handling one request must not leak into the next request a persistent worker serves.'
        );
    }
}

/**
 * A minimal stand-in for a FormRequest/route-dependency class that the
 * router binds the first time a route needs it — see
 * testDynamicRequestScopedBindingIsNotReusedAcrossDispatches().
 */
class WorkerModeDummyFormRequest
{
}
