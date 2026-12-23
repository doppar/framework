<?php

namespace Phaseolies\DI;

use ArrayAccess;
use Phaseolies\DI\Attributes\Immutable;
use Phaseolies\DI\Concerns\InteractsWithExecutionContexts;

class Container implements ArrayAccess
{
    use InteractsWithExecutionContexts;

    public const SCOPE_SINGLETON = 'singleton';

    public const SCOPE_EXECUTION = 'execution';

    public const SCOPE_TRANSIENT = 'transient';

    /**
     * Array to hold service definitions.
     *
     * @var array<string, mixed>
     */
    private array $bindings = [];

    /**
     * Array to hold singleton instances.
     *
     * @var array<string, mixed>
     */
    private array $instances = [];

    /**
     * Registered aliases, keyed by alias name and pointing at the abstract
     * they stand for. Every lookup is redirected to the canonical key, so an
     * alias shares the resolved instance and lifecycle of its target.
     *
     * @var array<string, string>
     */
    private array $aliases = [];

    /**
     * Array to track currently resolving classes (for circular dependency detection)
     *
     * @var array<string, bool>
     */
    private array $resolving = [];

    /**
     * Cached reflection metadata for concrete classes.
     *
     * @var array<class-string, array{reflector: \ReflectionClass, parameters: array<int, array{name: string, type: \ReflectionType|null, typeName: string|null, allowsNull: bool, builtin: bool, defaultAvailable: bool, default: mixed, variadic: bool}>}>
     */
    private array $buildMetadata = [];

    /**
     * Whether each class seen by freezeResolved() is a frozen service.
     *
     * @var array<class-string, bool>
     */
    private array $immutableClasses = [];

    /**
     * The container instance.
     *
     * @var self|null
     */
    private static ?self $instance = null;

    /**
     * The set of binding keys that existed the moment boot finished — see
     * {@see snapshotBootBindings()}.
     *
     * @var array<string, true>
     */
    private array $bootBindingKeys = [];

    /**
     * Whether {@see snapshotBootBindings()} has run yet.
     *
     * @var bool
     */
    private bool $bootBindingsSnapshotted = false;

    public function __construct()
    {
        $this->resolving = [];
    }

    /**
     * Prevent cloning of the container instance
     */
    public function __clone() {}

    /**
     * Prevent unserialization of the container instance
     */
    public function __wakeup() {}

    /**
     * Check if a binding exists at the specified offset.
     *
     * @param mixed $offset
     * @return bool
     */
    public function offsetExists($offset): bool
    {
        return $this->has($offset);
    }

    /**
     * Get the binding value at the specified offset.
     *
     * @param mixed $offset
     * @return mixed
     */
    public function offsetGet($offset): mixed
    {
        return $this->get($offset);
    }

    /**
     * Set a binding at the specified offset.
     *
     * @param mixed $offset
     * @param mixed $value
     * @return void
     */
    public function offsetSet($offset, $value): void
    {
        $this->bind($offset, $value);
    }

    /**
     * Unset/remove a binding at the specified offset.
     *
     * @param mixed $offset
     * @return void
     */
    public function offsetUnset($offset): void
    {
        unset($this->aliases[$offset]);

        $this->forgetAliasesOf($offset);

        unset($this->bindings[$offset], $this->instances[$offset]);
        $this->forgetScopedInstance($offset);
    }

    /**
     * Bind a service to the container.
     *
     * @param string $abstract
     * @param callable|string|null $concrete
     * @param bool $singleton
     * @return void
     */
    public function bind(string $abstract, callable|string|null $concrete = null, bool $singleton = false): void
    {
        $abstract = $this->getAlias($abstract);

        if ($concrete === null) {
            $concrete = $abstract;
        }

        $this->bindings[$abstract] = [
            'concrete' => $concrete,
            'singleton' => $singleton
        ];

        if ($singleton) {
            $this->instances[$abstract] = null;
        }
    }

    /**
     * Bind a service whose instance lives for one execution context
     *
     * @param string $abstract
     * @param callable|string|null $concrete
     * @return void
     */
    public function bindExecution(string $abstract, callable|string|null $concrete = null): void
    {
        $this->bindWithScope($abstract, $concrete, self::SCOPE_EXECUTION);
    }

