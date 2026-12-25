<?php

namespace Phaseolies\Database\Entity;

use Phaseolies\Support\Collection;
use Phaseolies\Support\Contracts\Encryptable;
use Phaseolies\Database\Entity\Query\InteractsWithModelQueryProcessing;
use Phaseolies\Database\Entity\Hooks\HookHandler;
use Phaseolies\Database\Entity\Casts\InteractsWithCasting;
use Phaseolies\Database\Temporal\InteractsWithTemporal;
use Phaseolies\Database\Entity\Watches\InteractsWithWatches;
use Phaseolies\Database\Entity\Computed\InteractsWithComputedProperties;
use Phaseolies\Database\Entity\SoftDeletes\InteractsWithSoftDeletes;
use Phaseolies\Database\Database;
use Phaseolies\Database\Contracts\Support\Jsonable;
use Phaseolies\Database\Entity\Attributes\Hook;
use Phaseolies\Database\Entity\Relations\BindTo;
use Phaseolies\Database\Entity\Relations\BindToMany;
use Phaseolies\Database\Entity\Relations\LinkMany;
use Phaseolies\Database\Entity\Relations\LinkOne;

/**
 * @phpstan-consistent-constructor
 * @property string $__branch Temporal history metadata.
 * @method static \Phaseolies\Database\Entity\Builder withoutHook()
 */
abstract class Model implements Jsonable, \ArrayAccess, \JsonSerializable, \Stringable
{
    use InteractsWithModelQueryProcessing, InteractsWithTemporal, InteractsWithCasting, InteractsWithWatches, InteractsWithComputedProperties, InteractsWithSoftDeletes;

    /**
     * The name of the database table associated with the model.
     *
     * @var string
     */
    protected $table;

    /**
     * The primary key for the model. Defaults to 'id'.
     *
     * @var string
     */
    protected $primaryKey = 'id';

    /**
     * The model's attributes (key-value pairs).
     *
     * @var array
     */
    protected $attributes = [];

    /**
     * Attributes that are allowed to be mass-assigned.
     *
     * @var array
     */
    protected $creatable = [];

    /**
     * Attributes that should not be exposed when serializing the model.
     *
     * @var array
     */
    protected $unexposable = [];

    /**
     * The number of items to show per page for pagination.
     *
     * @var int
     */
    protected $pageSize = 15;

    /**
     * Indicates whether the model should maintain timestamps
     *
     * @var bool
     */
    protected $timeStamps = true;

    /**
     * Holds the loaded relationships
     *
     * @var array
     */
    protected $relations = [];

    /**
     * The last relation type that was set
     *
     * @var string
     */
    protected $lastRelationType;

    /**
     * The last related model that was set
     *
     * @var string
     */
    protected $lastRelatedModel;

    /**
     * The last foreign key that was set
     *
     * @var string
     */
    protected $lastForeignKey;

    /**
     * The last local key that was set
     *
     * @var string
     */
    protected $lastLocalKey;

    /**
     * The last related key that was set (for many-to-many)
     *
     * @var string
     */
    protected $lastRelatedKey;

    /**
     * The last pivot table that was set (for many-to-many)
     *
     * @var string
     */
    protected $lastPivotTable;

    /**
     * Array of registered hooks for the model
     *
     * @var array
     */
    protected $hooks = [];

    /**
     * Stores the original attribute values before any modifications
     *
     * @var array
     */
    protected $originalAttributes = [];

    /**
     * The database connection name for the model.
     *
     * @var string|null
     */
    protected $connection = null;

    /**
     * Cache of scanned #[Hook] attribute metadata, keyed by class name
     *
     * @var array<string, list<array{event: string, method: string, when: string|null}>>
     */
    private static array $hookAttributeCache = [];

    /**
     * Cache of actual table columns keyed by connection/table.
     *
     * @var array<string, array<int, string>>
     */
    private static array $tableColumnCache = [];

    /**
     * Model constructor.
     *
     * @param array $attributes Initial attributes to populate the model.
     */
    public function __construct(array $attributes = [])
    {
        static $bootInit = [];
        static $bootComplete = [];

        $class = static::class;

        $this->detachCastProperties();

        if (!isset($bootInit[$class])) {
            $this->registerHooks();
            HookHandler::execute('booting', $this);
            $bootInit[$class] = true;
        }

        foreach ($attributes as $key => $value) {
            $this->setAttribute($key, $value);
        }

        $this->originalAttributes = $this->attributes;
        $this->originalAttributes[$this->primaryKey] = null;

        if (!isset($this->table)) {
            $this->table = $this->getTable();
        }

        if (!isset($bootComplete[$class])) {
            HookHandler::execute('booted', $this);
            $bootComplete[$class] = true;
        }
    }

