<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * A small Excel (.xlsx) writer: one or more sheets of plain rows, a bold
 * frozen header row with filter arrows, numbers kept as numbers, column
 * widths that fit, and bold rows for subtotals and totals.
 * No extra package (works on shared hosting with the zip extension).
 */
final class Xlsx
{
    /** @var list<array{name: string, rows: list<list<scalar|null>>, bold: list<int>, filter: bool}> */
    private array $sheets = [];

    /**
     * @param  list<list<scalar|null>>  $rows  first row = column titles
     * @param  list<int>  $bold  indexes of rows to show in bold (subtotals, totals)
     * @param  bool  $filter  filter arrows on the title row
     */
    public function sheet(string $name, array $rows, array $bold = [], bool $filter = true): self
    {
        $name = mb_substr(preg_replace('/[\[\]\*\?\/\\\\:]/', ' ', $name) ?: 'Sheet', 0, 31);
        $this->sheets[] = ['name' => $name, 'rows' => $rows, 'bold' => $bold, 'filter' => $filter];

        return $this;
    }

    /** Writes the workbook and returns its path (a temporary file). */
    public function save(): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('The server is missing the PHP zip extension.');
        }
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);

        $sheets = $this->sheets ?: [['name' => 'Sheet1', 'rows' => [], 'bold' => [], 'filter' => false]];
        $overrides = '';
        $wbSheets = '';
        $rels = '';
        foreach ($sheets as $i => $sheet) {
            $n = $i + 1;
            $zip->addFromString("xl/worksheets/sheet{$n}.xml", $this->sheetXml($sheet['rows'], $sheet['bold'], $sheet['filter']));
            $overrides .= "<Override PartName=\"/xl/worksheets/sheet{$n}.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
            $wbSheets .= '<sheet name="'.self::esc($sheet['name'])."\" sheetId=\"{$n}\" r:id=\"rId{$n}\"/>";
            $rels .= "<Relationship Id=\"rId{$n}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet{$n}.xml\"/>";
        }
        $styleId = count($sheets) + 1;
        $rels .= "<Relationship Id=\"rId{$styleId}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles\" Target=\"styles.xml\"/>";

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'.$overrides.'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'.$wbSheets.'</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels.'</Relationships>');
        // Style 0 normal, 1 bold header with a fill, 2 money (0.00), 3 bold, 4 bold money.
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts count="1"><numFmt numFmtId="164" formatCode="#,##0.00"/></numFmts><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFF9E26B"/></patternFill></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="5"><xf/><xf fontId="1" fillId="2" applyFont="1" applyFill="1"/><xf numFmtId="164" applyNumberFormat="1"/><xf fontId="1" applyFont="1"/><xf numFmtId="164" fontId="1" applyNumberFormat="1" applyFont="1"/></cellXfs></styleSheet>');
        $zip->close();

        return $path;
    }

    /**
     * @param  list<list<scalar|null>>  $rows
     * @param  list<int>  $boldRows
     */
    private function sheetXml(array $rows, array $boldRows = [], bool $filter = false): string
    {
        $widths = [];
        $data = '';
        $bold = array_flip($boldRows);
        $lastCol = 0;
        foreach ($rows as $r => $row) {
            $data .= '<row r="'.($r + 1).'">';
            $isBold = isset($bold[$r]);
            foreach (array_values($row) as $c => $value) {
                $ref = self::col($c).($r + 1);
                $lastCol = max($lastCol, $c);
                $widths[$c] = max($widths[$c] ?? 8, min(60, mb_strlen((string) $value) + 2));
                if ($value === null || $value === '') {
                    continue;
                }
                if ($r > 0 && (is_int($value) || is_float($value))) {
                    $style = match (true) {
                        is_float($value) && $isBold => ' s="4"', is_float($value) => ' s="2"', $isBold => ' s="3"', default => ''
                    };
                    $data .= "<c r=\"{$ref}\"{$style}><v>{$value}</v></c>";
                } else {
                    // Text is never read as a formula (=, +, -, @ at the start).
                    $text = (string) $value;
                    $style = $r === 0 ? ' s="1"' : ($isBold ? ' s="3"' : '');
                    $data .= "<c r=\"{$ref}\" t=\"inlineStr\"{$style}><is><t xml:space=\"preserve\">".self::esc($text).'</t></is></c>';
                }
            }
            $data .= '</row>';
        }
        $cols = '';
        foreach ($widths as $c => $w) {
            $cols .= '<col min="'.($c + 1).'" max="'.($c + 1)."\" width=\"{$w}\" customWidth=\"1\"/>";
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            .($cols ? "<cols>{$cols}</cols>" : '').'<sheetData>'.$data.'</sheetData>'
            .($filter && count($rows) > 1 ? '<autoFilter ref="A1:'.self::col($lastCol).count($rows).'"/>' : '').'</worksheet>';
    }

    private static function col(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26).$s;
        }

        return $s;
    }

    private static function esc(string $v): string
    {
        // Drop characters XML cannot hold.
        $v = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $v) ?? '';

        return htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