    /**
     * Bind a service with an explicit scope: singleton, execution or transient.
     *
     * @param string $abstract
     * @param callable|string|null $concrete
     * @param string $scope
     * @return void
     *
     * @throws \InvalidArgumentException
     */
    public function bindWithScope(string $abstract, callable|string|null $concrete, string $scope): void
    {
        $abstract = $this->getAlias($abstract);

        match ($scope) {
            self::SCOPE_SINGLETON => $this->bind($abstract, $concrete, true),
            self::SCOPE_TRANSIENT => $this->bind($abstract, $concrete, false),
            self::SCOPE_EXECUTION => $this->bindings[$abstract] = [
                'concrete' => $concrete ?? $abstract,
                'singleton' => false,
                'scope' => self::SCOPE_EXECUTION,
            ],
            default => throw new \InvalidArgumentException(
                "Unknown binding scope [{$scope}]. Use singleton, execution or transient."
            ),
        };

        if ($scope !== self::SCOPE_SINGLETON) {
            unset($this->instances[$abstract]);
        }

        $this->forgetScopedInstance($abstract);
    }

    /**
     * Get the scope a binding was declared with.
     *
     * @param string $abstract
     * @return string|null
     */
    public function scopeOf(string $abstract): ?string
    {
        $abstract = $this->getAlias($abstract);

        if (!isset($this->bindings[$abstract])) {
            return null;
        }

        $binding = $this->bindings[$abstract];

        return $binding['scope'] ?? ($binding['singleton'] ? self::SCOPE_SINGLETON : self::SCOPE_TRANSIENT);
    }

    /**
     * Bind a singleton service to the container.
     *
     * @param string $abstract
     * @param callable|string|null $concrete
     * @return void
     */
    public function singleton(string $abstract, callable|string|null $concrete = null): void
    {
        $this->bind($abstract, $concrete, true);
    }

    /**
     * Remember the services that are bound at this moment.
     *
     * @return array{bindings: array<string, mixed>, aliases: array<string, string>}
     */
    protected function serviceSnapshot(): array
    {
        return ['bindings' => $this->bindings, 'aliases' => $this->aliases];
    }

    /**
     * Bind services as if it happened at the given snapshot, so services bound after it keep precedence.
     *
     * @param array{bindings: array<string, mixed>, aliases: array<string, string>} $snapshot
     * @param callable $register
     * @return void
     */
    protected function registerBeneath(array $snapshot, callable $register): void
    {
        $isLater = static fn(string $type): callable =>
            static fn(mixed $value, string $key): bool => ($snapshot[$type][$key] ?? null) !== $value;

        $bindings = array_filter($this->bindings, $isLater('bindings'), ARRAY_FILTER_USE_BOTH);
        $aliases = array_filter($this->aliases, $isLater('aliases'), ARRAY_FILTER_USE_BOTH);
        $instances = array_intersect_key($this->instances, $bindings);

        $register();

        $this->bindings = array_replace($this->bindings, $bindings);
        $this->instances = array_replace(array_diff_key($this->instances, $bindings), $instances);
        $this->aliases = array_replace(array_diff_key($this->aliases, $bindings), $aliases);
    }

    /**
     * Bind an instance as a singleton.
     *
     * @param string $abstract
     * @param mixed $instance
     * @return void
     */
    public function instance(string $abstract, mixed $instance): void
    {
        $abstract = $this->getAlias($abstract);

        $this->forgetScopedInstance($abstract);

        $this->instances[$abstract] = $instance;

        $this->bindings[$abstract] = [
            'concrete' => fn() => $instance,
            'singleton' => true
        ];
    }