    /**
     * Register hooks defined in the model
     *
     * @return void
     */
    protected function registerHooks(): void
    {
        if (!empty($this->hooks)) {
            HookHandler::register(static::class, $this->hooks);
        }

        $this->registerAttributeHooks();
        $this->registerTemporalHooks();
        $this->registerWatchesAttributes();
    }

    /**
     * Register hooks defined in the model
     *
     * @return void
     */
    private function registerAttributeHooks(): void
    {
        $class = static::class;

        if (!array_key_exists($class, self::$hookAttributeCache)) {
            self::$hookAttributeCache[$class] = self::scanHookAttributes($class);
        }

        if (empty(self::$hookAttributeCache[$class])) {
            return;
        }

        foreach (self::$hookAttributeCache[$class] as $entry) {
            $methodName = $entry['method'];
            $whenValue  = $entry['when'];

            $condition = $whenValue === null
                ? true
                : static function (Model $model) use ($whenValue): bool {
                    if (!method_exists($model, $whenValue)) {
                        throw new \RuntimeException(
                            "Hook condition method '{$whenValue}' does not exist on "
                                . get_class($model)
                        );
                    }

                    $result = $model->$whenValue();

                    if (!is_bool($result)) {
                        throw new \RuntimeException(
                            "Hook condition method '{$whenValue}' must return bool, got "
                                . gettype($result)
                        );
                    }

                    return $result;
                };

            $handler = static function (Model $model) use ($methodName): void {
                $model->$methodName();
            };

            HookHandler::register($class, [
                $entry['event'] => [
                    'handler' => $handler,
                    'when'    => $condition,
                ],
            ]);
        }
    }

    /**
     * Run reflection ONCE and return plain scalar metadata for all
     * #[Hook]-annotated methods on the given class.
     *
     * @param  string $class
     * @return list<array{event: string, method: string, when: string|null}>
     */
    private static function scanHookAttributes(string $class): array
    {
        $found      = [];
        $reflection = new \ReflectionClass($class);

        foreach (
            $reflection->getMethods(\ReflectionMethod::IS_PUBLIC | \ReflectionMethod::IS_PROTECTED)
            as $method
        ) {
            $hookAttributes = $method->getAttributes(Hook::class);

            if (empty($hookAttributes)) {
                continue;
            }

            foreach ($hookAttributes as $hookAttribute) {
                $hook    = $hookAttribute->newInstance();
                $found[] = [
                    'event'  => $hook->event,
                    'method' => $method->getName(),
                    'when'   => $hook->when,
                ];
            }
        }

        return $found;
    }

    /**
     * Reset the cache of scanned #[Hook] attribute metadata
     *
     * @param string|null $class
     */
    public static function resetAttributeHookCache(?string $class = null): void
    {
        if ($class !== null) {
            unset(self::$hookAttributeCache[$class]);
        } else {
            self::$hookAttributeCache = [];
        }
    }

    /**
     * Execute before hooks
     *
     * @param string $event
     * @return bool
     */
    protected function fireBeforeHooks(string $event): bool
    {
        HookHandler::execute('before_' . $event, $this);

        return true;
    }

    /**
     * Execute after hooks
     *
     * @param string $event
     * @return void
     */
    protected function fireAfterHooks(string $event): void
    {
        HookHandler::execute('after_' . $event, $this);
    }

    /**
     * Sets the original attribute values for the model
     *
     * @param array $attributes
     * @return void
     */
    public function setOriginalAttributes(array $attributes): void
    {
        $this->originalAttributes = $attributes;
    }

    /**
     * Gets all original attribute values
     *
     * @return array
     */
    public function getOriginalAttributes(): array
    {
        return $this->originalAttributes;
    }

    /**
     * Gets a single original attribute value
     *
     * @param string $key
     * @param mixed $default
     * @return mixed
     */
    public function getOriginal(string $key, $default = null)
    {
        return $this->originalAttributes[$key] ?? $default;
    }

    /**
     * Get all model attributes
     *
     * @return array
     */
    public function getAttributes(): array
    {
        return $this->attributes;
    }

