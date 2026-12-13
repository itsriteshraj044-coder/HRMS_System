<?php

namespace App\Support\Spreadsheet;

use RuntimeException;
use ZipArchive;

/**
 * Minimal, dependency-free XLSX reader and writer (Office Open XML).
 * Reads the first worksheet (shared strings, inline strings, numbers,
 * booleans; date-formatted serials become Y-m-d / Y-m-d H:i:s). Writes a
 * single sheet with a bold header row. Formulas are never written.
 */
final class Xlsx
{
    public const MAX_ROWS = 20000;

    /** @return list<list<string>> rows of cell strings */
    public static function read(string $path): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('ext-zip is required to read XLSX files.');
        }
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Not a valid XLSX file.');
        }
        $shared = [];
        if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
            $sst = self::xml($xml);
            foreach ($sst->si as $si) {
                $shared[] = self::text($si);
            }
        }
        $dateStyles = self::dateStyles($zip);
        $sheetPath = self::firstSheetPath($zip);
        $sheetXml = $zip->getFromName($sheetPath);
        $zip->close();
        if ($sheetXml === false) {
            throw new RuntimeException('The workbook has no worksheet.');
        }
        $sheet = self::xml($sheetXml);
        $rows = [];
        foreach ($sheet->sheetData->row ?? [] as $row) {
            $out = [];
            foreach ($row->c as $c) {
                $ref = (string) $c['r'];
                $col = self::columnIndex(preg_replace('/\d+/', '', $ref) ?: 'A');
                $type = (string) $c['t'];
                $raw = isset($c->v) ? (string) $c->v : '';
                $value = match ($type) {
                    's' => $shared[(int) $raw] ?? '',
                    'inlineStr' => self::text($c->is),
                    'b' => $raw === '1' ? 'TRUE' : 'FALSE',
                    'str', 'e' => $raw,
                    default => ($raw !== '' && in_array((int) $c['s'], $dateStyles, true) && is_numeric($raw)) ? self::serialToDate((float) $raw) : $raw,
                };
                $out[$col] = $value;
            }
            if ($out === []) {
                continue;
            }
            $max = max(array_keys($out));
            $line = [];
            for ($i = 0; $i <= $max; $i++) {
                $line[] = (string) ($out[$i] ?? '');
            }
            $rows[] = $line;
            if (count($rows) > self::MAX_ROWS) {
                throw new RuntimeException('Too many rows.');
            }
        }

        return $rows;
    }

    /** @param list<list<scalar|null>> $rows first row = header */
    public static function write(array $rows, string $sheetName = 'Sheet1'): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;
        $zip->open($tmp, ZipArchive::OVERWRITE);
        $esc = fn ($v) => htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $sheetName = mb_substr(preg_replace('/[\\\\\/?*\[\]:]/', ' ', $sheetName), 0, 31);

        $data = '';
        foreach (array_values($rows) as $r => $row) {
            $data .= '<row r="'.($r + 1).'">';
            foreach (array_values($row) as $c => $value) {
                $ref = self::columnName($c).($r + 1);
                $style = $r === 0 ? ' s="1"' : '';
                if (is_int($value) || is_float($value)) {
                    $data .= '<c r="'.$ref.'"'.$style.'><v>'.$value.'</v></c>';
                } else {
                    // Inline strings; values are never interpreted as formulas.
                    $data .= '<c r="'.$ref.'" t="inlineStr"'.$style.'><is><t xml:space="preserve">'.$esc((string) $value).'</t></is></c>';
                }
            }
            $data .= '</row>';
        }
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="'.$esc($sheetName).'" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="1"><fill><patternFill patternType="none"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="2"><xf fontId="0"/><xf fontId="1" applyFont="1"/></cellXfs></styleSheet>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$data.'</sheetData></worksheet>');
        $zip->close();
        $content = (string) file_get_contents($tmp);
        @unlink($tmp);

        return $content;
    }

    public static function columnIndex(string $letters): int
    {
        $n = 0;
        foreach (str_split(strtoupper($letters)) as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }

        return $n - 1;
    }

    public static function columnName(int $index): string
    {
        $name = '';
        for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $name = chr(65 + (($n - 1) % 26)).$name;
        }

        return $name;
    }

    private static function xml(string $xml): \SimpleXMLElement
    {
        // No external entities: LIBXML_NONET, and DTDs are rejected.
        if (stripos($xml, '<!DOCTYPE') !== false) {
            throw new RuntimeException('Invalid spreadsheet XML.');
        }
        $el = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        if ($el === false) {
            throw new RuntimeException('Invalid spreadsheet XML.');
        }

        return $el;
    }

    private static function text(\SimpleXMLElement $node): string
    {
        if (isset($node->t)) {
            return (string) $node->t;
        }
        $s = '';
        foreach ($node->r as $run) {
            $s .= (string) $run->t;
        }

        return $s;
    }

    private static function firstSheetPath(ZipArchive $zip): string
    {
        $wb = $zip->getFromName('xl/workbook.xml');
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($wb !== false && $rels !== false) {
            $wbx = self::xml($wb);
            $wbx->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $sheets = $wbx->xpath('//m:sheets/m:sheet');
            if ($sheets) {
                $rid = (string) $sheets[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
                foreach (self::xml($rels)->Relationship as $rel) {
                    if ((string) $rel['Id'] === $rid) {
                        $target = ltrim((string) $rel['Target'], '/');

                        return str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
                    }
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    /** @return list<int> cellXfs indexes that use a date/time number format */
    private static function dateStyles(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/styles.xml');
        if ($xml === false) {
            return [];
        }
        $styles = self::xml($xml);
        $custom = [];
        foreach ($styles->numFmts->numFmt ?? [] as $f) {
            $code = strtolower((string) $f['formatCode']);
            if (preg_match('/(^|[^"\\\\])[dmyhs]/', preg_replace('/"[^"]*"|\[[^\]]*\]/', '', $code))) {
                $custom[] = (int) $f['numFmtId'];
            }
        }
        $builtIn = array_merge(range(14, 22), range(45, 47));
        $out = [];
        $i = 0;
        foreach ($styles->cellXfs->xf ?? [] as $xf) {
            $id = (int) $xf['numFmtId'];
            if (in_array($id, $builtIn, true) || in_array($id, $custom, true)) {
                $out[] = $i;
            }
            $i++;
        }

        return $out;
    }

    private static function serialToDate(float $serial): string
    {
        $days = (int) floor($serial);
        $seconds = (int) round(($serial - $days) * 86400);
        $date = (new \DateTimeImmutable('1899-12-30', new \DateTimeZone('UTC')))->modify("+{$days} days")->modify("+{$seconds} seconds");

        return $seconds === 0 ? $date->format('Y-m-d') : $date->format('Y-m-d H:i:s');
    }
}