    /**
     * Resolve a service from the container.
     *
     * @template T of object
     * @param class-string<T> $abstract
     * @param array $parameters
     * @return T
     * @throws \RuntimeException
     */
    public function get(string $abstract, array $parameters = []): mixed
    {
        $abstract = $this->getAlias($abstract);

        if (isset($this->resolving[$abstract])) {
            throw new \RuntimeException("Circular dependency detected while resolving [{$abstract}]");
        }

        if (
            !isset($this->bindings[$abstract]) &&
            !array_key_exists($abstract, $this->instances) &&
            method_exists($this, 'loadGhostProvider')
        ) {
            $this->loadGhostProvider($abstract);

            $abstract = $this->getAlias($abstract);
        }

        $this->resolving[$abstract] = true;

        try {
            if (isset($this->instances[$abstract]) && $this->instances[$abstract] !== null) {
                return $this->freezeResolved($this->instances[$abstract]);
            }

            if (isset($this->bindings[$abstract])) {
                $binding = $this->bindings[$abstract];

                if (($binding['scope'] ?? null) === self::SCOPE_EXECUTION) {
                    return $this->executionScopedInstance(
                        $abstract,
                        fn() => $this->resolveBinding($abstract, $binding, $parameters)
                    );
                }

                $resolved = $this->resolveBinding($abstract, $binding, $parameters);

                if ($binding['singleton']) {
                    $this->instances[$abstract] = $resolved;
                }

                return $resolved;
            }

            // Fallback only: no exact instance and no explicit binding for $abstract.
            foreach ($this->instances as $instance) {
                if ($instance instanceof $abstract) {
                    return $this->freezeResolved($instance);
                }
            }

            if (class_exists($abstract) || interface_exists($abstract)) {
                $resolved = $this->build($abstract, $parameters);
                return $resolved;
            }

            throw new \RuntimeException("Target [{$abstract}] is not bound in container and is not a class");
        } finally {
            unset($this->resolving[$abstract]);
        }
    }

    /**
     * Resolve a binding from the container.
     *
     * @param string $abstract
     * @param array $binding
     * @param array $parameters
     * @return mixed
     */
    private function resolveBinding(string $abstract, array $binding, array $parameters): mixed
    {
        $concrete = $binding['concrete'];

        if (is_callable($concrete)) {
            return $this->freezeResolved($concrete($this, $parameters));
        }

        if (is_string($concrete) && class_exists($concrete)) {
            return $this->build($concrete, $parameters);
        }

        return $concrete;
    }

    /**
     * Resolve a class with its dependencies (alias for get)
     *
     * @template T of object
     * @param class-string<T> $abstract
     * @param array $parameters
     * @return T
     */
    public function make(string $abstract, array $parameters = []): mixed
    {
        return $this->get($abstract, $parameters);
    }

    /**
     * Build a concrete instance with dependency injection
     *
     * @template T of object
     * @param class-string<T> $concrete
     * @param array $parameters
     * @return T
     * @throws \RuntimeException
     */
    public function build(string $concrete, array $parameters = []): object
    {
        if (is_subclass_of($concrete, \Phaseolies\Database\Entity\Model::class)) {
            return new $concrete(...$parameters);
        }

        $metadata = $this->buildMetadata[$concrete] ??= $this->inspectBuildMetadata($concrete);
        $reflector = $metadata['reflector'];

        if (!$reflector->isInstantiable()) {
            throw new \RuntimeException("Target [{$concrete}] is not instantiable");
        }

        if ($metadata['parameters'] === []) {
            $instance = new $concrete(...$parameters);
        } else {
            $dependencies = $this->resolveCachedDependencies(
                $metadata['parameters'],
                $parameters,
                $concrete
            );
            $instance = $reflector->newInstanceArgs($dependencies);
        }

        $this->freezeIfImmutable($reflector, $instance);

        return $instance;
    }

    /**
     * Inspect a concrete class once and reuse the metadata for future builds.
     *
     * @param class-string $concrete
     * @return array{reflector: \ReflectionClass, parameters: array<int, array{name: string, type: \ReflectionType|null, typeName: string|null, allowsNull: bool, builtin: bool, defaultAvailable: bool, default: mixed, variadic: bool}>}
     */
    private function inspectBuildMetadata(string $concrete): array
    {
        $reflector = new \ReflectionClass($concrete);

        $constructor = $reflector->getConstructor();
        $parameters = [];

        foreach ($constructor?->getParameters() ?? [] as $parameter) {
            $type = $parameter->getType();

            $parameters[] = [
                'name' => $parameter->getName(),
                'type' => $type,
                'typeName' => $type instanceof \ReflectionNamedType ? $type->getName() : null,
                'allowsNull' => $type?->allowsNull() ?? false,
                'builtin' => $type instanceof \ReflectionNamedType && $type->isBuiltin(),
                'defaultAvailable' => $parameter->isDefaultValueAvailable(),
                'default' => $parameter->isDefaultValueAvailable() ? $parameter->getDefaultValue() : null,
                'variadic' => $parameter->isVariadic(),
            ];
        }

        return ['reflector' => $reflector, 'parameters' => $parameters];
    }