    /**
     * Get the route key name
     *
     * @return string
     */
    public function getRouteKeyName(): string
    {
        return $this->primaryKey;
    }

    /**
     * Get the model primary key
     *
     * @return string
     */
    public function getPrimaryKey(): string
    {
        return $this->primaryKey;
    }

    /**
     * Check the attribute is dirty or not
     *
     * @param string $key
     * @return bool
     */
    public function isDirtyAttr(string $key): bool
    {
        return array_key_exists($key, $this->getDirtyAttributes());
    }

    /**
     * Dynamically sets the table name for the model.
     *
     * @param string $table
     * @return void
     */
    public function setTable(string $table)
    {
        $this->table = $table;
    }

    /**
     * Infers the table name from the class name.
     *
     * @return string
     */
    public function getTable()
    {
        if (isset($this->table)) {
            return strtolower($this->table);
        };

        $className = get_class($this);
        $className = substr($className, strrpos($className, '\\') + 1);

        return strtolower($className);
    }

    /**
     * Get the database connection for the model.
     *
     * @return \PDO
     */
    public function getConnection(): \PDO
    {
        return Database::getPdoInstance($this->connection);
    }

    /**
     * Get the connection name for the model.
     *
     * @return string|null
     */
    public function getConnectionName(): ?string
    {
        return $this->connection;
    }

    /**
     * Remove dirty attributes that are not backed by actual table columns
     *
     * @param array<string, mixed> $dirty
     * @return void
     */
    public function pruneNonColumnDirtyAttributes(array $dirty): void
    {
        if (empty($dirty)) {
            return;
        }

        $columns = $this->getTableColumnsForPersistence();
        if (empty($columns)) {
            return;
        }

        foreach (array_keys($dirty) as $key) {
            if (!in_array($key, $columns, true)) {
                unset($this->attributes[$key], $this->originalAttributes[$key]);
            }
        }
    }

    /**
     * Remove attributes that are not backed by actual table columns.
     *
     * @param array<string, mixed>|null $attributes
     * @return void
     */
    public function pruneNonColumnAttributes(?array $attributes = null): void
    {
        $attributes ??= $this->attributes;

        if (empty($attributes)) {
            return;
        }

        $columns = $this->getTableColumnsForPersistence();
        if (empty($columns)) {
            return;
        }

        foreach (array_keys($attributes) as $key) {
            if (!in_array($key, $columns, true)) {
                unset($this->attributes[$key], $this->originalAttributes[$key]);
            }
        }
    }

    /**
     * Get the given attributes that are backed by actual table columns
     *
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    public function onlyColumnAttributes(array $attributes): array
    {
        $columns = $this->getTableColumnsForPersistence();

        return empty($columns) ? $attributes : array_intersect_key($attributes, array_flip($columns));
    }

    /**
     * Get the persisted table columns for this model.
     *
     * @return array<int, string>
     */
    protected function getTableColumnsForPersistence(): array
    {
        $pdo = $this->getConnection();
        $cacheKey = spl_object_id($pdo) . '|' . $this->getTable();

        if (!array_key_exists($cacheKey, self::$tableColumnCache)) {
            try {
                self::$tableColumnCache[$cacheKey] = (new Database($this->connection))
                    ->getTableColumns($this->getTable());
            } catch (\Throwable) {
                self::$tableColumnCache[$cacheKey] = [];
            }
        }

        return self::$tableColumnCache[$cacheKey];
    }

    /**
     * Whether the model's table has a column
     *
     * @internal
     * @param string $column
     * @return bool
     */
    public function hasTableColumn(string $column): bool
    {
        return in_array($column, $this->getTableColumnsForPersistence(), true);
    }

    /**
     * Reset cached table-column metadata.
     *
     * @param string|null $cacheKey
     * @return void
     */
    public static function resetTableColumnCache(?string $cacheKey = null): void
    {
        if ($cacheKey !== null) {
            unset(self::$tableColumnCache[$cacheKey]);
        } else {
            self::$tableColumnCache = [];
        }
    }

    /**
     * Set the connection name for the model.
     *
     * @param string|null $connection
     * @return void
     */
    public function setConnectionName(?string $connection): void
    {
        $this->connection = $connection;
    }

    /**
     * Begin querying the model on a given connection.
     *
     * @param string|null $connection
     * @return Builder
     */
    public static function connection(?string $connection = null): Builder
    {
        $instance = new static();

        $instance->connection = $connection;

        return $instance->newQuery();
    }

