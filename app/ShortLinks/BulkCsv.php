<?php

namespace App\ShortLinks;

use Illuminate\Validation\ValidationException;

/**
 * Reads a bulk link file: UTF-8 CSV, comma separated, with a header row.
 * Columns: destination (required), alias, expires_at, domain. Blank lines
 * are skipped. Problems with the file as a whole are validation errors on
 * "file"; problems with one row are reported per row by the importer.
 */
class BulkCsv
{
    public const COLUMNS = ['destination', 'alias', 'expires_at', 'domain'];

    public const EXPIRY_FORMAT = 'Y-m-d H:i';

    /**
     * @return list<array{line: int, destination: string, alias: string, expires_at: string, domain: string}>
     */
    public static function parse(string $path, int $maxRows): array
    {
        $contents = (string) file_get_contents($path);
        if (str_starts_with($contents, "\xEF\xBB\xBF")) {
            $contents = substr($contents, 3);
        }

        if (trim($contents) === '') {
            throw self::fail('The file is empty. Add a header row and at least one link.');
        }
        if (! mb_check_encoding($contents, 'UTF-8')) {
            throw self::fail('Save the file as UTF-8 CSV and upload it again.');
        }

        $stream = fopen('php://temp', 'w+');
        fwrite($stream, $contents);
        rewind($stream);

        $header = fgetcsv($stream, null, ',', '"', '');
        $columns = array_map(fn ($c) => strtolower(trim((string) $c)), $header ?: []);

        $unknown = array_values(array_diff(array_filter($columns, fn ($c) => $c !== ''), self::COLUMNS));
        if ($unknown !== []) {
            throw self::fail('Unknown column '.implode(', ', array_map(fn ($c) => '“'.mb_strimwidth($c, 0, 40, '…').'”', $unknown)).'. Use destination, alias, expires_at and domain.');
        }
        if (! in_array('destination', $columns, true)) {
            throw self::fail('The first row must be a header with a destination column.');
        }
        if (count($columns) !== count(array_unique($columns))) {
            throw self::fail('Each column may appear only once in the header.');
        }

        $rows = [];
        $line = 1;
        while (($cells = fgetcsv($stream, null, ',', '"', '')) !== false) {
            $line++;
            if ($cells === [null] || implode('', array_map('trim', array_map('strval', $cells))) === '') {
                continue;
            }

            if (count($rows) >= $maxRows) {
                throw self::fail('The file has more than '.$maxRows.' links. Split it into smaller files.');
            }

            $row = ['line' => $line];
            foreach (self::COLUMNS as $column) {
                $index = array_search($column, $columns, true);
                $row[$column] = $index === false ? '' : trim((string) ($cells[$index] ?? ''));
            }
            $row['extra'] = count($cells) > count($columns);
            $rows[] = $row;
        }
        fclose($stream);

        if ($rows === []) {
            throw self::fail('The file has a header but no links.');
        }

        return $rows;
    }

    private static function fail(string $message): ValidationException
    {
        return ValidationException::withMessages(['file' => $message]);
    }
}