    /**
     * Freeze an object handed out by a closure binding or instance()
     *
     * @param mixed $resolved
     * @return mixed
     */
    private function freezeResolved(mixed $resolved): mixed
    {
        if (!is_object($resolved)) {
            return $resolved;
        }

        $class = $resolved::class;

        $this->immutableClasses[$class] ??= !empty((new \ReflectionClass($resolved))->getAttributes(Immutable::class))
            && method_exists($resolved, 'freeze')
            && method_exists($resolved, 'isFrozen');

        if ($this->immutableClasses[$class] && !$resolved->isFrozen()) {
            $resolved->freeze();
        }

        return $resolved;
    }

    /**
     * Freeze the instance if the class has the #[Immutable] attribute and uses the EnforcesImmutability trait.
     *
     * @param \ReflectionClass $reflector
     * @param object $instance
     * @return void
     */
    private function freezeIfImmutable(\ReflectionClass $reflector, object $instance): void
    {
        $hasAttribute = !empty($reflector->getAttributes(Immutable::class));
        $usesTrait    = method_exists($instance, 'freeze') && method_exists($instance, 'isFrozen');

        if ($hasAttribute && $usesTrait) {
            $instance->freeze();
        }
    }

    /**
     * Resolve constructor dependencies
     *
     * @param \ReflectionParameter[] $parameters
     * @param array $primitives
     * @param string $className
     * @return array
     */
    protected function resolveDependencies(array $parameters, array $primitives = [], string $className = ''): array
    {
        $dependencies = [];

        foreach ($parameters as $parameter) {
            $dependency = $this->resolveDependency($parameter, $primitives, $className);
            $dependencies[] = $dependency;
        }

        return $dependencies;
    }

    /**
     * Resolve constructor dependencies from cached parameter metadata.
     *
     * @param array<int, array{name: string, type: \ReflectionType|null, typeName: string|null, allowsNull: bool, builtin: bool, defaultAvailable: bool, default: mixed, variadic: bool}> $parameters
     * @param array $primitives
     * @param string $className
     * @return array
     */
    protected function resolveCachedDependencies(array $parameters, array $primitives = [], string $className = ''): array
    {
        $dependencies = [];

        foreach ($parameters as $parameter) {
            $name = $parameter['name'];
            $type = $parameter['type'];

            if (!empty($primitives) && array_key_exists($name, $primitives)) {
                $dependencies[] = $primitives[$name];
                continue;
            }

            if ($type !== null && !$parameter['builtin'] && $parameter['typeName'] !== null) {
                $typeName = $parameter['typeName'];

                if ($parameter['allowsNull'] && !$this->has($typeName)) {
                    $dependencies[] = null;
                    continue;
                }

                $dependencies[] = $this->get($typeName);
                continue;
            }

            if ($parameter['defaultAvailable']) {
                $dependencies[] = $parameter['default'];
                continue;
            }

            if ($parameter['variadic']) {
                $dependencies[] = $primitives;
                continue;
            }

            if (!empty($primitives)) {
                $dependencies[] = array_shift($primitives);
                continue;
            }

            throw new \RuntimeException(
                "Unresolvable dependency resolving [\${$name}] in class " . $className
            );
        }

        return $dependencies;
    }

