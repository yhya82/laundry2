<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Dates typed into filters (Reports, Audit Log, Security Center). Only a
 * real YYYY-MM-DD date from 2000 up to the end of next year is accepted;
 * anything else -- a typo, a tampered link, "banana" -- is treated as "no
 * date" instead of crashing the page or the database query.
 */
class DateInput
{
    public static function parse(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        $date = Carbon::createFromFormat('!Y-m-d', $value);

        if (! $date || $date->format('Y-m-d') !== $value || $date->year < 2000 || $date->gt(now()->addYear()->endOfYear())) {
            return null;
        }

        return $date;
    }
}