    /**
     * Get a new query builder for the model's table.
     *
     * @return Builder
     */
    public function newQuery(): Builder
    {
        return new Builder(
            pdo: $this->getConnection(),
            table: $this->getTable(),
            modelClass: static::class,
            rowPerPage: $this->pageSize,
            connectionName: $this->connection
        );
    }

    /**
     * Mass-assign attributes to the model.
     *
     *
     * @param array $attributes
     * @return void
     */
    public function fill(array $attributes): void
    {
        foreach ($attributes as $key => $value) {
            if ((string) $key === $this->primaryKey && !$this->isCreatable($this->primaryKey)) {
                continue;
            }

            $this->setAttribute($key, $value);
        }
    }

    /**
     * Set a single attribute value on the model.
     *
     * @param string $key
     * @param mixed $value
     * @return void
     */
    public function setAttribute($key, $value): void
    {
        $value = $this->sanitize($value);
        $value = $this->castForSet($key, $value);

        if (!array_key_exists($key, $this->originalAttributes)) {
            $this->originalAttributes[$key] = $this->attributes[$key] ?? null;
        }

        $this->attributes[$key] = $value;
    }

    /**
     * Set an attribute that was read from the database, so that it does not count as a change
     *
     * @internal
     * @param string $key
     * @param mixed $value
     * @return void
     */
    public function setLoadedAttribute(string $key, mixed $value): void
    {
        $this->attributes[$key] = $value;
        $this->originalAttributes[$key] = $value;
    }

    /**
     * The sanitize method should be used for data normalization
     * Override this method to implement custom normalization logic.
     *
     * @param mixed $value
     * @return mixed
     */
    protected function sanitize($value)
    {
        if (is_string($value)) {
            $value = trim($value);
        }

        return $value;
    }

    /**
     * Magic setter for assigning values to model attributes.
     *
     * @param string $name
     * @param mixed $value
     */
    public function __set($name, $value)
    {
        $this->setAttribute($name, $this->sanitize($value));
    }

    /**
     * Get the primary key for the model.
     *
     * @return string
     */
    public function getKeyName(): string
    {
        return $this->primaryKey;
    }

    /**
     * Get the value of the model's primary key.
     *
     * @return string|null
     */
    public function getKey(): ?string
    {
        return $this->{$this->getKeyName()};
    }

    /**
     * Returns an array of attributes that are not marked as unexposable.
     *
     * @return array
     */
    public function makeVisible(): array
    {
        $visibleAttributes = [];

        foreach ($this->attributes as $key => $value) {
            if (!in_array($key, $this->unexposable)) {
                $visibleAttributes[$key] = $this->castForGet($key, $value);
            }
        }

        $computed = $this->getComputedAttributes();

        if (!empty($computed)) {
            foreach ($computed as $key => $value) {
                $visibleAttributes[$key] = $value;
            }
        }

        return $visibleAttributes;
    }

    /**
     * Get the data except unexposed attributes
     *
     * @param array $attributes
     * @return self
     */
    public function makeHidden(array $attributes): self
    {
        $this->unexposable = array_merge($this->unexposable, $attributes);

        return $this;
    }

    /**
     * Number of JSON serializations in progress (nested relations included).
     *
     * @var int
     */
    private static int $jsonSerializationDepth = 0;

    /**
     * Serializes the model to an array for JSON representation.
     *
     * @return array
     */
    public function jsonSerialize(): array
    {
        return self::serializingJson(fn() => $this->toArray());
    }

    /**
     * Run a callback that produces JSON, so loaded relations use their own jsonSerialize()
     *
     * This also covers a jsonSerialize() override that calls toArray() itself.
     *
     * @param callable $callback
     * @return mixed
     */
    public static function serializingJson(callable $callback): mixed
    {
        self::$jsonSerializationDepth++;

        try {
            return $callback();
        } finally {
            self::$jsonSerializationDepth--;
        }
    }

    /**
     * Serialize a related model for toArray(): through jsonSerialize() while producing JSON.
     *
     * @param Model $model
     * @return array
     */
    protected function serializeRelatedModel(Model $model): array
    {
        return self::$jsonSerializationDepth > 0 ? $model->jsonSerialize() : $model->toArray();
    }

    /**
     * Converts the model to a JSON string.
     *
     * @return string
     */
    public function __toString(): string
    {
        return $this->toJson();
    }