    /**
     * Resolve a single dependency
     *
     * @param \ReflectionParameter $parameter
     * @param array $primitives
     * @param string $className
     * @return mixed
     */
    protected function resolveDependency(\ReflectionParameter $parameter, array &$primitives, string $className = ''): mixed
    {
        $paramName = $parameter->getName();
        $paramType = $parameter->getType();

        // Check if we have a primitive value for this parameter
        if (!empty($primitives) && array_key_exists($paramName, $primitives)) {
            return $primitives[$paramName];
        }

        // Handle class or interface dependencies
        if ($paramType && !$paramType->isBuiltin()) {
            $typeName = $paramType->getName();

            // If it's nullable and not bound, return null
            if ($paramType->allowsNull() && !$this->has($typeName)) {
                return null;
            }

            return $this->get($typeName);
        }

        // Check if parameter has a default value
        if ($parameter->isDefaultValueAvailable()) {
            return $parameter->getDefaultValue();
        }

        // Check for variadic parameters
        if ($parameter->isVariadic()) {
            return $primitives;
        }

        // Check if we can use positional primitives
        if (!empty($primitives)) {
            return array_shift($primitives);
        }

        throw new \RuntimeException(
            "Unresolvable dependency resolving [{$parameter}] in class " .
                ($className ?: $parameter->getDeclaringClass()->getName())
        );
    }

    /**
     * Conditionally execute bindings.
     *
     * @param callable|bool $condition
     * @return self|null
     */
    public function when(callable|bool $condition): ?self
    {
        if (is_callable($condition)) {
            $condition = $condition();
        }

        return $condition ? $this : null;
    }

    /**
     * Check if the container has a binding for the given service.
     *
     * @param string $key
     * @return bool
     */
    public function has(string $key): bool
    {
        $key = $this->getAlias($key);

        return isset($this->bindings[$key]) || class_exists($key);
    }

    /**
     * Check if the container has a resolved instance.
     *
     * @param string $key
     * @return bool
     */
    public function hasInstance(string $key): bool
    {
        $key = $this->getAlias($key);

        return isset($this->instances[$key]) && $this->instances[$key] !== null;
    }

    /**
     * Forget a resolved instance while keeping its binding intact.
     *
     * @param string $abstract
     * @return void
     */
    public function forgetResolved(string $abstract): void
    {
        $abstract = $this->getAlias($abstract);

        unset($this->instances[$abstract]);

        $this->forgetScopedInstance($abstract);
    }

    /**
     * Freeze the current set of binding keys as "boot-time".
     * {@see forgetRequestScopedInstances()}, which sweeps exactly this set.
     *
     * @return void
     */
    public function snapshotBootBindings(): void
    {
        if ($this->bootBindingsSnapshotted) {
            return;
        }

        $this->bootBindingKeys = array_fill_keys(array_keys($this->bindings), true);
        $this->bootBindingsSnapshotted = true;
    }

    /**
     * Forget the resolved instance of every singleton bound *after* boot
     * finished
     *
     * @return void
     */
    public function forgetRequestScopedInstances(): void
    {
        if (!$this->bootBindingsSnapshotted) {
            return;
        }

        foreach (array_keys($this->bindings) as $abstract) {
            if (!isset($this->bootBindingKeys[$abstract])) {
                unset($this->instances[$abstract]);
            }
        }
    }

    /**
     * Flush the container of all instances and bindings.
     *
     * @return void
     */
    public function flush(): void
    {
        try {
            $this->resetExecutionContexts();
        } finally {
            $this->bindings = [];
            $this->instances = [];
            $this->aliases = [];
            $this->resolving = [];
            $this->buildMetadata = [];
            $this->bootBindingKeys = [];
            $this->bootBindingsSnapshotted = false;
        }
    }

    /**
     * Get all bindings.
     *
     * @return array
     */
    public function getBindings(): array
    {
        return $this->bindings;
    }

    /**
     * Get all instances.
     *
     * @return array
     */
    public function getInstances(): array
    {
        return $this->instances;
    }

    /**
     * Get the container instance.
     *
     * @return self
     */
    public static function getInstance(): self
    {
        if (is_null(self::$instance)) {
            self::$instance = new static();
        }

        return self::$instance;
    }

    /**
     * Set the container instance
     *
     * @param self $instance
     * @return void
     */
    public static function setInstance(self $instance): void
    {
        self::$instance = $instance;
    }

