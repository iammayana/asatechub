<?php

declare(strict_types=1);

namespace App\Support;

class SpreadsheetSanitizer
{
    /**
     * Dangerous formula trigger prefixes in spreadsheet software (Formula / Spreadsheet Injection / CWE-1236).
     * RFC 4180 and OWASP recommend neutralization of cells starting with =, +, -, @, tab, or CR.
     */
    private const FORMULA_PREFIXES = ['=', '+', '-', '@', "\t", "\r"];

    /**
     * Sanitize a single spreadsheet cell value against formula injection.
     *
     * If the string begins with a formula trigger, prepend a single quote (')
     * to force spreadsheet applications (Excel, Calc) to treat it as raw text.
     */
    public static function sanitizeCell(mixed $value): mixed
    {
        if ($value === null || is_bool($value) || is_int($value) || is_float($value)) {
            return $value;
        }

        $str = (string) $value;

        // Check if string begins with any dangerous prefix
        foreach (self::FORMULA_PREFIXES as $prefix) {
            if (str_starts_with($str, $prefix)) {
                return "'" . $str;
            }
        }

        return $str;
    }

    /**
     * Sanitize an array representing a row of spreadsheet cells.
     *
     * @param  array<int|string, mixed>  $row
     * @return array<int|string, mixed>
     */
    public static function sanitizeRow(array $row): array
    {
        $sanitized = [];
        foreach ($row as $key => $value) {
            $sanitized[$key] = self::sanitizeCell($value);
        }

        return $sanitized;
    }
}
