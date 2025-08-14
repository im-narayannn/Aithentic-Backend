<?php

namespace App\Services\v8\Filters;

use App\Services\v8\Filters\Contracts\AdvancedFilterInterface;
use Carbon\Carbon;

abstract class BaseAdvancedFilter implements AdvancedFilterInterface
{
    protected function applyOperator($query, $column, $value, $operator, $condition)
    {
        $result = null;

        // Normalize Carbon date values
        if ($value instanceof Carbon) {
            // You can format this as per your DB (e.g., 'Y-m-d' or 'Y-m-d H:i:s')
            $value = $value->toDateString(); // Or toDateTimeString() if datetime

            if ($operator === 'OR') {
                $result = $query->orWhereDate($column, $condition, $value);
            } else {
                $result = $query->whereDate($column, $condition, $value);
            }
        } else {
            if ($operator === 'OR') {
                $result = $query->orWhere($column, $condition, $value);
            } else {
                $result = $query->where($column, $condition, $value);
            }
        }

        return $result;
    }

    protected function applyBlankOperator($query, $column, $operator)
    {
        if ($operator === 'OR') {
            return $query->orWhereNull($column);
        }
        return $query->whereNull($column);
    }

    protected function applyCallbackOperator($query, $logic, \Closure $callback)
    {
        return $logic === 'OR'
            ? $query->orWhere(function ($q) use ($callback) {
                $callback($q);
            })
            : $query->where(function ($q) use ($callback) {
                $callback($q);
            });
    }
}
