<?php

namespace App\Support;

/**
 * Limits for money typed into forms. Every money column is decimal(10,2)
 * (at most 99,999,999.99); a single amount is held to a tenth of that so
 * totals built from several amounts (subtotal + extra charge, a customer's
 * store credit) still fit instead of crashing the save.
 */
class Money
{
    public const MAX_AMOUNT = 9_999_999.99;

    /** "max:9999999.99" for validation rules. */
    public static function maxRule(): string
    {
        return 'max:'.self::MAX_AMOUNT;
    }

    /** Validation message for the limit. */
    public static function maxMessage(): string
    {
        return 'That amount is too large (the most allowed is GMD '.number_format(self::MAX_AMOUNT, 2).').';
    }
}
