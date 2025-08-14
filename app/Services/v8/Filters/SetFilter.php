<?php

namespace App\Services\v8\Filters;

class SetFilter extends BaseAdvancedFilter
{
    public function apply($query, $column, $filterModel, $operator = 'AND')
    {
        if (!isset($filterModel['values']) || !is_array($filterModel['values'])) {
            return $query;
        }

        if (empty($filterModel['values'])) {
            return $this->applyOperator($query, $column, null, $operator, 'is null');
        }

        return $query->whereIn($column, $filterModel['values']);
    }
}
