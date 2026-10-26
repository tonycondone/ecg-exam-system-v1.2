<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;

/**
 * Just enough of the Excel (.xlsx) format to read the first worksheet as
 * rows of text, and to write a simple sheet (the downloadable templates).
 * No extension or library needed; see ZipFile.
 *
 * Reading gives every cell as text: numbers as Excel shows them without
 * formatting (a phone number typed as a number loses its leading 0, which is
 * why the template formats every column as text), booleans as TRUE/FALSE,
 * and dates as Excel's serial number.
 */
class Xlsx
{
    private const MAIN_NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const REL_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const PKG_REL_NS = 'http://schemas.openxmlformats.org/package/2006/relationships';

    /** Refuse workbooks whose XML would unpack to more than this (zip bombs). */
    private const MAX_XML_BYTES = 30 * 1024 * 1024;

    /**
     * The first worksheet's rows, keyed by Excel row number (1-based), each a
     * list of cell texts from column A. Empty rows are left out.
     *
     * @return array<int, list<string>>
     */
    public static function rows(string $path): array
    {
        try {
            $files = ZipFile::read(
                $path,
                fn (string $name) => str_starts_with($name, 'xl/') && str_ends_with($name, '.xml') || $name === 'xl/_rels/workbook.xml.rels',
                self::MAX_XML_BYTES,
            );
        } catch (RuntimeException $e) {
            throw new RuntimeException(match ($e->getCode()) {
                ZipFile::TOO_LARGE => 'This workbook is too large to read.',
                ZipFile::CORRUPT => 'This workbook could not be unpacked. Save it again as .xlsx and retry.',
                default => 'This file is not an Excel (.xlsx) workbook. Save it as .xlsx and try again.',
            });
        }

        $sheet = $files[self::firstSheetPath($files)] ?? null;
        if ($sheet === null) {
            throw new RuntimeException('This file is not an Excel (.xlsx) workbook. Save it as .xlsx and try again.');
        }

        $shared = isset($files['xl/sharedStrings.xml']) ? self::sharedStrings($files['xl/sharedStrings.xml']) : [];

        $xpath = self::xpath($sheet);
        $rows = [];
        foreach ($xpath->query('//m:sheetData/m:row') as $index => $row) {
            /** @var DOMElement $row */
            $number = (int) ($row->getAttribute('r') ?: $index + 1);
            $cells = [];
            $next = 0;
            foreach ($xpath->query('./m:c', $row) as $cell) {
                /** @var DOMElement $cell */
                $column = $cell->hasAttribute('r') ? self::columnIndex($cell->getAttribute('r')) : $next;
                $cells[$column] = self::cellText($xpath, $cell, $shared);
                $next = $column + 1;
            }
            if ($cells === [] || implode('', $cells) === '') {
                continue;
            }

            $line = array_fill(0, max(array_keys($cells)) + 1, '');
            foreach ($cells as $column => $text) {
                $line[$column] = $text;
            }
            $rows[$number] = $line;
        }

        return $rows;
    }

    /**
     * A one-sheet workbook: the first row bold, every column formatted as
     * text (so phone numbers keep their leading 0), except cells given as
     * int or float, which are written as numbers.
     *
     * @param list<list<string|int|float>> $rows
     * @param list<int>                    $widths column widths in characters
     */
    public static function build(array $rows, array $widths = [], string $sheetName = 'Sheet1'): string
    {
        $cols = '';
        foreach ($widths as $i => $width) {
            $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . (int) $width . '" style="1" customWidth="1"/>';
        }

        $data = '';
        foreach (array_values($rows) as $r => $row) {
            $data .= '<row r="' . ($r + 1) . '">';
            foreach (array_values($row) as $c => $value) {
                $ref = self::columnName($c) . ($r + 1);
                // Numbers stay numbers (Excel can sum and sort them); everything else is text.
                $data .= is_int($value) || is_float($value)
                    ? '<c r="' . $ref . '" s="0"><v>' . $value . '</v></c>'
                    : '<c r="' . $ref . '" t="inlineStr" s="' . ($r === 0 ? 2 : 1) . '">'
                        . '<is><t xml:space="preserve">' . htmlspecialchars((string) $value, ENT_XML1) . '</t></is></c>';
            }
            $data .= '</row>';
        }

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';

        return ZipFile::build([
            '[Content_Types].xml' => $xml
                . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
                . '</Types>',
            '_rels/.rels' => $xml
                . '<Relationships xmlns="' . self::PKG_REL_NS . '">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                . '</Relationships>',
            'xl/_rels/workbook.xml.rels' => $xml
                . '<Relationships xmlns="' . self::PKG_REL_NS . '">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
                . '</Relationships>',
            'xl/workbook.xml' => $xml
                . '<workbook xmlns="' . self::MAIN_NS . '" xmlns:r="' . self::REL_NS . '">'
                . '<sheets><sheet name="' . htmlspecialchars($sheetName, ENT_XML1) . '" sheetId="1" r:id="rId1"/></sheets>'
                . '</workbook>',
            // Style 0: default. 1: text (number format 49, "@"). 2: text, bold.
            'xl/styles.xml' => $xml
                . '<styleSheet xmlns="' . self::MAIN_NS . '">'
                . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
                . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
                . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
                . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
                . '<cellXfs count="3">'
                . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
                . '<xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
                . '<xf numFmtId="49" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/>'
                . '</cellXfs>'
                . '</styleSheet>',
            'xl/worksheets/sheet1.xml' => $xml
                . '<worksheet xmlns="' . self::MAIN_NS . '">'
                . ($cols !== '' ? '<cols>' . $cols . '</cols>' : '')
                . '<sheetData>' . $data . '</sheetData>'
                . '</worksheet>',
        ]);
    }

