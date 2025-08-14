<?php

namespace App\Services\v8\Filters;

use App\Services\v8\Filters\Contracts\AdvancedFilterInterface;

class AdvancedFilterFactory
{
    public static function create(string $filterType): AdvancedFilterInterface
    {
        return match($filterType) {
            'text' => new TextFilter(),
            'date' => new DateFilter(),
            'set' => new SetFilter(),
            'number' => new NumberFilter(),
            default => throw new \InvalidArgumentException("Unknown filter type: {$filterType}")
        };
    }
}
