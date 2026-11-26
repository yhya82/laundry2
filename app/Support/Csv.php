<?php

namespace App\Support;

/**
 * Writing CSV rows that are safe to open in Excel / Google Sheets.
 *
 * A cell that starts with = + - @ (or a tab / carriage return) is run as a
 * FORMULA by spreadsheets -- so a customer named
 * =HYPERLINK("http://evil.test","Click") becomes a live link in the
 * export ("CSV injection"). Such text gets a leading apostrophe, which
 * spreadsheets show as plain text. Real numbers (e.g. -5.00) are untouched.
 */
class Csv
{
    public static function cell(mixed $value): mixed
    {
        if (! is_string($value) || $value === '' || is_numeric($value)) {
            return $value;
        }

        return in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }

    /**
     * @param  resource  $handle
     */
    public static function writeRow($handle, array $row): void
    {
        fputcsv($handle, array_map(self::cell(...), $row));
    }
}