    /**
     * The first sheet in the workbook's tab order, via the workbook's
     * relationships (it isn't always sheet1.xml).
     *
     * @param array<string, string> $files
     */
    private static function firstSheetPath(array $files): string
    {
        $fallback = 'xl/worksheets/sheet1.xml';
        if (! isset($files['xl/workbook.xml'], $files['xl/_rels/workbook.xml.rels'])) {
            return $fallback;
        }

        $workbook = self::xpath($files['xl/workbook.xml']);
        $workbook->registerNamespace('r', self::REL_NS);
        $id = $workbook->query('//m:sheets/m:sheet/@r:id')->item(0)?->nodeValue;

        $rels = self::xpath($files['xl/_rels/workbook.xml.rels']);
        $rels->registerNamespace('p', self::PKG_REL_NS);
        foreach ($rels->query('//p:Relationship') as $rel) {
            /** @var DOMElement $rel */
            if ($rel->getAttribute('Id') === $id) {
                $target = ltrim($rel->getAttribute('Target'), '/');

                return str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
            }
        }

        return $fallback;
    }

    /**
     * @return list<string>
     */
    private static function sharedStrings(string $xml): array
    {
        $xpath = self::xpath($xml);
        $strings = [];
        foreach ($xpath->query('//m:sst/m:si') as $si) {
            // Plain (<t>) or rich text (several <r><t> runs); skip phonetic hints.
            $text = '';
            foreach ($xpath->query('./m:t | ./m:r/m:t', $si) as $t) {
                $text .= $t->textContent;
            }
            $strings[] = $text;
        }

        return $strings;
    }

    /**
     * @param list<string> $shared
     */
    private static function cellText(DOMXPath $xpath, DOMElement $cell, array $shared): string
    {
        $type = $cell->getAttribute('t');
        if ($type === 'inlineStr') {
            $text = '';
            foreach ($xpath->query('./m:is/m:t | ./m:is/m:r/m:t', $cell) as $t) {
                $text .= $t->textContent;
            }

            return trim($text);
        }

        $value = $xpath->query('./m:v', $cell)->item(0)?->textContent ?? '';

        return trim(match ($type) {
            's' => $shared[(int) $value] ?? '',
            'b' => $value === '1' ? 'TRUE' : 'FALSE',
            'str', 'e' => $value,
            default => self::number($value),
        });
    }

    /**
     * Excel stores long numbers like 233241234567 as "2.33241234567E+11".
     */
    private static function number(string $value): string
    {
        if (is_numeric($value) && stripos($value, 'e') !== false && (float) $value == floor((float) $value)) {
            return sprintf('%.0f', (float) $value);
        }

        return $value;
    }

    /**
     * "C7" -> 2.
     */
    private static function columnIndex(string $reference): int
    {
        $letters = strtoupper(preg_replace('/[^A-Za-z]/', '', $reference));
        $index = 0;
        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return max(0, $index - 1);
    }

    /**
     * 2 -> "C".
     */
    private static function columnName(int $index): string
    {
        $name = '';
        for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $name = chr(65 + ($n - 1) % 26) . $name;
        }

        return $name;
    }

    private static function xpath(string $xml): DOMXPath
    {
        $dom = new DOMDocument;
        // LIBXML_NONET: never fetch anything from the network while parsing.
        if (! @$dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT)) {
            throw new RuntimeException('This workbook could not be read. Save it again as .xlsx and retry.');
        }
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('m', self::MAIN_NS);

        return $xpath;
    }
}
