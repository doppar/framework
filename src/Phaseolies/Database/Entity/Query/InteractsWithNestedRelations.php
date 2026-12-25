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
        $conditions = '';
        $joinBindings = [];
        $parentColumn = '';
        $last = array_key_last($relations);

        foreach ($relations as $index => $relation) {
            $relatedQuery = $this->subqueryFor($currentModel, $relation, $index === $last ? $callback : null);
            $relationType = $currentModel->getLastRelationType();

            if ($index !== $last) {
                $relatedQuery->assertWithoutHaving("check a relation nested in \"{$relation}\"");
            }

            $foreignKey = $currentModel->getLastForeignKey();

            $relatedModel = $relatedQuery->getModel();
            $relatedTable = $relatedQuery->table;
            $relatedPrimaryKey = $relatedModel->getKeyName();
            $references = [];

            if ($relationType === 'bindToMany') {
                $relatedKey = $currentModel->getLastRelatedKey();
                [$sourceSql, $pivot] = $this->subqueryTable($currentModel->getLastPivotTable(), $usedNames);
                [$relatedSql, $related] = $this->subqueryTable($relatedTable, $usedNames);
                $references[$currentModel->getLastPivotTable()] = $pivot;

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
                $parentColumn = "{$quote($pivot ?? $related)}.{$quote($foreignKey)}";
            } else {
                $subqueryParts['joins'][] = "INNER JOIN {$sourceSql} ON {$link}";
            }

            if ($relatedJoin !== null) {
                $subqueryParts['joins'][] = $relatedJoin;
            }

            if ($relatedQuery->joins !== []) {
                $subqueryParts['joins'][] = ltrim($relatedQuery->compileJoins());
                array_push($joinBindings, ...$relatedQuery->getJoinBindings());
            }

            $references[$relatedTable] = $related;
            $conditions .= $this->compileRelatedConditions($relatedQuery, $references, $related, $bindings);

            if (($softDeleteConstraint = $relatedQuery->compileSoftDeleteConstraint($related)) !== null) {
                $conditions .= " AND {$softDeleteConstraint}";
            }

            $parent = $related;
            $currentModel = $relatedModel;
        }

        // Build the complete subquery
        $subquery = "SELECT 1 FROM {$subqueryParts['from']}";

        if (!empty($subqueryParts['joins'])) {
            $subquery .= ' ' . implode(' ', $subqueryParts['joins']);
        }

        $subquery .= " WHERE {$subqueryParts['where']}{$conditions}";

        array_unshift($bindings, ...$joinBindings);

        return isset($relatedQuery)
            ? $this->filterRelatedGroups($subquery, $relatedQuery, $parentColumn, $bindings)
            : $subquery;
    }
}