    /**
     * Forget the container instance
     *
     * @return void
     */
    public static function forgetInstance(): void
    {
        self::$instance = null;
    }

    /**
     * Register an existing instance as shared in the container
     *
     * @param string $abstract
     * @param mixed $instance
     * @return void
     */
    public function share(string $abstract, mixed $instance): void
    {
        $this->instance($abstract, $instance);
    }

    /**
     * Extend a binding in the container
     *
     * @param string $abstract
     * @param callable $extender
     * @return void
     */
    public function extend(string $abstract, callable $extender): void
    {
        $abstract = $this->getAlias($abstract);

        if (!$this->has($abstract)) {
            throw new \RuntimeException("Cannot extend unbound abstract [{$abstract}]");
        }

        $previous = $this->bindings[$abstract] ?? ['concrete' => $abstract, 'singleton' => false];

        $this->bindings[$abstract] = [
            'concrete' => fn(Container $container, array $parameters = []) => $extender($container->resolveBinding($abstract, $previous, $parameters), $container),
            'singleton' => $previous['singleton'],
            'scope' => $previous['scope'] ?? ($previous['singleton'] ? self::SCOPE_SINGLETON : self::SCOPE_TRANSIENT),
        ];

        unset($this->instances[$abstract]);
        $this->forgetScopedInstance($abstract);
    }

    /**
     * Run a callback with some bindings temporarily replaced, then put every one
     * of them back exactly as it was, even when the callback throws
     *
     * @param array<string, mixed> $overrides
     * @param callable(self): mixed $callback
     * @return mixed
     */
    public function using(array $overrides, callable $callback): mixed
    {
        $saved = [];
        $canonical = [];

        foreach ($overrides as $abstract => $concrete) {
            $canonical[$this->getAlias($abstract)] = $concrete;
        }

        $overrides = $canonical;

        foreach (array_keys($overrides) as $abstract) {
            $saved[$abstract] = [
                'binding' => array_key_exists($abstract, $this->bindings) ? $this->bindings[$abstract] : null,
                'hasBinding' => array_key_exists($abstract, $this->bindings),
                'instance' => $this->instances[$abstract] ?? null,
                'hasInstance' => array_key_exists($abstract, $this->instances),
            ];
        }

        try {
            foreach ($overrides as $abstract => $concrete) {
                unset($this->instances[$abstract]);

                if ($concrete instanceof \Closure || (is_string($concrete) && class_exists($concrete))) {
                    $this->bind($abstract, $concrete, true);
                } else {
                    $this->instance($abstract, $concrete);
                }
            }

            return $callback($this);
        } finally {
            foreach ($saved as $abstract => $state) {
                unset($this->bindings[$abstract], $this->instances[$abstract]);

                if ($state['hasBinding']) {
                    $this->bindings[$abstract] = $state['binding'];
                }

                if ($state['hasInstance']) {
                    $this->instances[$abstract] = $state['instance'];
                }
            }
        }
    }

    /**
     * Alias a type to a different name
     *
     * @param string $abstract
     * @param string $alias
     * @return void
     */
    public function alias(string $abstract, string $alias): void
    {
        for ($node = $abstract; $node !== null; $node = $this->aliases[$node] ?? null) {
            if ($node === $alias) {
                throw new \LogicException("Aliasing [{$abstract}] to [{$alias}] would create a circular alias.");
            }
        }

        // The alias name must no longer resolve through a stale binding.
        unset($this->bindings[$alias], $this->instances[$alias]);

        $this->forgetScopedInstance($alias);

        $this->aliases[$alias] = $abstract;
    }

    /**
     * Remove every alias that points at the given abstract
     *
     * @param string $abstract
     * @return void
     */
    private function forgetAliasesOf(string $abstract): void
    {
        foreach ($this->aliases as $alias => $target) {
            if ($target === $abstract) {
                unset($this->aliases[$alias]);
                $this->forgetAliasesOf($alias);
            }
        }
    }

    /**
     * Resolve a name to its canonical abstract by following the alias chain.
     *
     * @param string $abstract
     * @return string
     */
    public function getAlias(string $abstract): string
    {
        while (isset($this->aliases[$abstract])) {
            $abstract = $this->aliases[$abstract];
        }

        return $abstract;
    }

