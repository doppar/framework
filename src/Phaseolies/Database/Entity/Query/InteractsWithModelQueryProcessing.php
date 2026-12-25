<?php

namespace Phaseolies\Database\Entity\Query;

use Phaseolies\Support\Collection;
use Phaseolies\Database\Entity\Model;
use Phaseolies\Database\Entity\Builder;
use Phaseolies\Database\Database;

trait InteractsWithModelQueryProcessing
{
    /**
     * Whether hooks are skipped for the next write on this instance.
     *
     * @var bool
     */
    protected bool $hooksSuppressed = false;

    /**
     * Creates and returns a new query builder instance for the model.
     *
     * @param $connection = 'mysql'
     * @return \Phaseolies\Database\Entity\Builder
     */
    public static function query(?string $connection = null): Builder
    {
        $model = new static();

        $connection = $connection ?? $model->connection;

        return new Builder(
            Database::getPdoInstance($connection),
            $model->getTable(),
            static::class,
            $model->pageSize,
            $connection
        );
    }

    /**
     * Retrieves all records from the model's table.
     *
     * @return Collection
     */
    public static function all(): Collection
    {
        return static::query()->get();
    }

    /**
     * Alias for the `all` method. Retrieves all records from the model's table.
     *
     * @return Collection
     */
    public static function get(): Collection
    {
        return static::all();
    }

    /**
     * Finds a model record by its primary key.
     *
     * @param string|array $primaryKey
     * @return mixed
     */
    public static function find(string|int|array $primaryKey)
    {
        $query = static::query();

        $key = (new static())->getKeyName();

        if (is_array($primaryKey)) {
            $models = $query->whereIn($key, $primaryKey)->get();
            foreach ($models as $model) {
                $model->originalAttributes = $model->attributes;
            }
            return $models;
        }

        $model = $query->where($key, $primaryKey)->first();
        if ($model) {
            $model->originalAttributes = $model->attributes;
        }

        return $model;
    }

    /**
     * Returns the total number of records in the model's table.
     *
     * @return int
     */
    public static function count(): int
    {
        return static::query()->count();
    }

    /**
     * Pluck an array of values from a single column.
     *
     * @param string $value
     * @param string|null $key
     * @return Collection
     */
    public function pluck(string $value, ?string $key = null): Collection
    {
        $results = [];

        foreach ($this->get() as $item) {
            $itemValue = $item->{$value} ?? null;

            if (is_null($key)) {
                $results[] = $itemValue;
            } else {
                $itemKey = $item->{$key} ?? null;
                if (!is_null($itemKey)) {
                    $results[$itemKey] = $itemValue;
                } else {
                    $results[] = $itemValue;
                }
            }
        }

        return new Collection($this->modelClass, $results);
    }

    /**
     * Converts the model's attributes to a JSON string.
     *
     * @param int $options
     * @return string
     * @throws \Exception
     */
    public function toJson($options = 0): string
    {
        try {
            $json = json_encode($this->toArray(), $options | JSON_THROW_ON_ERROR);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }

        return $json;
    }

