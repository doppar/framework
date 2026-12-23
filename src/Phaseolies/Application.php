<?php

namespace Phaseolies;

use Phaseolies\Auth\ActorManager;
use Phaseolies\Support\Router;
use Phaseolies\Launchers\GhostableLauncher;
use Phaseolies\Launchers\PackageManifest;
use Phaseolies\Launchers\ServiceLauncher;
use Phaseolies\Http\DispatchResult;
use Phaseolies\Http\Response;
use Phaseolies\Http\Request;
use Phaseolies\Http\Contracts\GatewayInterface;
use Phaseolies\Http\Exceptions\HttpException;
use Phaseolies\Http\Exceptions\BadRequestHttpException;
use Phaseolies\Http\Exceptions\HttpResponseException;
use Phaseolies\Session\Contracts\CommittableSession;
use Doppar\Faultline\ErrorHandler;
use Phaseolies\DI\Container;
use Phaseolies\Config\Config;
use Phaseolies\Support\DeferScope;
use Phaseolies\Support\ExecutionContext;
use Phaseolies\ApplicationBuilder;
use Devium\Toml\Toml;
use RuntimeException;

class Application extends Container
{
    /**
     * The current version of the Doppar framework.
     */
    const VERSION = '4.12.0';

    /**
     * The base path of the application installation.
     *
     * @var string
     */
    protected $basePath;

    /**
     * Indicates if the application has been bootstrapped.
     *
     * @var bool
     */
    protected $hasBeenBootstrapped = false;

    /**
     * Indicates if the application has been booted.
     *
     * @var bool
     */
    protected $booted = false;

    /**
     * The path to the bootstrap directory.
     *
     * @var string
     */
    protected $bootstrapPath;

    /**
     * The path to the application resources.
     *
     * @var string
     */
    protected $templatesPath;

    /**
     * The path to the client-side assets directory.
     *
     * @var string
     */
    protected $clientPath;

    /**
     * The path to the application directory.
     *
     * @var string
     */
    protected $appPath;

    /**
     * The path to the configuration files.
     *
     * @var string
     */
    protected $configPath;

    /**
     * The path to the database directory.
     *
     * @var string
     */
    protected $schemaPath;

    /**
     * The path to the public directory.
     *
     * @var string
     */
    protected $publicPath;

    /**
     * The path to the storage directory.
     *
     * @var string
     */
    protected $storagePath;

    /**
     * The name of the environment file.
     *
     * @var string
     */
    protected $environmentFile = 'env.toml';

    /**
     * The environment name.
     *
     * @var string|null
     */
    protected $environment;

    /**
     * Indicates if the application is running in the console.
     *
     * @var bool|null
     */
    protected $isRunningInConsole = null;

    /**
     * The registered service launchers.
     *
     * @var array
     */
    protected $serviceProviders = [];

    /**
     * The queued ghost providers keyed by class name.
     *
     * @var array<class-string<ServiceLauncher>, ServiceLauncher>
     */
    protected array $ghostProviders = [];

    /**
     * The services that were bound when each ghost provider was queued.
     *
     * @var array<class-string<ServiceLauncher>, array{bindings: array<string, mixed>, aliases: array<string, string>}>
     */
    protected array $ghostSnapshots = [];

    /**
     * Map of service identifiers to ghost provider classes.
     *
     * @var array<string, class-string<ServiceLauncher>>
     */
    protected array $ghostServices = [];

    /**
     * Tracks ghost providers that have already been loaded.
     *
     * @var array<class-string<ServiceLauncher>, true>
     */
    protected array $loadedGhostProviders = [];

    /**
     * Tracks ghost providers currently being loaded.
     *
     * @var array<class-string<ServiceLauncher>, true>
     */
    protected array $loadingGhostProviders = [];

    /**
     * Indicates if the providers has been booted
     *
     * @var bool
     */
    protected $providersBooted = false;

    /**
     * Indicates if the application is currently booting eager providers.
     *
     * @var bool
     */
    protected bool $bootingProviders = false;

    /**
     * Tracks providers whose boot method has already run.
     *
     * @var array<class-string<ServiceLauncher>, true>
     */
    protected array $bootedProviderClasses = [];

    /**
     * @var Router
     */
    public Router $router;

    /**
     * Holds the cached configuration flag.
     *
     * @var null
     */
    protected $cachedConfig = null;

    /**
     * Stores cached paths to avoid redundant file system lookups.
     *
     * @var array<string>
     */
    protected $pathCache = [];

    /**
     * The paths listed below will bypass CSRF token verification.
     *
     * @var array<string>
     */
    protected $relaxablePaths = [];

    /**
     * Callbacks that should run after the request lifecycle has finished.
     *
     * @var array<int, array{callback: callable, parameters: array<int, \ReflectionParameter>}>
     */
    protected array $terminatingCallbacks = [];

    /**
     * Active defer scopes, innermost last.
     *
     * @var array<int, DeferScope>
     */
    protected array $deferScopes = [];

    /**
     * Custom reporter for exceptions thrown by deferred callbacks.
     *
     * @var callable|null
     */
    protected $deferFailureReporter = null;

