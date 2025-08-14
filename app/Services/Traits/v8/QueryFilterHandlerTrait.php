<?php

declare(strict_types=1);

namespace App\Services\Traits\v8;

use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Support\Facades\DB;

/**
 * A utility class to process sort payloads and generate filter clauses for database queries.
 */
trait QueryFilterHandlerTrait
{
    /**
     * Apply multiple sorting clauses to the query.
     *
     * @param QueryBuilder|EloquentBuilder $query
     * @param array<int, array{Column: string, Value: 'ASC'|'DESC'}> $sortClauses
     * @return QueryBuilder|EloquentBuilder
     */
    public function applyMultipleSorting(
        QueryBuilder|EloquentBuilder $query,
        array $sortClauses
    ): QueryBuilder|EloquentBuilder {
        foreach ($sortClauses as $clause) {
            $query->orderBy($clause['Column'], $clause['Value']);
        }

        return $query;
    }

    /**
     * Apply dropdown-based filters to the query using whereIn conditions.
     *
     * @param QueryBuilder|EloquentBuilder $query
     * @param array<string, array<int, mixed>> $filters
     * @return QueryBuilder|EloquentBuilder
     */
    public function applyDropDownFilter(
        QueryBuilder|EloquentBuilder $query,
        array $filters
    ): QueryBuilder|EloquentBuilder {
        foreach ($filters as $key => $value) {
            if (!empty($value)) {
                $query->whereIn($key, $value);
            }
        }

        return $query;
    }

    /**
     * Apply a search filter across multiple columns using 'like' conditions.
     *
     * @param QueryBuilder|EloquentBuilder $query
     * @param string|null $search
     * @param array<int, string> $searchColumns
     * @return QueryBuilder|EloquentBuilder
     */
    public function applySearchFilter(
        QueryBuilder|EloquentBuilder $query,
        ?string $search,
        array $searchColumns
    ): QueryBuilder|EloquentBuilder {
        if (!empty($search)) {
            $query->where(function ($q) use ($search, $searchColumns) {
                foreach ($searchColumns as $column) {
                    if ($column instanceof \Illuminate\Database\Query\Expression) {
                        // For DB::raw expressions
                        $q->orWhereRaw("{$column->getValue(DB::getQueryGrammar())} LIKE ?", ["%{$search}%"]);
                    } else {
                        // Remove alias if present
                        $actualColumn = preg_replace('/\s+as\s+\w+$/i', '', (string) $column);
                        $q->orWhere($actualColumn, 'like', '%' . $search . '%');
                    }
                }
            });
        }
    
        return $query;
    }
    

    /**
     * Apply a sorting clause to the query.
     *
     * @param QueryBuilder|EloquentBuilder $query
     * @param array{Column: string, Value: 'ASC'|'DESC'} $sortClause
     * @return QueryBuilder|EloquentBuilder
     */
    public function applySorting(
        QueryBuilder|EloquentBuilder $query,
        array $sortClause
    ): QueryBuilder|EloquentBuilder {
        $query->orderBy($sortClause['Column'], $sortClause['Value']);

        return $query;
    }
}
