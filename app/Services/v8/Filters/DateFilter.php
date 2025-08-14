<?php

namespace App\Services\v8\Filters;

use App\Services\v8\Constants\FilterConditions;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use InvalidArgumentException;

class DateFilter extends BaseAdvancedFilter
{
    /**
     * Apply date filter to the query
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
            return $this->applyDateFilter($query, $column, $filterModel, $filterModel['type'], $operator);
        }

        return $this->applyMultipleConditions($query, $column, $filterModel);
    }

    /**
     * Apply multiple conditions to the query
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
        if (!isset($filterModel['conditions']) || !is_array($filterModel['conditions'])) {
            return $query;
        }

        $first = true;
        foreach ($filterModel['conditions'] as $condition) {
            if (!is_array($condition) || !isset($condition['type'])) {
                continue;
            }

            if ($first) {
                $query = $this->applyDateFilter($query, $column, $condition, $condition['type']);
                $first = false;
            } else {
                $query = $this->applyDateFilter($query, $column, $condition, $condition['type'], $operator);
            }
        }

        return $query;
    }

    /**
     * Apply the appropriate date filter based on the filter type
     *
     * @param EloquentBuilder|QueryBuilder $query
     * @param string $column
     * @param array $filterModel
     * @param string $operator
     * @param string $filterType
     * @return EloquentBuilder|QueryBuilder
     * @throws InvalidArgumentException
     */
    private function applyDateFilter(EloquentBuilder|QueryBuilder $query, string $column, array $filterModel, string $filterType, string $operator = 'AND'): EloquentBuilder|QueryBuilder
    {
        return match($filterType) {
            FilterConditions::EQUALS => $this->applyEquals($query, $column, $filterModel, $operator),
            FilterConditions::IN_RANGE => $this->applyRange($query, $column, $filterModel, $operator),
            FilterConditions::LESS_THAN => $this->applyLessThan($query, $column, $filterModel, $operator),
            FilterConditions::GREATER_THAN => $this->applyGreaterThan($query, $column, $filterModel, $operator),
            FilterConditions::BLANK => $this->applyBlankOperator($query, $column, $operator),
            default => $query
        };
    }

    /**
     * Parse and validate date from filter model
     *
     * @param array $filterModel
     * @param string $dateKey
     * @return Carbon|null
     * @throws InvalidArgumentException
     */
    private function parseDate(array $filterModel, string $dateKey): ?Carbon
    {
        if (!isset($filterModel[$dateKey])) {
            return null;
        }

        try {
            return Carbon::parse($filterModel[$dateKey]);
        } catch (\Exception $e) {
            throw new InvalidArgumentException("Invalid date format for {$dateKey}");
        }
    }

    /**
     * Apply equals filter
     *
     * @param EloquentBuilder|QueryBuilder $query
     * @param string $column
     * @param array $filterModel
     * @param string $operator
     * @return EloquentBuilder|QueryBuilder
     */
    private function applyEquals(EloquentBuilder|QueryBuilder $query, string $column, array $filterModel, string $operator): EloquentBuilder|QueryBuilder
    {
        $date = $this->parseDate($filterModel, 'dateFrom');
        if ($date === null) {
            return $query;
        }

        $date->startOfDay();
        return $this->applyOperator($query, $column, $date, $operator, '=');
    }

    /**
     * Apply range filter
     *
     * @param EloquentBuilder|QueryBuilder $query
     * @param string $column
     * @param array $filterModel
     * @param string $operator
     * @return EloquentBuilder|QueryBuilder
     */
    private function applyRange(EloquentBuilder|QueryBuilder $query, string $column, array $filterModel, string $operator): EloquentBuilder|QueryBuilder
    {
        $startDate = $this->parseDate($filterModel, 'dateFrom');
        $endDate = $this->parseDate($filterModel, 'dateTo');

        if ($startDate === null || $endDate === null) {
            return $query;
        }

        $startDate->startOfDay();
        $endDate->endOfDay();
        return $query->whereBetween($column, [$startDate, $endDate], $operator);
    }

    /**
     * Apply less than filter
     *
     * @param EloquentBuilder|QueryBuilder $query
     * @param string $column
     * @param array $filterModel
     * @param string $operator
     * @return EloquentBuilder|QueryBuilder
     */
    private function applyLessThan(EloquentBuilder|QueryBuilder $query, string $column, array $filterModel, string $operator): EloquentBuilder|QueryBuilder
    {
        $date = $this->parseDate($filterModel, 'dateFrom');
        if ($date === null) {
            return $query;
        }

        return $this->applyOperator($query, $column, $date, $operator, '<');
    }

    /**
     * Apply greater than filter
     *
     * @param EloquentBuilder|QueryBuilder $query
     * @param string $column
     * @param array $filterModel
     * @param string $operator
     * @return EloquentBuilder|QueryBuilder
     */
    private function applyGreaterThan(EloquentBuilder|QueryBuilder $query, string $column, array $filterModel, string $operator): EloquentBuilder|QueryBuilder
    {
        $date = $this->parseDate($filterModel, 'dateFrom');
        if ($date === null) {
            return $query;
        }

        return $this->applyOperator($query, $column, $date, $operator, '>');
    }
}
