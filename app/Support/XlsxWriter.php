<?php

namespace App\Support;

use DateTimeInterface;
use ZipArchive;

class XlsxWriter
{
    /**
     * Build a minimal, valid .xlsx workbook (stored, uncompressed) with a
     * styled header row, borders and auto-sized columns.
     *
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, mixed>>  $rows
     */
    public static function content(array $headers, array $rows): string
    {
        $headers = array_values($headers);
        $rows = array_map('array_values', $rows);
        $columnCount = count($headers);

        $widths = [];
        foreach ($headers as $index => $header) {
            $widths[$index] = mb_strlen((string) $header);
        }
        foreach ($rows as $row) {
            foreach ($row as $index => $value) {
                $widths[$index] = max($widths[$index] ?? 0, mb_strlen(self::stringify($value)));
            }
        }
        $widths = array_map(fn (int $width) => max(12, min(48, $width + 2)), $widths);

        $cols = '';
        foreach ($widths as $index => $width) {
            $cols .= '<col min="'.($index + 1).'" max="'.($index + 1).'" width="'.$width.'" customWidth="1"/>';
        }

        $sheetData = '<row r="1" ht="30" customHeight="1">';
        foreach ($headers as $index => $header) {
            $sheetData .= self::cell($index, 1, (string) $header, 1, true);
        }
        $sheetData .= '</row>';

        $rowNumber = 1;
        foreach ($rows as $row) {
            $rowNumber++;
            $sheetData .= '<row r="'.$rowNumber.'">';
            for ($index = 0; $index < $columnCount; $index++) {
                $sheetData .= self::cell($index, $rowNumber, $row[$index] ?? null, 2, false);
            }
            $sheetData .= '</row>';
        }

        $lastColumn = self::columnLetter(max(0, $columnCount - 1));
        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<dimension ref="A1:'.$lastColumn.$rowNumber.'"/>'
            .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/><selection pane="bottomLeft" activeCell="A2" sqref="A2"/></sheetView></sheetViews>'
            .'<sheetFormatPr defaultRowHeight="15"/>'
            .'<cols>'.$cols.'</cols>'
            .'<sheetData>'.$sheetData.'</sheetData>'
            .'<autoFilter ref="A1:'.$lastColumn.'1"/>'
            .'</worksheet>';

        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2">'
            .'<font><sz val="11"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="3">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF2C6B4C"/><bgColor indexed="64"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="2">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border><left style="thin"><color rgb="FFD9DEE5"/></left><right style="thin"><color rgb="FFD9DEE5"/></right><top style="thin"><color rgb="FFD9DEE5"/></top><bottom style="thin"><color rgb="FFD9DEE5"/></bottom><diagonal/></border>'
            .'</borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="3">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>'
            .'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';

        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="Data" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';

        $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';

        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';

        $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';

        $zip = new ZipArchive;
        $temporaryPath = tempnam(sys_get_temp_dir(), 'rayonku-xlsx-');
        $zip->open($temporaryPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        foreach ([
            '[Content_Types].xml' => $contentTypes,
            '_rels/.rels' => $rels,
            'xl/workbook.xml' => $workbook,
            'xl/_rels/workbook.xml.rels' => $workbookRels,
            'xl/styles.xml' => $styles,
            'xl/worksheets/sheet1.xml' => $sheet,
        ] as $name => $contents) {
            $zip->addFromString($name, $contents);
            $zip->setCompressionName($name, ZipArchive::CM_STORE);
        }

        $zip->close();
        $content = file_get_contents($temporaryPath);
        unlink($temporaryPath);

        return $content === false ? '' : $content;
    }

    private static function cell(int $columnIndex, int $rowNumber, mixed $value, int $style, bool $isHeader): string
    {
        $reference = self::columnLetter($columnIndex).$rowNumber;

        if ($value === null || $value === '') {
            return '<c r="'.$reference.'" s="'.$style.'"/>';
        }

        if ($value instanceof DateTimeInterface) {
            $value = $value->format('Y-m-d');
        }

        if (is_bool($value)) {
            return '<c r="'.$reference.'" s="'.$style.'"><v>'.($value ? '1' : '0').'</v></c>';
        }

        if (is_int($value) || is_float($value)) {
            return '<c r="'.$reference.'" s="'.$style.'"><v>'.$value.'</v></c>';
        }

        $stringValue = (string) $value;

        // Keep leading-zero identifiers such as NIS as text.
        if (! $isHeader && preg_match('/^-?(0|[1-9]\d*)(\.\d+)?$/', $stringValue)) {
            return '<c r="'.$reference.'" s="'.$style.'"><v>'.$stringValue.'</v></c>';
        }

        $escaped = htmlspecialchars($stringValue, ENT_XML1, 'UTF-8');
        $preserve = ($stringValue !== trim($stringValue)) ? ' xml:space="preserve"' : '';

        return '<c r="'.$reference.'" s="'.$style.'" t="inlineStr"><is><t'.$preserve.'>'.$escaped.'</t></is></c>';
    }

    private static function stringify(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return is_scalar($value) ? (string) $value : '';
    }

    private static function columnLetter(int $index): string
    {
        $letter = '';
        $number = $index + 1;

        while ($number > 0) {
            $remainder = ($number - 1) % 26;
            $letter = chr(65 + $remainder).$letter;
            $number = intdiv($number - 1, 26);
        }

        return $letter === '' ? 'A' : $letter;
    }
}
