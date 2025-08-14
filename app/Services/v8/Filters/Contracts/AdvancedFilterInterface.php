<?php

namespace App\Services\v8\Filters\Contracts;

interface AdvancedFilterInterface
{
    public function apply($query, $column, $filterModel, $operator = 'AND');
}