    /**
     * Save the model to the database.
     *
     * @return bool
     */
    public function save(): bool
    {
        $dateTime = now();

        try {
            $storedKey = $this->originalAttributes[$this->primaryKey] ?? null;

            if ($storedKey !== null) {
                $this->assertCreatableIsDefined();
                $this->discardUncreatableKey();

                if (! $this->hooksSuppressed && $this->fireBeforeHooks('updated') === false) {
                    return false;
                }

                $dirtyAttributes = $this->getDirtyAttributes();
                $this->pruneNonColumnDirtyAttributes($dirtyAttributes);
                $dirtyAttributes = $this->getDirtyAttributes();
                if (!empty($this->creatable)) {
                    $dirtyAttributes = array_intersect_key($dirtyAttributes, array_flip($this->creatable));
                }

                if (empty($dirtyAttributes)) {
                    return true;
                }

                if ($this->timeStamps) {
                    $dirtyAttributes['updated_at'] = $dateTime;
                }

                $response = $this->newQuery()
                    ->withoutSoftDeleteScope()
                    ->where($this->primaryKey, $storedKey)
                    ->update($dirtyAttributes);

                if ($response) {
                    $this->pruneNonColumnDirtyAttributes($this->getDirtyAttributes());
                    $this->rememberTimestamps($dirtyAttributes);

                    if (! $this->hooksSuppressed) {
                        $this->fireAfterHooks('updated');
                        $this->firePropertyWatches($dirtyAttributes);
                    }

                    // Sync even when hooks are suppressed, otherwise the model
                    // stays dirty for a change that is already persisted.
                    $this->originalAttributes = $this->attributes;
                }

                return $response;
            }

            $givenKey = $this->attributes[$this->primaryKey] ?? null;

            if ($givenKey === null && !array_key_exists($this->primaryKey, $this->originalAttributes)) {
                if ($this->getDirtyAttributes() === []) {
                    return true;
                }

                throw new \LogicException(
                    'Cannot save ' . static::class . ": the row was read without its [{$this->primaryKey}] column."
                );
            }

            if (! $this->hooksSuppressed && $this->fireBeforeHooks('created') === false) {
                return false;
            }

            $this->pruneNonColumnAttributes();
            $attributes = $this->getCreatableAttributes();

            $hookKey = $this->attributes[$this->primaryKey] ?? null;

            if ($hookKey !== null && $hookKey !== $givenKey) {
                $attributes[$this->primaryKey] = $hookKey;
            }

            if ($this->timeStamps) {
                $attributes['created_at'] = $dateTime;
                $attributes['updated_at'] = $dateTime;
            }

            $id = $this->newQuery()->insert($attributes);

            $this->rememberTimestamps($attributes);

            // Set the primary key before firing after_created hooks so
            // that hooks (e.g. Temporal snapshots) see a fully-formed
            // model via getKey() instead of null.
            if ($id) {
                $this->attributes[$this->primaryKey] = $id;
            }

            if (! $this->hooksSuppressed) {
                $this->fireAfterHooks('created');
            }

            // Sync even when hooks are suppressed, otherwise the model stays
            // dirty and the next save() rewrites the row it just inserted.
            $this->originalAttributes = $this->attributes;

            return true;
        } finally {
            $this->hooksSuppressed = false;
        }
    }

    /**
     * Get model dirty attributes
     *
     * @return array
     */
    public function getDirtyAttributes(): array
    {
        $dirty = [];
        foreach ($this->attributes as $key => $value) {
            if (
                !array_key_exists($key, $this->originalAttributes) ||
                !$this->valuesAreEqual($this->originalAttributes[$key], $value)
            ) {
                $dirty[$key] = $value;
            }
        }

        return $dirty;
    }

    /**
     * Compare original and current values for equality, treating nulls as equal
     *
     * @param mixed $original
     * @param mixed $current
     * @return bool
     */
    protected function valuesAreEqual(mixed $original, mixed $current): bool
    {
        if ($original === null && $current === null) return true;
        if ($original === null || $current === null) return false;

        return $this->comparableValue($original) === $this->comparableValue($current);
    }