    /**
     * Application constructor.
     *
     * Initializes the application by:
     * - Setting the application instance in the container.
     * - Recording the base path and deriving every other framework
     *   path from it, before anything below can ask for one.
     * - Loading environment variables from .env before anything else.
     * - Setting up exception handling.
     * - Loading configuration.
     * - Registering and booting core service providers.
     *
     * @param string $basePath
     */
    public function __construct(string $basePath)
    {
        parent::setInstance($this);
        $this->withBasePath($basePath);
        $this->loadEnvironmentVariables();
        $this->withExceptionHandler();
        $this->withConfiguration();
        $this->bindSingletonClasses();
        $this->registerCoreProviders();
        $this->bootCoreProviders();
    }

    /**
     * Gets the language path.
     *
     * @return string
     */
    public function langPath($path = ''): string
    {
        return $this->getPath($this->buildPathFragment('templates/lang', $path));
    }

    /**
     * Configures the application
     *
     * @param Application $app
     * @return \Phaseolies\ApplicationBuilder
     */
    public function configure(Application $app): ApplicationBuilder
    {
        return (new ApplicationBuilder($app))->withTimezone();
    }

    /**
     * Set the application base path
     *
     * @param string $basePath
     * @return self
     */
    public function withBasePath(string $basePath): self
    {
        $this->basePath = rtrim($basePath, '\/');

        $this->setNecessaryFolderPath();

        return $this;
    }

    /**
     * Registers the exception handler for the application.
     *
     * @return self
     */
    public function withExceptionHandler(): self
    {
        ErrorHandler::handle();

        return $this;
    }

    /**
     * Load environment variables from env.toml
     *
     * @return void
     */
    protected function loadEnvironmentVariables(): void
    {
        if (isset($_ENV['APP_ENV'])) {
            return;
        }

        $tomlFile = $this->basePath('env.toml');

        if (is_file($tomlFile)) {
            $this->loadTomlEnvironment($tomlFile);
        }
    }

    /**
     * Load environment variables from a flat env.toml file.
     *
     * @param string $file
     * @return void
     *
     * @throws RuntimeException
     */
    protected function loadTomlEnvironment(string $file): void
    {
        $values = Toml::decode(file_get_contents($file), asArray: true);

        foreach ($values as $key => $value) {
            if (is_array($value)) {
                throw new RuntimeException(
                    "env.toml key \"{$key}\" must be a scalar value — nested tables and arrays are not supported."
                );
            }

            if (getenv($key) !== false) {
                continue;
            }

            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }

    /**
     * Registers the application configuration
     *
     * @return self
     */
    public function withConfiguration(): self
    {
        if ($this->cachedConfig === null) {
            Config::initialize();
            $this->cachedConfig = true;
        }

        $this->environment = config('app.env') ?? env('APP_ENV');

        return $this;
    }

    /**
     * Get the current application running environments
     *
     * @return string
     */
    public function getEnvironment(): string
    {
        return $this->environment ?? config('app.env');
    }

    /**
     * Registers core service providers.
     *
     * @return self
     */
    protected function registerCoreProviders(): self
    {
        $launchers = config('app.launchers') ?? [];

        $this->registerProviders([
            ...$this->loadCoreProviders(),
            ...$this->discoverLaunchers($launchers),
            ...$launchers,
        ]);

        return $this;
    }

    /**
     * Get the launchers of the installed packages that the application does not list itself.
     *
     * @param array $listed
     * @return array
     */
    protected function discoverLaunchers(array $listed): array
    {
        $listed = array_map(static fn(string $launcher): string => ltrim($launcher, '\\'), $listed);

        return array_diff((new PackageManifest($this->basePath()))->launchers(), $listed);
    }

    /**
     * Registers a list of service providers.
     *
     * @param array $providers
     */
    protected function registerProviders(array $providers = []): void
    {
        foreach ($providers as $provider) {
            $providerInstance = new $provider($this);

            if ($providerInstance instanceof ServiceLauncher) {
                if ($this->shouldQueueGhostProvider($providerInstance)) {
                    $this->queueGhostProvider($providerInstance);
                    continue;
                }

                $this->registerProviderInstance($providerInstance);
            }
        }
    }

    /**
     * Determine if the provider should be queued as a ghost provider
     *
     * @param ServiceLauncher $providerInstance
     * @return bool
     */
    protected function shouldQueueGhostProvider(ServiceLauncher $providerInstance): bool
    {
        return !$this->runningInConsole() && $providerInstance instanceof GhostableLauncher;
    }

    /**
     * Register and track an eager provider instance.
     *
     * @param ServiceLauncher $providerInstance
     * @return void
     */
    protected function registerProviderInstance(ServiceLauncher $providerInstance): void
    {
        $providerInstance->register();

        $this->serviceProviders[] = $providerInstance;
    }

    /**
     * Queue a ghost provider until one of its services is requested.
     *
     * @param ServiceLauncher $providerInstance
     * @return void
     */
    protected function queueGhostProvider(ServiceLauncher $providerInstance): void
    {
        /** @var ServiceLauncher&GhostableLauncher $providerInstance */
        $providerClass = $providerInstance::class;

        $this->ghostProviders[$providerClass] = $providerInstance;
        $this->ghostSnapshots[$providerClass] = $this->serviceSnapshot();

        foreach ($providerInstance->ghosts() as $ghost) {
            if (!is_string($ghost) || $ghost === '') {
                continue;
            }

            $this->ghostServices[$ghost] = $providerClass;
        }
    }

    /**
     * Boots core service providers.
     *
     * @return self
     */
    protected function bootCoreProviders(): self
    {
        $this->bootProviders();

        if (!$this->providersBooted) {
            $this->providersBooted = true;
        }

        return $this;
    }

    /**
     * Boots a list of service providers.
     *
     * @return void
     */
    protected function bootProviders(): void
    {
        $this->bootingProviders = true;

        try {
            foreach ($this->serviceProviders as $providerInstance) {
                $this->bootProviderInstance($providerInstance);
            }
        } finally {
            $this->bootingProviders = false;
        }

        $this->bootstrap();

        $this->bootServices();
    }

    /**
     * Sets necessary folder paths for the application.
     *
     * @return void
     */
    protected function setNecessaryFolderPath(): void
    {
        $this->configPath = $this->configPath();
        $this->appPath = $this->appPath();
        $this->bootstrapPath = $this->bootstrapPath();
        $this->schemaPath = $this->schemaPath();
        $this->publicPath = $this->publicPath();
        $this->storagePath = $this->storagePath();
        $this->templatesPath = $this->templatesPath();
        $this->clientPath = $this->clientPath();
    }

    /**
     * Returns the path for a given folder name.
     *
     * @param string $folder
     * @return string
     */
    protected function getPath(string $folder): string
    {
        $normalizedFolder = trim(str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $folder), DIRECTORY_SEPARATOR);

        if (!isset($this->pathCache[$normalizedFolder])) {
            $this->pathCache[$normalizedFolder] = base_path($normalizedFolder);
        }

        return $this->pathCache[$normalizedFolder];
    }

