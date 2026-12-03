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
        $parent = $this->tableReference();
        $usedNames = [$parent];
        $relatedTables = [];

        foreach ($relations as $index => $relation) {
            if (!method_exists($currentModel, $relation)) {
                throw new \BadMethodCallException("Relationship {$relation} does not exist on model " . get_class($currentModel));
            }

            $currentModel->$relation();
            $relationType = $currentModel->getLastRelationType();
            $relatedModel = $currentModel->getLastRelatedModel();
            $foreignKey = $currentModel->getLastForeignKey();

            $relatedModelInstance = new $relatedModel();
            $relatedTable = $relatedModelInstance->getTable();
            $relatedPrimaryKey = $relatedModelInstance->getKeyName();

            if ($relationType === 'bindToMany') {
                $relatedKey = $currentModel->getLastRelatedKey();
                [$sourceSql, $pivot] = $this->subqueryTable($currentModel->getLastPivotTable(), $usedNames);
                [$relatedSql, $related] = $this->subqueryTable($relatedTable, $usedNames);

                $link = "{$quote($pivot)}.{$quote($foreignKey)} = {$quote($parent)}.{$quote($currentModel->getKeyName())}";
                $relatedJoin = "INNER JOIN {$relatedSql} ON {$quote($related)}.{$quote($relatedPrimaryKey)} = {$quote($pivot)}.{$quote($relatedKey)}";
            } else {
                [$sourceSql, $related] = $this->subqueryTable($relatedTable, $usedNames);

                $link = "{$quote($related)}.{$quote($foreignKey)} = {$quote($parent)}.{$quote($currentModel->getLastLocalKey())}";
                $relatedJoin = null;
            }

            if ($index === 0) {
                $subqueryParts['from'] = $sourceSql;
                $subqueryParts['where'] = $link;
            } else {
                $subqueryParts['joins'][] = "INNER JOIN {$sourceSql} ON {$link}";
            }

            if ($relatedJoin !== null) {
                $subqueryParts['joins'][] = $relatedJoin;
            }

            $relatedTables[] = [$relatedModel, $related];
            $parent = $related;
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
        if ($callback) {
            $callback($subQueryBuilder);

            $subquery .= $this->compileCallbackConditions($subQueryBuilder, $currentModel->getTable(), $bindings, $parent);
        }

        if (($softDeleteConstraint = $subQueryBuilder->compileSoftDeleteConstraint($parent)) !== null) {
            $subquery .= " AND {$softDeleteConstraint}";
        }

        return $subquery;
    }
}
