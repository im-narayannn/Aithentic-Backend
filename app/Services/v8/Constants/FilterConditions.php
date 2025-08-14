<?php

namespace App\Services\v8\Constants;

class FilterConditions
{
    public const CONTAINS = 'contains';
    public const NOT_CONTAINS = 'notContains';
    public const EQUALS = 'equals';
    public const NOT_EQUALS = 'notEquals';
    public const STARTS_WITH = 'startsWith';
    public const ENDS_WITH = 'endsWith';
    public const BLANK = 'blank';
    public const NOT_BLANK = 'notBlank';
    public const IN_RANGE = 'inRange';
    public const LESS_THAN = 'lessThan';
    public const GREATER_THAN = 'greaterThan';
    public const LESS_THAN_OR_EQUAL = 'lessThanOrEqual';
    public const GREATER_THAN_OR_EQUAL = 'greaterThanOrEqual';


    public const ALL = [
        self::CONTAINS,
        self::NOT_CONTAINS,
        self::EQUALS,
        self::NOT_EQUALS,
        self::STARTS_WITH,
        self::ENDS_WITH,
        self::BLANK,
        self::NOT_BLANK,
        self::IN_RANGE,
        self::LESS_THAN,
        self::GREATER_THAN,
        self::LESS_THAN_OR_EQUAL,
        self::GREATER_THAN_OR_EQUAL,
    ];
}