    /**
     * Gets the templates path.
     *
     * @param string $path
     * @return string
     */
    public function templatesPath($path = ''): string
    {
        return $this->templatesPath = $this->getPath($this->buildPathFragment('templates', $path));
    }

    /**
     * Gets the client assets path.
     *
     * @param string $path
     * @return string
     */
    public function clientPath($path = ''): string
    {
        return $this->clientPath = $this->getPath($this->buildPathFragment('templates/client', $path));
    }

    /**
     * Gets the bootstrap path.
     *
     * @param string $path
     * @return string
     */
    public function bootstrapPath($path = ''): string
    {
        return $this->bootstrapPath = $this->getPath($this->buildPathFragment('runtime', $path));
    }

    /**
     * Gets the database path.
     *
     * @param string $path
     * @return string
     */
    public function schemaPath($path = ''): string
    {
        return $this->schemaPath = $this->getPath($this->buildPathFragment('schema', $path));
    }

    /**
     * Gets the public path.
     *
     * @param string $path
     * @return string
     */
    public function publicPath($path = ''): string
    {
        return $this->publicPath = $this->getPath($this->buildPathFragment('public', $path));
    }

    /**
     * Gets the storage path.
     *
     * @param string $path
     * @return string
     */
    public function storagePath($path = ''): string
    {
        return $this->storagePath = $this->getPath($this->buildPathFragment('storage', $path));
    }