    /**
     * Checks if an attribute exists
     *
     * @param mixed $offset
     * @return bool
     */
    public function offsetExists($offset): bool
    {
        return isset($this->attributes[$offset]);
    }

    /**
     * Retrieves an attribute value
     *
     * @param mixed $offset
     * @return mixed
     */
    public function offsetGet($offset): mixed
    {
        return $this->attributes[$offset] ?? null;
    }

    /**
     * Sets an attribute value
     *
     * @param mixed $offset
     * @param mixed $value
     */
    public function offsetSet($offset, $value): void
    {
        $this->setAttribute($offset, $value);
    }

    /**
     * Unsets an attribute
     *
     * @param mixed $offset
     */
    public function offsetUnset($offset): void
    {
        unset($this->attributes[$offset]);
    }

    /**
     * Delete the model from the database.
     *
     * A #[SoftDeletes] model is soft-deleted; use forceDelete() to remove the row.
     *
     * @return bool
     */
    public function delete(): bool
    {
        if (!isset($this->attributes[$this->primaryKey])) {
            $this->hooksSuppressed = false;

            return false;
        }

        try {
            if (! $this->hooksSuppressed && $this->fireBeforeHooks('deleted') === false) {
                return false;
            }

            if ($this->usesSoftDeletes() && !$this->forceDeleting) {
                $result = $this->performSoftDelete();
            } else {
                $query = $this->newQuery()
                    ->withoutSoftDeleteScope()
                    ->where($this->primaryKey, $this->getStoredKey());

                $result = $this->usesSoftDeletes() ? $query->forceDelete() : $query->delete();
            }

            if ($result && ! $this->hooksSuppressed) {
                $this->fireAfterHooks('deleted');
            }

            return $result;
        } finally {
            $this->hooksSuppressed = false;
        }
    }

    /**
     * Get the last related key
     *
     * @return string
     */
    public function getLastRelatedKey(): ?string
    {
        return $this->lastRelatedKey;
    }

    /**
     * Get the last pivot table
     *
     * @return string
     */
    public function getLastPivotTable(): ?string
    {
        return $this->lastPivotTable;
    }

    /**
     * Define a one-to-one relationship
     *
     * @param string $related
     * @param string|null $foreignKey
     * @param string|null $localKey
     * @return LinkOne
     */
    public function linkOne(string $related, ?string $foreignKey = null, ?string $localKey = null): LinkOne
    {
        $foreignKey ??= $this->defaultForeignKey();
        $localKey ??= $this->getKeyName();

        $this->rememberRelation('linkOne', $related, $foreignKey, $localKey);

        $query = $this->newRelationBuilder(LinkOne::class, $related);
        $this->constrainRelation($query, $foreignKey, $this->$localKey);
        $query->setRelationParent($this, $foreignKey, $localKey);

        return $query;
    }

    /**
     * Define the inverse of a one-to-one or one-to-many relationship
     *
     * @param string $related
     * @param string|null $foreignKey
     * @param string|null $localKey
     * @return BindTo
     */
    public function bindTo(string $related, ?string $foreignKey = null, ?string $localKey = null): BindTo
    {
        $relatedInstance = app($related);

        $foreignKey ??= $relatedInstance->getKeyName();
        $localKey ??= self::snakeCase(class_basename($related)) . '_' . $relatedInstance->getKeyName();

        $this->rememberRelation('bindTo', $related, $foreignKey, $localKey);

        $query = $this->newRelationBuilder(BindTo::class, $related);
        $this->constrainRelation($query, $foreignKey, $this->$localKey);
        $query->setRelationChild($this, $localKey, $foreignKey);

        return $query;
    }

    /**
     * Define a one-to-many relationship
     *
     * @param string $related
     * @param string|null $foreignKey
     * @param string|null $localKey
     * @return LinkMany
     */
    public function linkMany(string $related, ?string $foreignKey = null, ?string $localKey = null): LinkMany
    {
        $foreignKey ??= $this->defaultForeignKey();
        $localKey ??= $this->getKeyName();

        $this->rememberRelation('linkMany', $related, $foreignKey, $localKey);

        $query = $this->newRelationBuilder(LinkMany::class, $related);
        $this->constrainRelation($query, $foreignKey, $this->$localKey);
        $query->setRelationParent($this, $foreignKey, $localKey);

        return $query;
    }