    /**
     * Get the form in which an attribute value is compared
     *
     * @param mixed $value
     * @return string
     */
    private function comparableValue(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? '1' : '0',
            $value instanceof \BackedEnum => (string) $value->value,
            $value instanceof \UnitEnum => $value->name,
            $value instanceof \Stringable, is_scalar($value) => (string) $value,
            $value instanceof \DateTimeInterface => $value->format('Y-m-d H:i:s.u'),
            default => serialize($value),
        };
    }

    /**
     * Keep the timestamps that were just written
     *
     * @param array $written
     * @return void
     */
    private function rememberTimestamps(array $written): void
    {
        foreach (['created_at', 'updated_at'] as $column) {
            if (isset($written[$column])) {
                $this->attributes[$column] = $written[$column] instanceof \DateTimeInterface
                    ? $written[$column]->format('Y-m-d H:i:s')
                    : $written[$column];
            }
        }
    }

    /**
     * Insert multiple records into the database
     *
     * @param array $rows
     * @return int
     */
    public static function saveMany(array $rows, int $chunkSize = 100): int
    {
        $model = new static();
        $usesTimestamps = $model->timeStamps;
        $dateTime = now();

        $filteredRows = array_map(function ($row) use ($model, $usesTimestamps, $dateTime) {
            $creatable = $model->creatable;

            if (empty($creatable)) {
                $creatable = array_keys($row);
                if (($key = array_search($model->primaryKey, $creatable)) !== false) {
                    unset($creatable[$key]);
                }
            }

            $filtered = array_intersect_key($row, array_flip($creatable));

            if ($usesTimestamps) {
                $filtered['created_at'] = $filtered['created_at'] ?? $dateTime;
                $filtered['updated_at'] = $dateTime;
            }

            return $filtered;
        }, $rows);

        return static::query()->insertMany($filteredRows, $chunkSize);
    }

    /**
     * Update an existing record or create a new one if it doesn't exist.
     *
     * @param array $attributes
     * @param array $values
     * @return Model
     */
    public static function updateOrCreate(array $attributes, array $values = []): Model
    {
        $query = static::query();

        foreach ($attributes as $field => $value) {
            $query->where($field, $value);
        }

        $model = $query->first();

        if ($model) {
            $model->fill($values);
            $model->save();
        } else {
            $model = static::create(array_merge($attributes, $values));
        }

        return $model;
    }

    /**
     * Retrieve the first model matching the attributes, or create it if not found.
     *
     * @param array $attributes
     * @param array $values
     * @return Model
     */
    public static function firstOrCreate(array $attributes, array $values = []): Model
    {
        $query = static::query();

        foreach ($attributes as $field => $value) {
            $query->where($field, $value);
        }

        $model = $query->first();

        if (! $model) {
            $model = static::create(array_merge($attributes, $values));
        }

        return $model;
    }

    /**
     * Update an existing record or ignore
     *
     * @param array $attributes
     * @param array $values
     * @return Model|null
     */
    public static function updateOrIgnore(array $attributes, array $values = []): ?Model
    {
        $query = static::query();

        foreach ($attributes as $field => $value) {
            $query->where($field, $value);
        }

        $model = $query->first();

        if ($model) {
            $model->fill($values);
            $model->save();
        }

        return $model;
    }

    /**
     * Create a new model instance and save it to the database.
     *
     * @param array $attributes
     * @return static
     */
    public static function create(array $attributes): static
    {
        $model = new static();
        $model->fill($attributes);
        $model->save();

        return $model;
    }

    /**
     * Create a new model instance from another model and save it to the database.
     *
     * @param Model $model
     * @return static
     */
    public static function createFromModel(Model $model): static
    {
        return self::create($model->storedAttributes());
    }

    /**
     * Get the attributes that are allowed to be mass-assigned.
     *
     * @return array
     */
    protected function getCreatableAttributes(): array
    {
        $this->assertCreatableIsDefined();

        $creatableAttributes = array_intersect_key($this->attributes, array_flip($this->creatable));

        $primaryKey = $this->primaryKey;
        if (array_key_exists($primaryKey, $creatableAttributes) && $creatableAttributes[$primaryKey] === null) {
            unset($creatableAttributes[$primaryKey]);
        }

        return $creatableAttributes;
    }

    /**
     * Get the primary key of the row this model was read from.
     *
     * @return mixed
     */
    protected function getStoredKey(): mixed
    {
        return $this->originalAttributes[$this->primaryKey] ?? $this->attributes[$this->primaryKey] ?? null;
    }

    /**
     * Put back the stored primary key when it was changed but is not creatable.
     *
     * @return void
     */
    protected function discardUncreatableKey(): void
    {
        if (!$this->isCreatable($this->primaryKey)) {
            $this->attributes[$this->primaryKey] = $this->getStoredKey();
        }
    }

    /**
     * Ensure the model declares a $creatable whitelist before it is persisted.
     *
     * @return void
     * @throws \RuntimeException
     */
    protected function assertCreatableIsDefined(): void
    {
        if (empty($this->creatable)) {
            throw new \RuntimeException(
                "Model " . static::class . " has no \$creatable attributes defined."
            );
        }
    }

    /**
     * Filter models based on dynamic conditions
     *
     * @param array|callable $filters
     * @return \Phaseolies\Database\Entity\Builder
     */
    public static function match(array|callable $filters): Builder
    {
        $query = static::query();

        if (is_callable($filters)) {
            $filters($query);
        } else {
            foreach ($filters as $field => $value) {
                if (is_array($value)) {
                    $query->whereIn($field, $value);
                } elseif ($value === null) {
                    $query->whereNull($field);
                } elseif ($value instanceof \Closure) {
                    $value($query);
                } else {
                    $query->where($field, $value);
                }
            }
        }

        return $query;
    }

    /**
     * Update the model in the database.
     *
     * @param array $attributes
     * @return bool
     */
    public function update(array $attributes): bool
    {
        $storedKey = $this->getStoredKey();

        if ($storedKey === null) {
            $this->hooksSuppressed = false;

            return false;
        }

        $this->assertCreatableIsDefined();
        $this->discardUncreatableKey();

        $attributes = array_intersect_key($attributes, array_flip($this->creatable));

        foreach ($attributes as $key => $value) {
            $this->setAttribute($key, $value);
        }

        if (! $this->hooksSuppressed && $this->fireBeforeHooks('updated') === false) {
            return false;
        }

        $dirty = $this->getDirtyAttributes();
        $this->pruneNonColumnDirtyAttributes($dirty);
        $dirty = $this->getDirtyAttributes();
        $dirty = array_intersect_key($dirty, array_flip($this->creatable));

        if (empty($dirty)) {
            $this->hooksSuppressed = false;

            return true;
        }

        if ($this->usesTimestamps()) {
            $dirty['updated_at'] = now();
        }

        try {
            $result = $this->newQuery()
                ->withoutSoftDeleteScope()
                ->where($this->primaryKey, $storedKey)
                ->update($dirty);

            if ($result) {
                $this->pruneNonColumnDirtyAttributes($this->getDirtyAttributes());
                $this->rememberTimestamps($dirty);
                if (! $this->hooksSuppressed) {
                    $this->fireAfterHooks('updated');
                    $this->firePropertyWatches($dirty);
                }
                $this->originalAttributes = $this->attributes;
            }
        } finally {
            $this->hooksSuppressed = false;
        }

        return $result;
    }

    /**
     * Accesses a private or protected property of a class using reflection.
     *
     * @param string $class
     * @param string $attribute
     * @return mixed
     * @throws \Exception
     */
    protected function getClassProperty(string $class, string $attribute): mixed
    {
        $reflection = new \ReflectionClass($class);

        if ($reflection->hasProperty($attribute)) {
            $property = $reflection->getProperty($attribute);

            return $property->isStatic()
                ? $property->getValue()
                : $property->getValue(new $this->modelClass());
        }

        throw new \Exception("Property '{$attribute}' does not exist in class '{$class}'.");
    }

    /**
     * Checks whether a class property has a specific attribute.
     *
     * @param object|string $class
     * @param string $attribute
     * @param string $attributeClass
     * @return bool
     * @throws \Exception
     */
    protected function propertyHasAttribute(object|string $class, string $attribute, string $attributeClass): bool
    {
        $reflection = new \ReflectionClass($class);

        if (! $reflection->hasProperty($attribute)) {
            throw new \Exception("Property '{$attribute}' does not exist in class '{$class}'.");
        }

        $property = $reflection->getProperty($attribute);
        $attributes = $property->getAttributes($attributeClass);

        return !empty($attributes);
    }

    /**
     * Handle dynamic static method calls into the model.
     *
     * @param string $method
     * @param array $parameters
     * @return mixed
     */
    public static function __callStatic($method, $parameters)
    {
        if (method_exists(static::class, $bindMethod = '__' . $method)) {
            return (new static())->$bindMethod(static::query(), ...$parameters);
        }

        return static::query()->$method(...$parameters);
    }
}