    /**
     * Build a relative path fragment from a prefix and optional child path.
     *
     * @param string $prefix
     * @param string $path
     * @return string
     */
    protected function buildPathFragment(string $prefix, string $path = ''): string
    {
        $normalizedPrefix = trim(str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $prefix), DIRECTORY_SEPARATOR);
        $normalizedPath = trim(str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $path), DIRECTORY_SEPARATOR);

        return $normalizedPath === ''
            ? $normalizedPrefix
            : $normalizedPrefix . DIRECTORY_SEPARATOR . $normalizedPath;
    }

    /**
     * Gets the application path.
     *
     * @return string
     */
    public function appPath(): string
    {
        return $this->appPath = $this->getPath('src');
    }

    /**
     * Gets the base path of the application.
     *
     * @param string $path
     * @return string
     */
    public function basePath(string $path = ''): string
    {
        if ($path === '') {
            return $this->basePath;
        }

        $normalizedPath = trim(str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $path), DIRECTORY_SEPARATOR);

        return rtrim($this->basePath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $normalizedPath;
    }

    /**
     * Gets the configuration path.
     *
     * @return string
     */
    public function configPath($path = ''): string
    {
        return $this->configPath = $this->getPath("runtime/config/{$path}");
    }

    /**
     * Determines if the application is running in the console.
     *
     * @return bool
     */
    public function runningInConsole(): bool
    {
        if ($this->isRunningInConsole === null) {
            $this->isRunningInConsole = \PHP_SAPI === 'cli' || \PHP_SAPI === 'phpdbg';
        }

        return $this->isRunningInConsole;
    }

    /**
     * Checks if the application has been bootstrapped.
     *
     * @return bool
     */
    public function hasBeenBootstrapped(): bool
    {
        return $this->hasBeenBootstrapped;
    }

    /**
     * Checks if the application has booted.
     *
     * @return bool
     */
    public function isBooted(): bool
    {
        return $this->booted;
    }

    /**
     * Setting up necessary class aliases.
     *
     * @return void
     */
    protected function bootstrap(): void
    {
        if (!$this->hasBeenBootstrapped) {
            $this->hasBeenBootstrapped = true;

            foreach (config('app.aliases') as $alias => $facade) {
                if (!class_exists($alias)) {
                    class_alias($facade, $alias);
                }
            }
        }
    }

    /**
     * Boots the application services.
     *
     * @return void
     */
    protected function bootServices(): void
    {
        if (!$this->booted) {
            $this->booted = true;
        }
    }

    /**
     * Resolve a class with its dependencies
     *
     * @template T of object
     * @param class-string<T> $abstract
     * @param array $parameters
     * @return T|string
     */
    public function make($abstract, array $parameters = []): object|string
    {
        $object = parent::make($abstract, $parameters);

        return $object;
    }

    /**
     * Get the current application locale.
     *
     * @return string
     */
    public function getLocale(): string
    {
        return $this['config']->get('app.locale');
    }

    /**
     * Get the current application locale.
     *
     * @return string
     */
    public function currentLocale(): string
    {
        return $this->getLocale();
    }

    /**
     * Get the current application fallback locale.
     *
     * @return string
     */
    public function getFallbackLocale(): string
    {
        return $this['config']->get('app.fallback_locale');
    }

    /**
     * Set the current application locale.
     *
     * @param string $locale
     * @return void
     */
    public function setLocale($locale): void
    {
        $this['config']->set('app.locale', $locale);

        $this['translator']->setLocale($locale);
    }

    /**
     * Set the current application fallback locale.
     *
     * @param string $fallbackLocale
     * @return void
     */
    public function setFallbackLocale($fallbackLocale): void
    {
        $this['config']->set('app.fallback_locale', $fallbackLocale);

        $this['translator']->setFallback($fallbackLocale);
    }

    /**
     * Determine if the application locale is the given locale.
     *
     * @param string $locale
     * @return bool
     */
    public function isLocale($locale): bool
    {
        return $this->getLocale() == $locale;
    }

    /**
     * Bind application necessary paths
     *
     * @return void
     */
    public function bindApplicationNecessaryPath(): void
    {
        $this->singleton('path.lang', fn() => $this->langPath());
        $this->singleton('path.config', fn() => $this->configPath());
        $this->singleton('path.public', fn() => $this->publicPath());
        $this->singleton('path.storage', fn() => $this->storagePath());
        $this->singleton('path.templates', fn() => $this->templatesPath());
        $this->singleton('path.client', fn() => $this->clientPath());
        $this->singleton('path.database', fn() => $this->schemaPath());
    }

    /**
     * Bind all the application core singleton classes
     *
     * @return void
     */
    protected function bindSingletonClasses(): void
    {
        $this->bindApplicationNecessaryPath();

        $this->singleton('request', fn() => Request::capture());

        $this->bindHttpGateway();

        $this->singleton('route', Router::class);
        $this->router = app('route');

        $this->singleton(
            'console',
            fn($app) => new \Phaseolies\Console\Console(
                app: $app,
                version: 'Doppar Framework',
                name: Application::VERSION
            )
        );

        $this->singleton('view', \Phaseolies\Support\View\Factory::class);
        $this->singleton(
            'migrator',
            fn() =>
            new \Phaseolies\Database\Migration\Migrator(
                new \Phaseolies\Database\Migration\MigrationRepository(),
                schema_path('migrations')
            )
        );
    }

    /**
     * Bind the application's HTTP middleware gateway
     *
     * @return void
     */
    protected function bindHttpGateway(): void
    {
        if (!$this->has(GatewayInterface::class) && class_exists(\App\Http\Gateway::class)) {
            $this->singleton(GatewayInterface::class, \App\Http\Gateway::class);
        }
    }

    /**
     * Loads the core service providers for the application.
     *
     * @return array
     */
    protected function loadCoreProviders(): array
    {
        return [
            \Phaseolies\Launchers\FacadeLauncher::class,
            \Phaseolies\Launchers\LanguageLauncher::class,
            \Phaseolies\Launchers\SessionLauncher::class,
            \Phaseolies\Launchers\RouteLauncher::class,
            \Phaseolies\Launchers\CacheLauncher::class,
            \Phaseolies\Launchers\RateLimiterLauncher::class,
        ];
    }

    /**
     * Get all registered service providers
     *
     * @return array
     */
    public function getProviders(): array
    {
        return $this->serviceProviders;
    }

    /**
     * Get all registered service launchers.
     *
     * @return array
     */
    public function getLaunchers(): array
    {
        return $this->serviceProviders;
    }

    /**
     * Get a specific provider by class name
     *
     * @param string $provider
     * @return ServiceLauncher|null
     */
    public function getProvider(string $provider): ?ServiceLauncher
    {
        foreach ($this->serviceProviders as $serviceProvider) {
            if (get_class($serviceProvider) === $provider) {
                return $serviceProvider;
            }
        }

        return null;
    }

    /**
     * Get a registered launcher by class name.
     */
    public function getLauncher(string $launcher): ?ServiceLauncher
    {
        return $this->getProvider($launcher);
    }

    /**
     * Determine if the application has a binding or queued ghost for the given service.
     *
     * @param string $key
     * @return bool
     */
    public function has(string $key): bool
    {
        return parent::has($key) || isset($this->ghostServices[$key]);
    }

    /**
     * Load a queued ghost provider when one of its services is requested.
     *
     * @param string $abstract
     * @return bool
     */
    public function loadGhostProvider(string $abstract): bool
    {
        $providerClass = $this->ghostServices[$abstract] ?? null;

        if ($providerClass === null) {
            return false;
        }

        if (isset($this->loadedGhostProviders[$providerClass]) || isset($this->loadingGhostProviders[$providerClass])) {
            return true;
        }

        $providerInstance = $this->ghostProviders[$providerClass] ?? null;

        if (!$providerInstance instanceof ServiceLauncher) {
            return false;
        }

        $this->loadingGhostProviders[$providerClass] = true;

        foreach (($providerInstance instanceof GhostableLauncher ? $providerInstance->ghosts() : []) as $ghost) {
            // A launcher queued later provides this service instead, so it has to be bound already.
            if (($this->ghostServices[$ghost] ?? $providerClass) !== $providerClass) {
                $this->loadGhostProvider($ghost);
            }

            unset($this->ghostServices[$ghost]);
        }

        try {
            $this->registerBeneath(
                $this->ghostSnapshots[$providerClass],
                fn() => $this->registerProviderInstance($providerInstance)
            );

            if ($this->providersBooted || $this->bootingProviders) {
                $this->bootProviderInstance($providerInstance);
            }

            $this->loadedGhostProviders[$providerClass] = true;

            return true;
        } finally {
            unset(
                $this->loadingGhostProviders[$providerClass],
                $this->ghostProviders[$providerClass],
                $this->ghostSnapshots[$providerClass]
            );
        }
    }

    /**
     * Boot a provider instance once.
     *
     * @param ServiceLauncher $providerInstance
     * @return void
     */
    protected function bootProviderInstance(ServiceLauncher $providerInstance): void
    {
        $providerClass = $providerInstance::class;

        if (isset($this->bootedProviderClasses[$providerClass])) {
            return;
        }

        $providerInstance->launch();

        $this->bootedProviderClasses[$providerClass] = true;
    }

    /**
     * Determine if the application is in the given environment.
     *
     * @param string|array $environments
     * @return bool
     */
    public function environment(...$environments): bool
    {
        if (count($environments) === 1 && is_array($environments[0])) {
            $environments = $environments[0];
        }

        $current = $this['config']->get('app.env', 'production');

        foreach ($environments as $environment) {
            if ($environment === $current || strtolower($environment) === strtolower($current)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get or check the current application environment.
     *
     * @param string|null $environment
     * @return string|bool
     */
    public function environmentIs($environment = null): string|bool
    {
        if (is_null($environment)) {
            return $this['config']->get('app.env', 'production');
        }

        return $this->environment($environment);
    }

    /**
     * Determine if the application is running in production.
     *
     * @return bool
     */
    public function isProduction(): bool
    {
        return $this->environment('production');
    }

    /**
     * Determine if the application is running in development.
     *
     * @return bool
     */
    public function isDevelopment(): bool
    {
        return $this->environment('development', 'local');
    }

    /**
     * Determines if the application is running UNIT TEST
     *
     * @return bool
     */
    public function isRunningUnitTests(): bool
    {
        return strpos($_SERVER['argv'][0] ?? '', 'phpunit') !== false;
    }

    /**
     * Get the environment file the application is using.
     *
     * @return string
     */
    public function environmentFile(): string
    {
        return $this->environmentFile;
    }

    /**
     * Set the environment file to be loaded during bootstrapping.
     *
     * @param string $file
     * @return $this
     */
    public function loadEnvironmentFrom($file): self
    {
        $this->environmentFile = $file;

        return $this;
    }

    /**
     * The paths listed below will bypass CSRF token verification.
     *
     * @param array $relaxablePaths
     * @return self
     */
    public function setRelaxablePaths(array $relaxablePaths = []): self
    {
        $this->relaxablePaths = $relaxablePaths;

        return $this;
    }

    /**
     * Get the paths that will bypass CSRF token verification.
     *
     * @return array
     */
    public function getRelaxablePaths(): array
    {
        return $this->relaxablePaths;
    }

    /**
     * Register a callback to run after the response has been sent.
     *
     * Supported callback parameter names are: $request, $response, $exception.
     *
     * @param callable $callback
     * @return self
     */
    public function terminating(callable $callback): self
    {
        $this->terminatingCallbacks[] = [
            'callback' => $callback,
            'parameters' => $this->reflectCallable($callback)->getParameters(),
        ];

        return $this;
    }

    /**
     * Run all registered terminating callbacks for the completed request.
     *
     * @param Request $request
     * @param Response|null $response
     * @param \Throwable|null $exception
     * @return void
     */
    public function terminate(
        Request $request,
        ?Response $response = null,
        ?\Throwable $exception = null,
        ?DeferScope $deferScope = null,
        ?ExecutionContext $context = null
    ): void {
        if ($context !== null) {
            $this->resumeContext($context);
        }

        if ($deferScope !== null) {
            // Make the request scope current again so terminating callbacks
            // can still defer cleanup into it.
            $this->resumeDeferScope($deferScope);
        }

        $terminationFailure = null;

        try {
            foreach ($this->terminatingCallbacks as $callback) {
                $this->callTerminatingCallback($callback, $request, $response, $exception);
            }
        } catch (\Throwable $e) {
            // Remember it so deferred-callback failures are reported against the
            // exception that is actually ending the request, then let it propagate.
            $terminationFailure = $e;

            throw $e;
        } finally {
            try {
                if ($deferScope !== null) {
                    $this->endDeferScope($deferScope, $terminationFailure ?? $exception);
                }
            } finally {
                $cleanupFailure = null;

                try {
                    $this->cleanupRequestScopedServices();
                } catch (\Throwable $e) {
                    $cleanupFailure = $e;
                }

                try {
                    if ($context !== null) {
                        $this->endContext($context, $terminationFailure ?? $cleanupFailure);
                    }
                } finally {
                    if ($cleanupFailure !== null) {
                        // Never replace the exception that is already ending the request.
                        if ($terminationFailure !== null) {
                            $this->reportTeardownFailure('Request cleanup failed', $cleanupFailure);
                        } else {
                            throw $cleanupFailure;
                        }
                    }
                }
            }
        }
    }

    /**
     * Register a callback to run when the current execution ends.
     *
     * @param callable $callback
     * @return self
     * @throws \LogicException
     */
    public function defer(callable $callback): self
    {
        $scope = end($this->deferScopes);

        if (!$scope instanceof DeferScope) {
            throw new \LogicException(
                'defer() was called outside an active execution scope. '
                    . 'Run the code through runInDeferScope(), an HTTP dispatch or a console command.'
            );
        }

        $scope->push($callback);

        return $this;
    }

    /**
     * Determine if a defer scope is currently active.
     *
     * @return bool
     */
    public function hasDeferScope(): bool
    {
        return $this->deferScopes !== [];
    }

    /**
     * Start a new, independent defer scope and make it the current one.
     *
     * @return DeferScope
     */
    public function beginDeferScope(): DeferScope
    {
        return $this->deferScopes[] = new DeferScope();
    }

    /**
     * Detach a scope from the active stack without running its callbacks.
     *
     *
     * @param DeferScope $scope
     * @return void
     */
    public function suspendDeferScope(DeferScope $scope): void
    {
        $index = array_search($scope, $this->deferScopes, true);

        if ($index === false) {
            return;
        }

        while (count($this->deferScopes) > $index + 1) {
            $this->endDeferScope(end($this->deferScopes));
        }

        array_pop($this->deferScopes);
    }

    /**
     * Make a previously suspended scope the current scope again.
     *
     * @param DeferScope $scope
     * @return void
     */
    public function resumeDeferScope(DeferScope $scope): void
    {
        if ($scope->isClosed() || in_array($scope, $this->deferScopes, true)) {
            return;
        }

        $this->deferScopes[] = $scope;
    }

    /**
     * End a defer scope: run its callbacks and discard it.
     *
     * @param DeferScope $scope
     * @param \Throwable|null $exception
     * @return void
     */
    public function endDeferScope(DeferScope $scope, ?\Throwable $exception = null): void
    {
        $index = array_search($scope, $this->deferScopes, true);

        if ($index === false) {
            // Not current: either already ended or suspended. Run a
            // suspended scope in place; a closed scope is a no-op.
            $this->deferScopes[] = $scope;
            $index = count($this->deferScopes) - 1;
        }

        while (count($this->deferScopes) > $index) {
            // Run while still current, so callbacks may defer further cleanup.
            $ending = end($this->deferScopes);
            $failures = $ending->run();

            if (end($this->deferScopes) === $ending) {
                array_pop($this->deferScopes);
            }

            foreach ($failures as $failure) {
                $this->reportDeferFailure($failure, $exception);
            }
        }
    }

    /**
     * Run a callback inside its own defer scope.
     *
     * @param callable $callback
     * @return mixed
     */
    public function runInDeferScope(callable $callback): mixed
    {
        $scope = $this->beginDeferScope();

        try {
            return $callback();
        } catch (\Throwable $e) {
            $this->endDeferScope($scope, $e);

            throw $e;
        } finally {
            $this->endDeferScope($scope);
        }
    }

    /**
     * Set a custom reporter for exceptions thrown by deferred callbacks.
     *
     * @param callable(\Throwable, ?\Throwable): void|null $reporter
     * @return self
     */
    public function reportDeferredExceptionsUsing(?callable $reporter): self
    {
        $this->deferFailureReporter = $reporter;

        return $this;
    }

    /**
     * Report an exception thrown by a deferred callback.
     *
     * @param \Throwable $failure
     * @param \Throwable|null $original
     * @return void
     */
    protected function reportDeferFailure(\Throwable $failure, ?\Throwable $original): void
    {
        $reported = false;

        try {
            if ($this->deferFailureReporter !== null) {
                ($this->deferFailureReporter)($failure, $original);
                $reported = true;
            } elseif ($this->has('log')) {
                \Phaseolies\Support\Facades\Log::error('Deferred callback failed: ' . $failure->getMessage(), [
                    'exception' => $failure,
                ]);
                $reported = true;
            }
        } catch (\Throwable) {
            // Reporting must never break cleanup; fall through to the last resort.
        }

        if (!$reported) {
            // No reporter or logger took it (absent, or it threw). Cleanup failures
            // are never propagated, so leave a best-effort trace rather than none.
            try {
                error_log(sprintf(
                    'Deferred callback failed: %s: %s in %s:%d',
                    get_class($failure),
                    $failure->getMessage(),
                    $failure->getFile(),
                    $failure->getLine()
                ));
            } catch (\Throwable) {
                // Nothing left to try.
            }
        }
    }

    /**
     * Drop resolved request-scoped services while preserving their bindings.
     *
     * @return void
     */
    protected function cleanupRequestScopedServices(): void
    {
        if ($this->hasInstance('auth')) {
            $auth = $this->make('auth');

            if ($auth instanceof ActorManager) {
                $auth->forgetActors();
            }
        }

        foreach (['session', 'request', 'response', 'redirect'] as $abstract) {
            $this->forgetResolved($abstract);
        }

        // re-resolves fresh instance instead of reusing it.
        $this->forgetRequestScopedInstances();

        // Undo any config() mutation made while handling
        // this request, so it doesn't leak into the next one.
        Config::resetRuntimeOverrides();
    }

    /**
     * Invoke a terminating callback with the current lifecycle context.
     *
     * @param array{callback: callable, parameters: array<int, \ReflectionParameter>} $callback
     * @param Request $request
     * @param Response|null $response
     * @param \Throwable|null $exception
     * @return void
     */
    protected function callTerminatingCallback(array $callback, Request $request, ?Response $response = null, ?\Throwable $exception = null): void
    {
        $namedContext = [
            'request' => $request,
            'response' => $response,
            'exception' => $exception,
        ];

        $arguments = [];

        foreach ($callback['parameters'] as $parameter) {
            $resolved = false;
            $type = $parameter->getType();

            if ($type instanceof \ReflectionNamedType && !$type->isBuiltin()) {
                $typeName = $type->getName();

                if ($request instanceof $typeName) {
                    $arguments[] = $request;
                    $resolved = true;
                } elseif ($response instanceof $typeName) {
                    $arguments[] = $response;
                    $resolved = true;
                } elseif ($exception instanceof $typeName) {
                    $arguments[] = $exception;
                    $resolved = true;
                } elseif ($this->typeAllowsNull($type)) {
                    $arguments[] = null;
                    $resolved = true;
                }
            } elseif ($type instanceof \ReflectionUnionType && $this->typeAllowsNull($type)) {
                $arguments[] = null;
                $resolved = true;
            }

            if (!$resolved && array_key_exists($parameter->getName(), $namedContext)) {
                $arguments[] = $namedContext[$parameter->getName()];
                $resolved = true;
            }

            if (!$resolved) {
                $primitives = $namedContext;
                $arguments[] = $this->resolveDependency($parameter, $primitives);
            }
        }

        call_user_func_array($callback['callback'], $arguments);
    }

    /**
     * Create a reflection instance for a generic PHP callable.
     *
     * @param callable $callback
     * @return \ReflectionFunctionAbstract
     */
    protected function reflectCallable(callable $callback): \ReflectionFunctionAbstract
    {
        if (is_array($callback)) {
            return new \ReflectionMethod($callback[0], $callback[1]);
        }

        if (is_object($callback) && method_exists($callback, '__invoke')) {
            return new \ReflectionMethod($callback, '__invoke');
        }

        return new \ReflectionFunction($callback);
    }

    /**
     * Determine whether a reflected parameter type explicitly allows null.
     *
     * @param \ReflectionType $type
     * @return bool
     */
    protected function typeAllowsNull(\ReflectionType $type): bool
    {
        if ($type instanceof \ReflectionNamedType) {
            return $type->allowsNull();
        }

        if ($type instanceof \ReflectionUnionType) {
            foreach ($type->getTypes() as $innerType) {
                if ($innerType instanceof \ReflectionNamedType && $innerType->getName() === 'null') {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Resolve the incoming request into a response instance.
     *
     * @param Request $request
     * @return Response
     * @throws BadRequestHttpException
     */
    public function handle(Request $request): Response
    {
        if ($error = $request->getMalformedRequestError()) {
            throw $error instanceof BadRequestHttpException
                ? $error
                : new BadRequestHttpException($error->getMessage(), $error);
        }

        return $this->router->resolve($this, $request);
    }

    /**
     * Dispatches the application request.
     *
     * @param Request $request
     * @return DispatchResult
     */
    public function dispatch($request): DispatchResult
    {
        $this->snapshotBootBindings();

        $context = $this->beginContext(ExecutionContext::REQUEST, $this->requestContextMetadata($request));
        $deferScope = $this->beginDeferScope();

        try {
            $this->instance('request', $request);

            $response = $this->handle($request);

            $this->commitSession($request, $response);

            $response->prepare($request)->send();

            $this->terminateSession($request);

            $this->suspendDeferScope($deferScope);
            $this->suspendContext($context);

            return new DispatchResult($this, $request, $response, null, $deferScope, $context);
        } catch (HttpException $e) {
            try {
                $this->renderHttpException($request, $e);
            } catch (\Throwable $renderFailure) {
                $this->endDeferScope($deferScope, $renderFailure);
                $this->endContext($context, $renderFailure);

                throw $renderFailure;
            }

            $this->suspendDeferScope($deferScope);
            $this->suspendContext($context);

            return new DispatchResult($this, $request, null, $e, $deferScope, $context);
        } catch (\Throwable $e) {
            // Validation failures and abort() are thrown as exceptions that carry
            // the response to send (usually a redirect with flashed errors and
            // old input). The global error handler sends it, so the session
            // must be saved onto that response here, before it is rethrown.
            if ($e instanceof HttpResponseException && $e->hasResponse()) {
                $this->commitSessionSafely($request, $e->getResponse());
            } else {
                $this->endSessionSafely($request);
            }

            $this->endDeferScope($deferScope, $e);
            $this->endContext($context, $e);

            throw $e;
        }
    }

    /**
     * Persist the session of the request
     *
     * @param Request $request
     * @param Response|null $response
     * @return void
     */
    protected function commitSession(Request $request, ?Response $response = null): void
    {
        $session = $request->session();

        if ($session instanceof CommittableSession) {
            $session->commit($response);
        }
    }

    /**
     * Render the error page of an HTTP exception, then save the session.
     *
     * @param Request $request
     * @param HttpException $exception
     * @return void
     */
    protected function renderHttpException(Request $request, HttpException $exception): void
    {
        $level = ob_get_level();

        ob_start();

        try {
            Response::dispatchHttpException($exception);
        } catch (\Throwable $failure) {
            $this->commitSessionSafely($request);

            while (ob_get_level() > $level) {
                ob_end_clean();
            }

            throw $failure;
        }

        $this->commitSessionSafely($request);

        while (ob_get_level() > $level) {
            ob_end_flush();
        }
    }

    /**
     * Persist the session without ever replacing the exception that is already ending the request
     *
     * @param Request $request
     * @param Response|null $response
     * @return void
     */
    protected function commitSessionSafely(Request $request, ?Response $response = null): void
    {
        try {
            $this->commitSession($request, $response);
        } catch (\Throwable $failure) {
            $this->reportSessionFailure($failure);
        }
    }

    /**
     * Apply a logout of a request that is failing, ignoring everything else.
     *
     * @param Request $request
     * @return void
     */
    protected function endSessionSafely(Request $request): void
    {
        try {
            $session = $request->session();

            if ($session instanceof CommittableSession) {
                $session->commitEnd();
            }
        } catch (\Throwable $failure) {
            $this->reportSessionFailure($failure);
        }
    }

    /**
     * Log a session operation that failed after the request could no longer be told about it
     *
     * @param \Throwable $failure
     * @return void
     */
    protected function reportSessionFailure(\Throwable $failure): void
    {
        try {
            error('[Doppar] A session operation failed and its changes were lost: ' . $failure->getMessage(), ['exception' => $failure]);
        } catch (\Throwable) {
            // Logging must never turn a lost save into a second failure.
        }
    }

    /**
     * Run the session housekeeping once the response has been sent
     *
     * @param Request $request
     * @return void
     */
    protected function terminateSession(Request $request): void
    {
        $session = $request->session();

        if ($session instanceof CommittableSession) {
            try {
                $session->terminate();
            } catch (\Throwable $failure) {
                $this->reportSessionFailure($failure);
            }
        }
    }

    /**
     * Describe a request for its execution context. Must never throw.
     *
     * @param mixed $request
     * @return array<string, mixed>
     */
    protected function requestContextMetadata($request): array
    {
        $metadata = [];

        try {
            $metadata = array_filter([
                'method' => $request->method(),
                'path' => $request->getPath(),
                'request_id' => $request->header('X-Request-Id'),
            ], static fn($value) => $value !== null && $value !== '');
        } catch (\Throwable) {
            // Metadata is best-effort; the request must still be served.
        }

        return $metadata;
    }
}
