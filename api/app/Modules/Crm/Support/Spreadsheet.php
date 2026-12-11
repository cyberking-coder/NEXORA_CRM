<?php

declare(strict_types=1);

namespace App\Modules\Crm\Support;

use App\Modules\Crm\Models\File;
use Closure;
use DateTimeInterface;
use Generator;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

/** Reads CSV / XLSX uploads row by row and writes CSV / XLSX files, streaming both ways. */
final class Spreadsheet
{
    /**
     * Each row as a list of trimmed strings; the first sheet only for XLSX.
     *
     * @return Generator<int, list<string>>
     */
    public static function rows(File $file): Generator
    {
        $local = self::localCopy($file);
        try {
            $extension = strtolower(pathinfo($file->path, PATHINFO_EXTENSION));
            if ($extension === 'xlsx') {
                $reader = new XlsxReader;
            } else {
                $options = new CsvOptions;
                $options->FIELD_DELIMITER = self::sniffDelimiter($local);
                $reader = new CsvReader($options);
            }
            $reader->open($local);
            try {
                foreach ($reader->getSheetIterator() as $sheet) {
                    $index = 0;
                    foreach ($sheet->getRowIterator() as $row) {
                        yield $index++ => self::strings($row);
                    }
                    break;
                }
            } finally {
                $reader->close();
            }
        } finally {
            @unlink($local);
        }
    }

    /**
     * Write rows to a temporary file in the given format; returns its path.
     *
     * @param  list<string>  $header
     * @param  Closure(Closure(list<string|int|float|null>): void): void  $produce
     */
    public static function write(string $format, array $header, Closure $produce): string
    {
        $path = tempnam(sys_get_temp_dir(), 'nxr-sheet-').'.'.$format;
        if ($format === 'xlsx') {
            $writer = new XlsxWriter;
            $writer->openToFile($path);
            $writer->addRow(Row::fromValues($header));
            $produce(function (array $values) use ($writer): void {
                $writer->addRow(Row::fromValues(array_map(self::safeCell(...), $values)));
            });
            $writer->close();

            return $path;
        }
        $handle = fopen($path, 'w') ?: throw new \RuntimeException('Cannot write a temporary file');
        fwrite($handle, "\xEF\xBB\xBF"); // so Excel opens UTF-8 (₹, Hindi names) correctly
        fputcsv($handle, $header, ',', '"', '');
        $produce(function (array $values) use ($handle): void {
            fputcsv($handle, array_map(self::safeCell(...), $values), ',', '"', '');
        });
        fclose($handle);

        return $path;
    }

    /** Cells starting with = + - @ are formulas in spreadsheet apps: prefix them (CSV injection). */
    public static function safeCell(mixed $value): string|int|float|null
    {
        if (is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) && ! is_numeric($value)) {
            return "'".$value;
        }

        return is_bool($value) ? ($value ? 'Yes' : 'No') : $value;
    }

    private static function localCopy(File $file): string
    {
        $local = tempnam(sys_get_temp_dir(), 'nxr-import-');
        $in = Files::filesystem($file)->readStream($file->path) ?? throw new \RuntimeException('The upload is missing');
        $out = fopen($local, 'w') ?: throw new \RuntimeException('Cannot write a temporary file');
        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);

        return $local;
    }

    /** Comma, semicolon (European Excel) or tab, whichever the header row uses most. */
    private static function sniffDelimiter(string $path): string
    {
        $handle = fopen($path, 'r');
        $line = $handle === false ? '' : (string) fgets($handle);
        if ($handle !== false) {
            fclose($handle);
        }
        $counts = [',' => substr_count($line, ','), ';' => substr_count($line, ';'), "\t" => substr_count($line, "\t")];
        arsort($counts);

        return (string) array_key_first($counts);
    }

    /** @return list<string> */
    private static function strings(Row $row): array
    {
        $out = [];
        foreach ($row->toArray() as $value) {
            $out[] = match (true) {
                $value instanceof DateTimeInterface => $value->format('Y-m-d'),
                is_bool($value) => $value ? 'true' : 'false',
                $value === null => '',
                $value instanceof \DateInterval => $value->format('%H:%I:%S'),
                default => trim((string) $value),
            };
        }
        // Strip a UTF-8 BOM from the first header cell.
        if (isset($out[0])) {
            $out[0] = preg_replace('/^\xEF\xBB\xBF/', '', $out[0]) ?? $out[0];
        }

        return $out;
    }
}
