<?php

namespace App\Services\v8\Filters;

use App\Services\v8\Constants\FilterConditions;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use InvalidArgumentException;

class NumberFilter extends BaseAdvancedFilter
{
    /**
     * Apply number filter to the query
     *
     * @param EloquentBuilder|QueryBuilder $query
     * @param string $column
     * @param array $filterModel
     * @param string $operator
     * @return EloquentBuilder|QueryBuilder
     * @throws InvalidArgumentException
     */
    public function apply($query, $column, $filterModel, $operator = 'AND'): EloquentBuilder|QueryBuilder
    {
        if (!isset($filterModel['conditions'])) {
            return $this->applySingleCondition($query, $column, $filterModel, $operator);
        }

        return $this->applyMultipleConditions($query, $column, $filterModel);
    }

    /**
     * Apply multiple number conditions
     *
     * @param EloquentBuilder|QueryBuilder $query
     * @param string $column
     * @param array $filterModel
     * @return EloquentBuilder|QueryBuilder
     * @throws InvalidArgumentException
     */
    private function applyMultipleConditions(EloquentBuilder|QueryBuilder $query, string $column, array $filterModel): EloquentBuilder|QueryBuilder
    {
        $operator = $filterModel['operator'] ?? 'AND';
        if (!is_array($filterModel['conditions'])) {
            return $query;
        }

        $first = true;
        foreach ($filterModel['conditions'] as $condition) {
            if (!is_array($condition) || !isset($condition['type'])) {
                continue;
            }

            if ($first) {
                $query = $this->applySingleCondition($query, $column, $condition);
                $first = false;
            } else {
                $query = $this->applySingleCondition($query, $column, $condition, $operator);
            }
        }

        return $query;
    }

    /**
     * Apply a single number condition
     *
     * @param EloquentBuilder|QueryBuilder $query
     * @param string $column
     * @param array $condition
     * @param string $operator
     * @return EloquentBuilder|QueryBuilder
     * @throws InvalidArgumentException
     */
    private function applySingleCondition(EloquentBuilder|QueryBuilder $query, string $column, array $condition, string $operator = 'AND'): EloquentBuilder|QueryBuilder
    {
        if (!isset($condition['type'])) {
            return $query;
        }

        return match ($condition['type']) {
            FilterConditions::EQUALS => $this->applyOperator($query, $column, $condition['filter'], $operator, '='),
            FilterConditions::NOT_EQUALS => $this->applyOperator($query, $column, $condition['filter'], $operator, '!='),
            FilterConditions::LESS_THAN => $this->applyOperator($query, $column, $condition['filter'], $operator, '<'),
            FilterConditions::LESS_THAN_OR_EQUAL => $this->applyOperator($query, $column, $condition['filter'], $operator, '<='),
            FilterConditions::GREATER_THAN => $this->applyOperator($query, $column, $condition['filter'], $operator, '>'),
            FilterConditions::GREATER_THAN_OR_EQUAL => $this->applyOperator($query, $column, $condition['filter'], $operator, '>='),
            FilterConditions::IN_RANGE => $this->applyRangeOperator($query, $column, $condition, $operator),
            FilterConditions::BLANK => $this->applyBlankOperator($query, $column, $operator),
            default => $query
        };
    }

    /**
     * Apply a range (between) filter
     *
     * @param EloquentBuilder|QueryBuilder $query
     * @param string $column
     * @param array $condition
     * @param string $operator
     * @return EloquentBuilder|QueryBuilder
     */
    private function applyRangeOperator(EloquentBuilder|QueryBuilder $query, string $column, array $condition, string $operator): EloquentBuilder|QueryBuilder
    {
        if (!isset($condition['filter']) || !isset($condition['filterTo'])) {
            return $query;
        }

        $from = $condition['filter'];
        $to = $condition['filterTo'];

        return $this->applyCallbackOperator($query, $operator, function ($q) use ($column, $from, $to) {
            $q->whereBetween($column, [$from, $to]);
        });
    }
}
