<?php

namespace App\Helper;

use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class DateHelper
{

    /**
     * Get the current date and time in the specified timezone.
     *
     * @param string $timezone The timezone to use (default: 'UTC').
     * @return Carbon The current date and time in the specified timezone.
     */
    public static function now(string $timezone = 'UTC'): Carbon
    {
        return now($timezone);
    }
}
