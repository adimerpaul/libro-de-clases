<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * Escritor mínimo de planillas .xlsx (Office Open XML) sin dependencias: una hoja,
 * texto y números, celdas combinadas, anchos de columna y un set fijo de estilos.
 *
 * Filas: [[valor, estilo], …] o valores sueltos (estilo 0). null = celda vacía con estilo.
 */
class Xlsx
{
    // Estilos (índices de cellXfs en styles.xml)
    public const NORMAL = 0;

    public const TITULO = 1;

    public const ENCABEZADO = 2;

    public const CENTRO = 3;

    public const IZQUIERDA = 4;

    public const FINDE = 5;

    public const AUSENTE = 6;

    public const TOTAL = 7;

    public const NEGRITA = 8;

    public const ATRASO = 9;

    private array $filas = [];

    private array $combinadas = [];

    private array $anchos = [];

    public function __construct(private string $hoja = 'Hoja1') {}

    public function fila(array $celdas, ?float $alto = null): static
    {
        $this->filas[] = ['celdas' => $celdas, 'alto' => $alto];

        return $this;
    }

    /** Combina un rango, con filas y columnas desde 1: combinar(1, 1, 1, 10) = A1:J1. */
    public function combinar(int $fila1, int $col1, int $fila2, int $col2): static
    {
        $this->combinadas[] = self::ref($fila1, $col1).':'.self::ref($fila2, $col2);

        return $this;
    }

    /** Ancho de una columna (desde 1) en caracteres. */
    public function ancho(int $col, float $ancho): static
    {
        $this->anchos[$col] = $ancho;

        return $this;
    }

    public function filaActual(): int
    {
        return count($this->filas);
    }

    public static function columna(int $n): string
    {
        $s = '';
        while ($n > 0) {
            $m = ($n - 1) % 26;
            $s = chr(65 + $m).$s;
            $n = intdiv($n - 1, 26);
        }

        return $s;
    }

    public static function ref(int $fila, int $col): string
    {
        return self::columna($col).$fila;
    }

    /** Contenido binario del .xlsx */
    public function generar(): string
    {
        $ruta = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;
        if ($zip->open($ruta, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo crear la planilla.');
        }
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="'.self::xml(mb_substr($this->hoja, 0, 31)).'" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/styles.xml', self::estilos());
        $zip->addFromString('xl/worksheets/sheet1.xml', $this->hojaXml());
        $zip->close();

        $contenido = file_get_contents($ruta);
        @unlink($ruta);

        return $contenido;
    }

    private function hojaXml(): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetViews><sheetView workbookViewId="0" showGridLines="0"/></sheetViews>';

        if ($this->anchos) {
            ksort($this->anchos);
            $xml .= '<cols>';
            foreach ($this->anchos as $col => $ancho) {
                $xml .= '<col min="'.$col.'" max="'.$col.'" width="'.$ancho.'" customWidth="1"/>';
            }
            $xml .= '</cols>';
        }

        $xml .= '<sheetData>';
        foreach ($this->filas as $i => $fila) {
            $r = $i + 1;
            $xml .= '<row r="'.$r.'"'.($fila['alto'] ? ' ht="'.$fila['alto'].'" customHeight="1"' : '').'>';
            foreach (array_values($fila['celdas']) as $j => $celda) {
                [$valor, $estilo] = is_array($celda) ? array_pad($celda, 2, 0) : [$celda, 0];
                $ref = self::ref($r, $j + 1);
                if ($valor === null || $valor === '') {
                    $xml .= $estilo ? '<c r="'.$ref.'" s="'.$estilo.'"/>' : '';
                } elseif (is_int($valor) || is_float($valor)) {
                    $xml .= '<c r="'.$ref.'" s="'.$estilo.'"><v>'.$valor.'</v></c>';
                } else {
                    $xml .= '<c r="'.$ref.'" s="'.$estilo.'" t="inlineStr"><is><t xml:space="preserve">'.self::xml((string) $valor).'</t></is></c>';
                }
            }
            $xml .= '</row>';
        }
        $xml .= '</sheetData>';

        if ($this->combinadas) {
            $xml .= '<mergeCells count="'.count($this->combinadas).'">';
            foreach ($this->combinadas as $rango) {
                $xml .= '<mergeCell ref="'.$rango.'"/>';
            }
            $xml .= '</mergeCells>';
        }

        return $xml.'<pageMargins left="0.3" right="0.3" top="0.4" bottom="0.4" header="0.2" footer="0.2"/>'
            .'<pageSetup orientation="landscape" paperSize="5" fitToWidth="1" fitToHeight="0"/></worksheet>';
    }

    private static function estilos(): string
    {
        // fuentes: 0 normal, 1 negrita, 2 título, 3 negrita roja, 4 negrita blanca
        $fuentes = '<fonts count="5">'
            .'<font><sz val="9"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="9"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="14"/><color rgb="FF0B2440"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="9"/><color rgb="FFBD1F2D"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="9"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'</fonts>';
        // rellenos: 0 y 1 reservados, 2 azul oscuro, 3 gris, 4 celeste, 5 ámbar
        $relleno = fn ($rgb) => '<fill><patternFill patternType="solid"><fgColor rgb="'.$rgb.'"/><bgColor indexed="64"/></patternFill></fill>';
        $rellenos = '<fills count="6"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            .$relleno('FF0F4F85').$relleno('FFE6E9EC').$relleno('FFDCEAF6').$relleno('FFFFF1D6').'</fills>';
        $borde = '<left style="thin"><color rgb="FF9FB3C4"/></left><right style="thin"><color rgb="FF9FB3C4"/></right>'
            .'<top style="thin"><color rgb="FF9FB3C4"/></top><bottom style="thin"><color rgb="FF9FB3C4"/></bottom><diagonal/>';
        $bordes = '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border>'.$borde.'</border></borders>';

        $xf = fn ($fuente, $relleno, $borde, $h = null) => '<xf numFmtId="0" fontId="'.$fuente.'" fillId="'.$relleno.'" borderId="'.$borde.'" xfId="0"'
            .($fuente ? ' applyFont="1"' : '').($relleno ? ' applyFill="1"' : '').($borde ? ' applyBorder="1"' : '')
            .' applyAlignment="1"><alignment vertical="center"'.($h ? ' horizontal="'.$h.'"' : '').' wrapText="1"/></xf>';

        $celdas = [
            self::NORMAL => $xf(0, 0, 0),
            self::TITULO => $xf(2, 0, 0, 'center'),
            self::ENCABEZADO => $xf(4, 2, 1, 'center'),
            self::CENTRO => $xf(0, 0, 1, 'center'),
            self::IZQUIERDA => $xf(0, 0, 1, 'left'),
            self::FINDE => $xf(0, 3, 1, 'center'),
            self::AUSENTE => $xf(3, 0, 1, 'center'),
            self::TOTAL => $xf(1, 4, 1, 'center'),
            self::NEGRITA => $xf(1, 0, 0),
            self::ATRASO => $xf(1, 5, 1, 'center'),
        ];

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .$fuentes.$rellenos.$bordes
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="'.count($celdas).'">'.implode('', $celdas).'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';
    }

    private static function xml(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
