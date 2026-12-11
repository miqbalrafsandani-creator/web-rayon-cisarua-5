<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

class XlsxReader
{
    private const MAX_ROWS = 1000;

    private const MAX_COLUMNS = 100;

    private const MAX_ENTRIES = 500;

    /** Maximum decompressed size of a single XML entry read into memory (bytes). */
    private const MAX_ENTRY_BYTES = 20 * 1024 * 1024;

    /** Maximum total decompressed size across the whole archive (bytes). */
    private const MAX_TOTAL_BYTES = 50 * 1024 * 1024;

    /** Maximum decompressed/compressed ratio tolerated for the whole archive. */
    private const MAX_RATIO = 100;

    /**
     * Read the first worksheet of an .xlsx file as a list of rows of strings.
     *
     * @return array<int, array<int, string>>
     */
    public static function read(string $path): array
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw new RuntimeException('File Excel tidak dapat dibuka.');
        }

        try {
            self::assertArchiveWithinLimits($zip, $path);

            $sharedStrings = self::sharedStrings($zip);
            $dateStyles = self::dateStyleIndexes($zip);
            $sheetPath = self::firstSheetPath($zip);
            $sheetXml = $sheetPath ? self::guardedEntry($zip, $sheetPath) : false;

            if ($sheetXml === false) {
                throw new RuntimeException('Lembar kerja tidak ditemukan di dalam file Excel.');
            }

            return self::parseSheet($sheetXml, $sharedStrings, $dateStyles);
        } finally {
            $zip->close();
        }
    }

    /**
     * Verify that a file is a structurally plausible .xlsx workbook
     * (a ZIP archive containing the workbook definition) without
     * trusting its extension or declared MIME type.
     */
    public static function isValidWorkbook(string $path): bool
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            return false;
        }

        try {
            if ($zip->numFiles === 0 || $zip->numFiles > self::MAX_ENTRIES) {
                return false;
            }

            $hasWorkbook = $zip->locateName('xl/workbook.xml') !== false;
            $hasContentTypes = $zip->locateName('[Content_Types].xml') !== false;

            return $hasWorkbook && $hasContentTypes;
        } finally {
            $zip->close();
        }
    }

    private static function assertArchiveWithinLimits(ZipArchive $zip, string $path): void
    {
        if ($zip->numFiles > self::MAX_ENTRIES) {
            throw new RuntimeException('Arsip Excel melebihi batas jumlah entri.');
        }

        $totalDecompressed = 0;

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $stat = $zip->statIndex($index);

            if ($stat === false) {
                throw new RuntimeException('Arsip Excel tidak dapat diperiksa.');
            }

            $totalDecompressed += (int) $stat['size'];

            if ($totalDecompressed > self::MAX_TOTAL_BYTES) {
                throw new RuntimeException('Arsip Excel melebihi batas ukuran dekompresi.');
            }
        }

        $compressedSize = is_file($path) ? (int) filesize($path) : 0;

        if ($compressedSize > 0 && $totalDecompressed > self::MAX_RATIO * $compressedSize) {
            throw new RuntimeException('Arsip Excel melebihi batas rasio dekompresi yang wajar.');
        }
    }

    private static function guardedEntry(ZipArchive $zip, string $name): string|false
    {
        $index = $zip->locateName($name);

        if ($index === false) {
            return false;
        }

        $stat = $zip->statIndex($index);

        if ($stat === false || (int) $stat['size'] > self::MAX_ENTRY_BYTES) {
            throw new RuntimeException('Entri XML Excel melebihi batas ukuran.');
        }

        return $zip->getFromName($name);
    }

    /**
     * @return array<int, string>
     */
    private static function sharedStrings(ZipArchive $zip): array
    {
        $xml = self::guardedEntry($zip, 'xl/sharedStrings.xml');

        if ($xml === false) {
            return [];
        }

        $document = simplexml_load_string($xml);

        if ($document === false) {
            return [];
        }

        $strings = [];

        foreach ($document->si as $item) {
            $text = '';
            foreach ($item->xpath('.//*[local-name()="t"]') ?: [] as $node) {
                $text .= (string) $node;
            }
            $strings[] = $text;
        }

        return $strings;
    }

    private static function firstSheetPath(ZipArchive $zip): ?string
    {
        $workbookXml = self::guardedEntry($zip, 'xl/workbook.xml');
        $relsXml = self::guardedEntry($zip, 'xl/_rels/workbook.xml.rels');

        if ($workbookXml !== false && $relsXml !== false) {
            $workbook = simplexml_load_string($workbookXml);
            $rels = simplexml_load_string($relsXml);

            if ($workbook !== false && $rels !== false) {
                $namespaces = $workbook->getNamespaces(true);
                $relationshipId = null;

                if (isset($workbook->sheets->sheet)) {
                    $attributes = $workbook->sheets->sheet[0]->attributes($namespaces['r'] ?? 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                    $relationshipId = (string) ($attributes['id'] ?? '');
                }

                foreach ($rels->Relationship as $relationship) {
                    if ((string) $relationship['Id'] === $relationshipId || $relationshipId === '') {
                        $target = ltrim((string) $relationship['Target'], '/');

                        return str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
                    }
                }
            }
        }

        return $zip->locateName('xl/worksheets/sheet1.xml') !== false ? 'xl/worksheets/sheet1.xml' : null;
    }

    /**
     * @return array<int, bool> cellXfs index => is-date-format
     */
    private static function dateStyleIndexes(ZipArchive $zip): array
    {
        $xml = self::guardedEntry($zip, 'xl/styles.xml');

        if ($xml === false) {
            return [];
        }

        $document = simplexml_load_string($xml);

        if ($document === false) {
            return [];
        }

        $customFormats = [];
        if (isset($document->numFmts->numFmt)) {
            foreach ($document->numFmts->numFmt as $format) {
                $customFormats[(int) $format['numFmtId']] = (string) $format['formatCode'];
            }
        }

        $dateIds = array_flip([14, 15, 16, 17, 18, 19, 20, 21, 22, 27, 28, 29, 30, 31, 32, 33, 34, 35, 36, 50, 57]);
        $styles = [];

        if (isset($document->cellXfs->xf)) {
            foreach ($document->cellXfs->xf as $index => $xf) {
                $formatId = (int) $xf['numFmtId'];
                $code = strtolower($customFormats[$formatId] ?? '');
                $styles[$index] = isset($dateIds[$formatId])
                    || str_contains($code, 'yyyy')
                    || str_contains($code, 'dd')
                    || str_contains($code, 'yy/m')
                    || str_contains($code, 'h:mm');
            }
        }

        return $styles;
    }

    /**
     * @param  array<int, string>  $sharedStrings
     * @param  array<int, bool>  $dateStyles
     * @return array<int, array<int, string>>
     */
    private static function parseSheet(string $xml, array $sharedStrings, array $dateStyles): array
    {
        $document = simplexml_load_string($xml);

        if ($document === false || ! isset($document->sheetData->row)) {
            return [];
        }

        $rows = [];

        foreach ($document->sheetData->row as $rowNode) {
            if (count($rows) >= self::MAX_ROWS) {
                break;
            }

            $row = [];

            foreach ($rowNode->c as $cell) {
                if (count($row) >= self::MAX_COLUMNS) {
                    break;
                }

                $reference = (string) $cell['r'];
                $column = $reference !== '' ? self::columnIndex($reference) : count($row);
                $column = min($column, self::MAX_COLUMNS - 1);

                $row[$column] = self::cellValue($cell, $sharedStrings, $dateStyles);
            }

            $width = $row === [] ? 0 : max(array_keys($row)) + 1;
            $normalized = [];

            for ($index = 0; $index < $width; $index++) {
                $normalized[] = $row[$index] ?? '';
            }

            $rows[] = $normalized;
        }

        $maxWidth = max(array_map('count', $rows) ?: [0]);

        return array_map(
            fn (array $row) => array_pad($row, $maxWidth, ''),
            $rows,
        );
    }

    /**
     * @param  array<int, string>  $sharedStrings
     * @param  array<int, bool>  $dateStyles
     */
    private static function cellValue(mixed $cell, array $sharedStrings, array $dateStyles): string
    {
        $type = (string) $cell['t'];
        $styleIndex = (int) ($cell['s'] ?? 0);

        if ($type === 'inlineStr') {
            $text = '';
            foreach ($cell->xpath('.//*[local-name()="t"]') ?: [] as $node) {
                $text .= (string) $node;
            }

            return $text;
        }

        $value = isset($cell->v) ? (string) $cell->v : '';

        if ($type === 's') {
            return $sharedStrings[(int) $value] ?? '';
        }

        if ($type === 'b') {
            return $value === '1' ? 'TRUE' : 'FALSE';
        }

        if ($type === '' && ($dateStyles[$styleIndex] ?? false) && is_numeric($value)) {
            return self::excelDate((float) $value);
        }

        if ($type === '' && is_numeric($value)) {
            $number = (float) $value;

            return floor($number) === $number && abs($number) < 1e15
                ? (string) (int) $number
                : rtrim(rtrim($value, '0'), '.');
        }

        return $value;
    }

    private static function columnIndex(string $reference): int
    {
        preg_match('/^([A-Z]+)/', $reference, $matches);
        $letters = $matches[1] ?? 'A';
        $index = 0;

        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return max(0, $index - 1);
    }

    private static function excelDate(float $serial): string
    {
        // Excel's day zero, accounting for the fictitious 1900-02-29.
        $timestamp = (int) round(($serial - 25569) * 86400);

        return $timestamp > 0 ? date('Y-m-d H:i', $timestamp) : '';
    }
}
