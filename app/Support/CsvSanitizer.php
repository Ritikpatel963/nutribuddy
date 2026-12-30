<?php

namespace App\Support;

/**
 * Prevents CSV / spreadsheet formula injection (CWE-1236) when untrusted text is exported.
 */
final class CsvSanitizer
{
    public static function escapeCell(mixed $value): string
    {
        $text = (string) ($value ?? '');
        if ($text === '') {
            return '';
        }

        $firstChar = $text[0];
        if (in_array($firstChar, ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$text;
        }

        return $text;
    }
}