    /**
     * Define a many-to-many relationship
     *
     * @param string $related
     * @param string|null $foreignKey
     * @param string|null $relatedKey
     * @param string|null $pivotTable
     * @return BindToMany
     */
    public function bindToMany(
        string $related,
        ?string $foreignKey = null,
        ?string $relatedKey = null,
        ?string $pivotTable = null
    ): BindToMany {
        $relatedModel = app($related);

        $thisName = self::snakeCase(class_basename(static::class));
        $relatedName = self::snakeCase(class_basename($related));

        $foreignKey ??= $this->defaultForeignKey();
        $relatedKey ??= $relatedName . '_' . $relatedModel->getKeyName();
        if ($pivotTable === null) {
            $names = [$thisName, $relatedName];
            sort($names);
            $pivotTable = implode('_', $names);
        }

        $this->lastRelationType = 'bindToMany';
        $this->lastRelatedModel = $related;
        $this->lastForeignKey = $foreignKey;
        $this->lastRelatedKey = $relatedKey;
        $this->lastPivotTable = $pivotTable;

        $query = $this->newRelationBuilder(BindToMany::class, $related);

        $query->setRelationInfo([
            'type' => 'bindToMany',
            'foreignKey' => $foreignKey,
            'relatedKey' => $relatedKey,
            'pivotTable' => $pivotTable,
            'parentKey' => $this->getKey()
        ]);

        $query->constrainToPivot($pivotTable, $foreignKey, $relatedKey, $relatedModel->getKeyName(), $this->getKey());

        return $query;
    }

    /**
     * Limit a relation query to the rows that point at this model
     *
     * @param Builder $query
     * @param string $foreignKey
     * @param mixed $value
     * @return void
     */
    private function constrainRelation(Builder $query, string $foreignKey, mixed $value): void
    {
        $query->constrainToColumn($foreignKey, $value);
    }

    /**
     * Remember the relationship that was just defined, for eager loading
     *
     * @param string $type
     * @param string $related
     * @param string $foreignKey
     * @param string $localKey
     * @return void
     */
    private function rememberRelation(string $type, string $related, string $foreignKey, string $localKey): void
    {
        $this->lastRelationType = $type;
        $this->lastRelatedModel = $related;
        $this->lastForeignKey = $foreignKey;
        $this->lastLocalKey = $localKey;
    }

    /**
     * The conventional foreign key that points at this model, for example user_id
     *
     * @return string
     */
    private function defaultForeignKey(): string
    {
        return self::snakeCase(class_basename(static::class)) . '_' . $this->getKeyName();
    }

    /**
     * Create a query on the related model that has the given relationship type
     *
     * @template T of Builder
     * @param class-string<T> $builder
     * @param string $related
     * @return T
     */
    private function newRelationBuilder(string $builder, string $related): Builder
    {
        $relatedInstance = app($related);
        $connection = $this->relatedConnection($relatedInstance);

        $relation = new $builder(
            Database::getPdoInstance($connection),
            $relatedInstance->getTable(),
            $related,
            $relatedInstance->pageSize,
            $connection
        );

        $source = $related::query($connection);

        foreach (self::builderProperties() as $property) {
            if ($property->isInitialized($source)) {
                $property->setValue($relation, $property->getValue($source));
            }
        }

        return $relation;
    }

    /**
     * Get the connection to read a related model on.
     *
     * @param Model $related
     * @return string|null
     */
    private function relatedConnection(Model $related): ?string
    {
        $declared = (new \ReflectionProperty($this, 'connection'))->getDefaultValue();

        return $related->connection === $declared ? $this->connection : $related->connection;
    }

    /**
     * The instance properties of the query builder, read once
     *
     * @return array<int, \ReflectionProperty>
     */
    private static function builderProperties(): array
    {
        static $properties = null;

        return $properties ??= array_values(array_filter(
            (new \ReflectionClass(Builder::class))->getProperties(),
            fn (\ReflectionProperty $property) => !$property->isStatic()
        ));
    }

