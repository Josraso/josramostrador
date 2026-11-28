<?php
/**
 * josramostrador - lectura y escritura de Excel (.xlsx) sin librerías externas.
 *
 * @author josra
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class JrmXlsx
{
    /**
     * Lee todas las hojas. Devuelve [nombre de hoja => [nº de fila => [nº de columna (desde 1) => valor]]].
     */
    public static function read($file)
    {
        if (!class_exists('ZipArchive')) {
            throw new Exception('El servidor no tiene la extensión zip de PHP, que hace falta para leer el Excel. Pide a tu hosting que la active.');
        }
        $zip = new ZipArchive();
        if ($zip->open($file) !== true) {
            throw new Exception('El archivo no es un Excel válido (.xlsx). Guárdalo como "Libro de Excel" e inténtalo de nuevo.');
        }
        $wb = self::xml($zip, 'xl/workbook.xml');
        $rels = self::xml($zip, 'xl/_rels/workbook.xml.rels');
        if (!$wb || !$rels) {
            $zip->close();
            throw new Exception('El Excel no tiene el formato esperado (falta el libro). Guárdalo como .xlsx desde Excel o LibreOffice.');
        }
        $targets = [];
        foreach ($rels->Relationship as $r) {
            $t = (string) $r['Target'];
            $t = ltrim($t, '/');
            if (strpos($t, 'xl/') !== 0) {
                $t = 'xl/' . $t;
            }
            $targets[(string) $r['Id']] = $t;
        }
        $shared = [];
        $ss = self::xml($zip, 'xl/sharedStrings.xml');
        if ($ss) {
            foreach ($ss->si as $si) {
                $shared[] = self::siText($si);
            }
        }
        $out = [];
        foreach ($wb->sheets->sheet as $sheet) {
            $rid = (string) $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')->id;
            if (!isset($targets[$rid])) {
                continue;
            }
            $xml = self::xml($zip, $targets[$rid]);
            if (!$xml || !isset($xml->sheetData)) {
                continue;
            }
            $rows = [];
            foreach ($xml->sheetData->row as $row) {
                $rn = (int) $row['r'];
                $cells = [];
                $auto = 0;
                foreach ($row->c as $c) {
                    $ref = (string) $c['r'];
                    $col = $ref !== '' ? self::colIndex($ref) : ++$auto;
                    $auto = $col;
                    $type = (string) $c['t'];
                    if ($type === 's') {
                        $v = isset($shared[(int) $c->v]) ? $shared[(int) $c->v] : '';
                    } elseif ($type === 'inlineStr') {
                        $v = isset($c->is) ? self::siText($c->is) : '';
                    } elseif ($type === 'b') {
                        $v = ((string) $c->v) === '1' ? 'Sí' : 'No';
                    } else {
                        $v = isset($c->v) ? (string) $c->v : '';
                    }
                    $v = trim($v);
                    if ($v !== '') {
                        $cells[$col] = $v;
                    }
                }
                if ($cells) {
                    $rows[$rn] = $cells;
                }
            }
            $out[(string) $sheet['name']] = $rows;
        }
        $zip->close();

        return $out;
    }

    protected static function xml(ZipArchive $zip, $name)
    {
        $data = $zip->getFromName($name);
        if ($data === false) {
            return null;
        }
        $prev = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($data, 'SimpleXMLElement', LIBXML_NONET);
        libxml_use_internal_errors($prev);

        return $xml ?: null;
    }

    protected static function siText($si)
    {
        if (isset($si->t)) {
            return (string) $si->t;
        }
        $s = '';
        if (isset($si->r)) {
            foreach ($si->r as $r) {
                $s .= (string) $r->t;
            }
        }

        return $s;
    }

    protected static function colIndex($ref)
    {
        $letters = preg_replace('/[^A-Z]/', '', strtoupper($ref));
        $n = 0;
        for ($i = 0, $l = strlen($letters); $i < $l; ++$i) {
            $n = $n * 26 + (ord($letters[$i]) - 64);
        }

        return $n;
    }

    protected static function colLetter($n)
    {
        $s = '';
        while ($n > 0) {
            $m = ($n - 1) % 26;
            $s = chr(65 + $m) . $s;
            $n = (int) (($n - $m) / 26);
        }

        return $s;
    }

    /* ---------------- Escritura ---------------- */

    /**
     * $sheets = [nombre => ['rows' => [nº fila => [valores]], 'widths' => [anchos], 'header' => nº de fila de cabecera, 'title' => nº fila título]]
     */
    public static function write($file, array $sheets)
    {
        if (!class_exists('ZipArchive')) {
            throw new Exception('El servidor no tiene la extensión zip de PHP, que hace falta para crear el Excel.');
        }
        $zip = new ZipArchive();
        if ($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new Exception('No se ha podido crear el archivo Excel en la carpeta temporal del servidor.');
        }
        $n = count($sheets);
        $ct = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        for ($i = 1; $i <= $n; ++$i) {
            $ct .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }
        $ct .= '</Types>';
        $zip->addFromString('[Content_Types].xml', $ct);
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');

        $wb = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';
        $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        $i = 0;
        foreach ($sheets as $name => $sheet) {
            ++$i;
            $wb .= '<sheet name="' . self::esc(Tools::substr($name, 0, 31)) . '" sheetId="' . $i . '" r:id="rId' . $i . '"/>';
            $rels .= '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
            $zip->addFromString('xl/worksheets/sheet' . $i . '.xml', self::sheetXml($sheet));
        }
        $wb .= '</sheets></workbook>';
        $rels .= '<Relationship Id="rId' . ($n + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
        $zip->addFromString('xl/workbook.xml', $wb);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $rels);
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="3"><font><sz val="10"/><name val="Arial"/></font><font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Arial"/></font><font><b/><sz val="14"/><color rgb="FF8E1B22"/><name val="Arial"/></font></fonts>'
            . '<fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF8E1B22"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFFFF6CC"/></patternFill></fill></fills>'
            . '<borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs>'
            . '<cellXfs count="4"><xf fontId="0" fillId="0" borderId="0"><alignment vertical="top" wrapText="1"/></xf>'
            . '<xf fontId="1" fillId="2" borderId="0" applyFont="1" applyFill="1"><alignment vertical="center" wrapText="1"/></xf>'
            . '<xf fontId="2" fillId="0" borderId="0" applyFont="1"/>'
            . '<xf fontId="0" fillId="3" borderId="0" applyFill="1"><alignment vertical="top" wrapText="1"/></xf></cellXfs></styleSheet>');
        $zip->close();

        return true;
    }

    protected static function sheetXml(array $sheet)
    {
        $x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
        if (!empty($sheet['widths'])) {
            $x .= '<cols>';
            foreach (array_values($sheet['widths']) as $i => $w) {
                $x .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . (float) $w . '" customWidth="1"/>';
            }
            $x .= '</cols>';
        }
        $x .= '<sheetData>';
        $header = isset($sheet['header']) ? (int) $sheet['header'] : 0;
        $title = isset($sheet['title']) ? (int) $sheet['title'] : 0;
        $fill = isset($sheet['fill']) ? $sheet['fill'] : [];
        ksort($sheet['rows']);
        foreach ($sheet['rows'] as $rn => $values) {
            $x .= '<row r="' . (int) $rn . '">';
            foreach (array_values($values) as $ci => $v) {
                if ($v === null || $v === '') {
                    continue;
                }
                $ref = self::colLetter($ci + 1) . (int) $rn;
                $s = 0;
                if ($rn === $header) {
                    $s = 1;
                } elseif ($rn === $title && $ci === 0) {
                    $s = 2;
                } elseif ($rn > $header && $header && (empty($fill) || in_array($ci + 1, $fill, true))) {
                    $s = 3;
                }
                if (is_int($v) || is_float($v)) {
                    $x .= '<c r="' . $ref . '" s="' . $s . '"><v>' . str_replace(',', '.', (string) $v) . '</v></c>';
                } else {
                    $x .= '<c r="' . $ref . '" s="' . $s . '" t="inlineStr"><is><t xml:space="preserve">' . self::esc((string) $v) . '</t></is></c>';
                }
            }
            $x .= '</row>';
        }
        $x .= '</sheetData></worksheet>';

        return $x;
    }

    protected static function esc($s)
    {
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $s);

        return htmlspecialchars($s, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