    /**
     * Call the given callback with dependency injection
     *
     * @param callable $callback
     * @param array $parameters
     * @return mixed
     */
    public function call(callable $callback, array $parameters = []): mixed
    {
        if (!is_callable($callback)) {
            throw new \TypeError(sprintf(
                'Callback must be callable, %s given',
                is_object($callback) ? get_class($callback) : gettype($callback)
            ));
        }

        if (is_array($callback)) {
            $reflection = new \ReflectionMethod($callback[0], $callback[1]);
        } elseif (is_object($callback) && method_exists($callback, '__invoke')) {
            $reflection = new \ReflectionMethod($callback, '__invoke');
        } else {
            $reflection = new \ReflectionFunction($callback);
        }

        $dependencies = $this->resolveDependenciesWithAttributes(
            $reflection->getParameters(),
            $parameters,
            is_array($callback) ? $callback[0] : null
        );

        return call_user_func_array($callback, $dependencies);
    }

    /**
     * Resolve dependencies with attribute support
     *
     * @param array $parameters
     * @param array $primitives
     * @param object|string|null $context
     * @return array
     */
    protected function resolveDependenciesWithAttributes(array $parameters, array $primitives = [], $context = null): array
    {
        $dependencies = [];

        foreach ($parameters as $parameter) {
            $bindAttributes = $parameter->getAttributes(\Phaseolies\DI\Attributes\Bind::class);

            if (!empty($bindAttributes)) {
                $bindAttribute = $bindAttributes[0]->newInstance();
                $paramType = $parameter->getType();

                if (!$paramType || $paramType->isBuiltin()) {
                    throw new \RuntimeException(
                        "Parameter '\${$parameter->getName()}' must be class-typed when using #[Bind]"
                    );
                }

                $abstract = $paramType->getName();

                $bindAttribute->singleton
                    ? $this->singleton($abstract, $bindAttribute->concrete)
                    : $this->bind($abstract, $bindAttribute->concrete);

                $dependencies[] = $this->get($abstract);
                continue;
            }

            $contextClass = is_object($context) ? get_class($context) : (string) $context;

            $dependency = $this->resolveDependency($parameter, $primitives, $contextClass);
            $dependencies[] = $dependency;
        }

        return $dependencies;
    }

    /**
     * Check if a binding is a singleton
     *
     * @param string $abstract
     * @return bool
     */
    public function isSingleton(string $abstract): bool
    {
        $abstract = $this->getAlias($abstract);

        return isset($this->bindings[$abstract]) && $this->bindings[$abstract]['singleton'];
    }

    /**
     * Get all registered aliases
     *
     * @return array
     */
    public function getAliases(): array
    {
        return $this->aliases;
    }

    /**
     * Resolve all dependencies for a given class method
     *
     * @param string $class
     * @param string $method
     * @param array $parameters
     * @return array
     */
    public function resolveMethodDependencies(string $class, string $method, array $parameters = []): array
    {
        $reflection = new \ReflectionMethod($class, $method);

        return $this->resolveDependencies($reflection->getParameters(), $parameters, $class);
    }

    /**
     * Check if the container is currently resolving the given abstract
     *
     * @param string $abstract
     * @return bool
     */
    public function isResolving(string $abstract): bool
    {
        return isset($this->resolving[$this->getAlias($abstract)]);
    }

    /**
     * Register a service provider
     *
     * @param mixed $provider
     * @return void
     */
    public function register($provider): void
    {
        if (is_string($provider) && class_exists($provider)) {
            $provider = $this->make($provider);
        }

        if (method_exists($provider, 'register')) {
            $provider->register($this);
        }

        if (method_exists($provider, 'boot')) {
            $this->call([$provider, 'boot']);
        }
    }

    /**
     * Flush all container bindings and instances.
     *
     * @return void
     */
    public function reset(): void
    {
        $this->flush();
    }

    /**
     * Check if the given abstract has been resolved at least once
     *
     * @param string $abstract
     * @return bool
     */
    public function resolved(string $abstract): bool
    {
        return $this->hasInstance($abstract);
    }
}