    /**
     * Convert a string to snake_case.
     *
     * @param string $value
     * @return string
     */
    private static function snakeCase(string $value): string
    {
        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $value));
    }

    /**
     * Whether an attribute is listed in the model's $creatable whitelist
     *
     * @param string $attribute
     * @return bool
     */
    public function isCreatable(string $attribute): bool
    {
        return in_array($attribute, $this->creatable, true);
    }

    /**
     * Get the last relation type
     *
     * @return string
     */
    public function getLastRelationType(): string
    {
        return $this->lastRelationType;
    }

    /**
     * Get the last related model
     *
     * @return string
     */
    public function getLastRelatedModel(): string
    {
        return $this->lastRelatedModel;
    }

    /**
     * Get the last foreign key
     *
     * @return string
     */
    public function getLastForeignKey(): string
    {
        return $this->lastForeignKey;
    }

    /**
     * Get the parent key value for relationships
     *
     * @return string
     */
    public function getParentKey(): string
    {
        return $this->{$this->getLastLocalKey()};
    }

    /**
     * Get the local key for relationships
     *
     * @return string
     */
    public function getLastLocalKey(): string
    {
        return $this->lastLocalKey ?? $this->primaryKey;
    }

    /**
     * Set a relationship value
     *
     * @param string $relation
     * @param mixed $value
     */
    public function setRelation(string $relation, $value): self
    {
        $this->relations[$relation] = $value;

        return $this;
    }

    /**
     * Get a relationship value
     *
     * @param string $relation
     * @return mixed
     */
    public function getRelation(string $relation)
    {
        return $this->relations[$relation] ?? null;
    }

    /**
     * Forget a loaded relationship so it will be queried again on next access.
     *
     * @param string $relation
     * @return $this
     */
    public function forget(string $relation): self
    {
        unset($this->relations[$relation]);

        return $this;
    }

    /**
     * Reload a relationship from the database.
     *
     * @param string $relation
     * @return mixed
     */
    public function reload(string $relation)
    {
        $this->forget($relation);

        return $this->{$relation};
    }

    /**
     * Restore cast property routing after unserialize()
     *
     * @return void
     */
    public function __wakeup(): void
    {
        $this->detachCastProperties();
    }

    /**
     * Magic getter for accessing model attributes and relationships
     *
     * @param string $name
     * @return mixed
     */
    public function __get($name)
    {
        if (array_key_exists($name, $this->attributes)) {
            return $this->castForGet($name, $this->attributes[$name]);
        }

        if (array_key_exists($name, $this->relations)) {
            return $this->relations[$name];
        }

        if ($this->isComputed($name)) {
            return $this->resolveComputed($name);
        }

        if (method_exists($this, $name) && (new \ReflectionMethod($this, $name))->class !== self::class) {
            $relation = $this->$name();

            if ($relation instanceof Builder) {
                $relationType = $this->getLastRelationType();

                switch ($relationType) {
                    case 'linkOne':
                        $result = $relation->first();
                        $this->setRelation($name, $result);
                        return $result;

                    case 'bindTo':
                        $result = $relation->first();
                        $this->setRelation($name, $result);
                        return $result;

                    case 'linkMany':
                        $results = $relation->get();
                        $this->setRelation($name, $results);
                        return $results;

                    case 'bindToMany':
                        $this->newQuery()->embed($name)->loadOnto([$this]);

                        return $this->relations[$name];
                }
            }

            return $relation;
        }

        return null;
    }

    /**
     * Whether an attribute, relation or computed property holds a value
     *
     * @param string $name
     * @return bool
     */
    public function __isset($name): bool
    {
        return $this->__get($name) !== null;
    }

    /**
     * Remove an attribute or a loaded relation from the model
     *
     * @param string $name
     * @return void
     */
    public function __unset($name): void
    {
        unset($this->attributes[$name], $this->relations[$name]);
    }

    /**
     * Determine if the given relation is loaded.
     *
     * @param string $key
     * @return bool
     */
    public function relationLoaded(string $key): bool
    {
        return array_key_exists($key, $this->relations);
    }

    /**
     * Get all the loaded relations for the instance.
     *
     * @return array
     */
    public function getRelations(): array
    {
        return $this->relations;
    }

    /**
     * Set the entire relations array on the model.
     *
     * @param array $relations
     * @return $this
     */
    public function setRelations(array $relations): self
    {
        $this->relations = $relations;

        return $this;
    }

    /**
     * Get a specified relationship.
     *
     * @param string $relation
     * @return mixed
     */
    public function getRelationValue(string $relation)
    {
        return $this->getRelation($relation);
    }

    /**
     * Check is the model usage timestamps
     *
     * @return bool
     */
    public function usesTimestamps(): bool
    {
        return $this->timeStamps;
    }

    /**
     * Convert collection to array
     *
     * @return array
     */
    public function toArray(): array
    {
        $attributes = $this->makeVisible();

        foreach ($this->relations as $key => $relation) {
            if ($relation === null) {
                $attributes[$key] = null;
            } elseif ($relation instanceof Model) {
                $attributes[$key] = $this->serializeRelatedModel($relation);
            } elseif ($relation instanceof Collection) {
                $attributes[$key] = $relation->map(function ($item) {
                    $result = $item instanceof Model ? $this->serializeRelatedModel($item) : (array)$item;
                    if (!$item instanceof Model && isset($item->pivot)) {
                        $result['pivot'] = (array)$item->pivot;
                    }
                    return $result;
                })->all();
            } else {
                $attributes[$key] = $relation;
            }
        }

        return $attributes;
    }

    /**
     * Increment a column's value for this model
     *
     * @param string $column
     * @param int $amount
     * @param array $extra
     * @return int
     */
    public function increment(string $column, int $amount = 1, array $extra = []): int
    {
        $result = $this->newQuery()
            ->withoutSoftDeleteScope()
            ->where($this->getKeyName(), '=', $this->getStoredKey())
            ->increment($column, $amount, $extra);

        // Refresh model attributes if update was successful
        if ($result > 0) {
            $this->$column += $amount;
            foreach ($extra as $key => $value) {
                $this->$key = $value;
            }

            foreach ([$column, ...array_keys($extra)] as $written) {
                $this->originalAttributes[$written] = $this->attributes[$written];
            }
        }

        return $result;
    }

    /**
     * Decrement a column's value for this model
     *
     * @param string $column
     * @param int $amount
     * @param array $extra
     * @return int
     */
    public function decrement(string $column, int $amount = 1, array $extra = []): int
    {
        $result = $this->newQuery()
            ->withoutSoftDeleteScope()
            ->where($this->getKeyName(), '=', $this->getStoredKey())
            ->decrement($column, $amount, $extra);

        // Refresh model attributes if update was successful
        if ($result > 0) {
            $this->$column -= $amount;
            foreach ($extra as $key => $value) {
                $this->$key = $value;
            }

            foreach ([$column, ...array_keys($extra)] as $written) {
                $this->originalAttributes[$written] = $this->attributes[$written];
            }
        }

        return $result;
    }

    /**
     * Handle dynamic method calls into the model.
     *
     * @param string $method
     * @param array $parameters
     * @return mixed
     */
    public function __call($method, $parameters)
    {
        if ($method === 'load') {
            $this->newQuery()->load(...$parameters)->loadOnto([$this]);

            return $this;
        }

        if ($method === 'fresh') {
            return $this->newQuery()
                ->withoutSoftDeleteScope()
                ->where($this->getKeyName(), '=', $this->getStoredKey())
                ->fresh(...$parameters);
        }

        // withoutHook() skips hooks for the next write on this instance only
        // and returns the instance, so $model->withoutHook()->save() is safe.
        if ($method === 'withoutHook') {
            $this->hooksSuppressed = true;

            return $this;
        }

        return static::query($this->connection)->$method(...$parameters);
    }

    /**
     * Create a copy of the model instance without the primary key
     *
     * @param array|null $except
     * @return static
     */
    public function fork(?array $except = null): static
    {
        $defaults = [$this->primaryKey];

        $except = array_merge($defaults, (array) $except);

        $attributes = array_diff_key($this->storedAttributes(), array_flip($except));

        $replica = new static();
        $replica->fill($attributes);

        foreach ($this->relations as $key => $relation) {
            $replica->setRelation($key, $relation);
        }

        $replica->originalAttributes = array_diff_key($this->originalAttributes, array_flip($except));
        $replica->originalAttributes[$this->primaryKey] = null;

        return $replica;
    }

    /**
     * Get the attributes with the unchanged encrypted ones as the database stores them
     *
     * @return array
     */
    public function storedAttributes(): array
    {
        if (!$this instanceof Encryptable) {
            return $this->attributes;
        }

        $columns = array_values(array_diff(
            array_intersect($this->getEncryptedProperties(), array_keys($this->attributes)),
            array_keys($this->getDirtyAttributes())
        ));
        $key = $this->getKey();

        if ($columns === [] || $key === null) {
            return $this->attributes;
        }

        $stored = $this->newQuery()
            ->withoutSoftDeleteScope()
            ->withoutEncryption()
            ->select($columns)
            ->where($this->primaryKey, $key)
            ->first();

        return $stored === null
            ? $this->attributes
            : array_replace($this->attributes, array_intersect_key($stored->getAttributes(), array_flip($columns)));
    }
}
