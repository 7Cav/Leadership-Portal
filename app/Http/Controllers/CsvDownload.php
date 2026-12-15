<?php

namespace App\Http\Controllers;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A page's table as a CSV download (the roster, the readiness matrix, a week's roll-up): UTF-8 with a byte order mark so
 * a spreadsheet opens names with accents correctly, one header row, then the rows. A text cell that a spreadsheet would
 * read as a formula is written as plain text. The caller builds the rows from the same props its page shows, after the
 * same gate, so an export never holds more than the page.
 */
final class CsvDownload
{
    /**
     * @param  list<string>  $header
     * @param  iterable<list<string|int|float|bool|null>>  $rows
     */
    public static function make(string $filename, array $header, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}");
            fputcsv($out, $header, escape: '');
            foreach ($rows as $row) {
                fputcsv($out, array_map(self::cell(...), $row), escape: '');
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /** A file name from the unit and the date: `roster-1-A-1-7-13DEC26.csv`. */
    public static function filename(string $what, string $unit, string $date): string
    {
        $slug = trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', $unit), '-');

        return "{$what}-{$slug}-{$date}.csv";
    }

    private static function cell(string|int|float|bool|null $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        $text = (string) $value;

        // A leading =, +, -, @, tab or return makes a spreadsheet run the cell as a formula; numbers stay numbers.
        return ! is_int($value) && ! is_float($value) && preg_match('/^[=+\-@\t\r]/', $text) === 1 ? "'".$text : $text;
    }
}
