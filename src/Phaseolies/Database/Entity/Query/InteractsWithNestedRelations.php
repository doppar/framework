<?php

namespace Phaseolies\Database\Entity\Query;

use Phaseolies\Database\Entity\Model;

trait InteractsWithNestedRelations
{
    /**
     * Handle nested relationship exists checks (e.g., 'comments.reply')
     *
     * @param string $nestedRelation
     * @param callable|null $callback
     * @param string $boolean
     * @param string $type
     * @return self
     */
    private function handleNestedRelationshipExists(string $nestedRelation, ?callable $callback, string $boolean, string $type): self
    {
        $relations = explode('.', $nestedRelation);
        $model = $this->getModel();

        $bindings = [];

        $subquery = $this->buildNestedRelationshipExistsSubquery($model, $relations, $callback, $bindings);
        $subquery .= ' LIMIT 1';

        $this->conditions[] = [
            'type' => $type,
            'subquery' => $subquery,
            'bindings' => $bindings,
            'boolean' => $boolean
        ];

        return $this;
    }


    /**
     * Build a nested relationship EXISTS subquery
     *
     * @param Model $model
     * @param array $relations
     * @param callable|null $callback
     * @param array $bindings
     * @return string
     */
    private function buildNestedRelationshipExistsSubquery(Model $model, array $relations, ?callable $callback, array &$bindings): string
    {
        $quote = fn($identifier) => $this->quoteIdentifier($identifier);

        $subqueryParts = [];
        $currentModel = $model;
        $previousTable = $this->table;
        $previousKey = null;
        $relatedTables = [];

        foreach ($relations as $index => $relation) {
            if (!method_exists($currentModel, $relation)) {
                throw new \BadMethodCallException("Relationship {$relation} does not exist on model " . get_class($currentModel));
            }

            $currentModel->$relation();
            $relationType = $currentModel->getLastRelationType();
            $relatedModel = $currentModel->getLastRelatedModel();
            $foreignKey = $currentModel->getLastForeignKey();
            $localKey = $currentModel->getLastLocalKey();

            $relatedModelInstance = new $relatedModel();
            $relatedTable = $relatedModelInstance->getTable();
            $relatedPrimaryKey = $relatedModelInstance->getKeyName();
            $relatedTables[] = [$relatedModel, $relatedTable];

            if ($index === 0) {
                if ($relationType === 'bindToMany') {
                    $pivotTable = $currentModel->getLastPivotTable();
                    $relatedKey = $currentModel->getLastRelatedKey();

                    $subqueryParts['from'] = $quote($pivotTable);
                    $subqueryParts['joins'][] = "INNER JOIN {$quote($relatedTable)} ON {$quote($relatedTable)}.{$quote($relatedPrimaryKey)} = {$quote($pivotTable)}.{$quote($relatedKey)}";
                    $subqueryParts['where'] = "{$quote($pivotTable)}.{$quote($foreignKey)} = {$quote($this->table)}.{$quote($localKey)}";

                    $previousTable = $relatedTable;
                    $previousKey = $relatedPrimaryKey;
                } else {
                    $subqueryParts['from'] = $quote($relatedTable);
                    $subqueryParts['where'] = "{$quote($relatedTable)}.{$quote($foreignKey)} = {$quote($this->table)}.{$quote($localKey)}";

                    $previousTable = $relatedTable;
                    $previousKey = $relatedPrimaryKey;
                }
            } else {
                if ($relationType === 'bindToMany') {
                    $pivotTable = $currentModel->getLastPivotTable();
                    $relatedKey = $currentModel->getLastRelatedKey();

                    $subqueryParts['joins'][] = "INNER JOIN {$quote($pivotTable)} ON {$quote($pivotTable)}.{$quote($foreignKey)} = {$quote($previousTable)}.{$quote($previousKey)}";
                    $subqueryParts['joins'][] = "INNER JOIN {$quote($relatedTable)} ON {$quote($relatedTable)}.{$quote($relatedPrimaryKey)} = {$quote($pivotTable)}.{$quote($relatedKey)}";

                    $previousTable = $relatedTable;
                    $previousKey = $relatedPrimaryKey;
                } else {
                    $subqueryParts['joins'][] = "INNER JOIN {$quote($relatedTable)} ON {$quote($relatedTable)}.{$quote($foreignKey)} = {$quote($previousTable)}.{$quote($previousKey)}";

                    $previousTable = $relatedTable;
                    $previousKey = $relatedPrimaryKey;
                }
            }

            $currentModel = $relatedModelInstance;
        }

        // Build the complete subquery
        $subquery = "SELECT 1 FROM {$subqueryParts['from']}";

        if (!empty($subqueryParts['joins'])) {
            $subquery .= ' ' . implode(' ', $subqueryParts['joins']);
        }

        $subquery .= " WHERE {$subqueryParts['where']}";

        // Exclude soft-deleted rows on every table in the chain but the
        // last, whose constraint follows the callback's trashed mode
        array_pop($relatedTables);
        foreach ($relatedTables as [$relatedModel, $relatedTable]) {
            $subquery .= $this->relatedSoftDeleteClause($relatedModel, $relatedTable);
        }

        $subQueryBuilder = $currentModel->query($this->connectionName);

        // Apply callback conditions on the final table
        if ($callback && $previousTable) {
            $callback($subQueryBuilder);

            $subquery .= $this->compileCallbackConditions($subQueryBuilder, $previousTable, $bindings);
        }

        if (($softDeleteConstraint = $subQueryBuilder->compileSoftDeleteConstraint($previousTable)) !== null) {
            $subquery .= " AND {$softDeleteConstraint}";
        }

        return $subquery;
    }
}
