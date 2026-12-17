<?php

namespace App\Services\Contenedores;

use PhpOffice\PhpSpreadsheet\Shared\Date;

final class FormatoProduccion
{
    /** Vista para coordinación. Los parámetros editables y los cálculos siguen en sus hojas de origen. */
    public static function agregar(Libro $libro, string $periodo, string $centro, array $filas, string $alcance, bool $jornada = false): void
    {
        $hoja = $libro->hoja('FORMATO_CENTRO', [4, 6, 18, 27, 20, 20, 15, 15, 25, 29, 17, 22, 22, 30, 19, 20], '371CD6');
        $libro->excel->setIndexByName($hoja->getTitle(), 0);
        $hoja->setShowGridlines(false);
        $hoja->getSheetView()->setZoomScale(75);
        $libro->titulo($hoja, 'B2:K2', 'SIMULACIÓN · '.mb_strtoupper($centro).' · '.$periodo, '202429');
        $libro->titulo($hoja, 'B3:K3', $alcance, '14675D');
        $libro->fila($hoja, 5, ['La columna P reproduce la referencia del 19 % del calculador original. No modifica pagos ni el total imponible.'], 2);
        $hoja->mergeCells('B5:K5');
        $libro->fila($hoja, 6, ['Consulta RESUMEN_GENERAL para revisar los parámetros y ASIST para verificar la participación diaria.'], 2);
        $hoja->mergeCells('B6:K6');
        $hoja->getStyle('B5:K6')->getFont()->setSize(10)->getColor()->setRGB('35506B');
        $titulo = 'P'.substr($periodo, 5).' DESCARGA '.substr($periodo, 0, 4).' CONTENEDORES · RESUMEN GENERAL';
        $libro->titulo($hoja, 'B10:K10', $titulo, '202429');
        $libro->titulo($hoja, 'B13:P13', 'DATA GENERAL', '191919');
        $hoja->getStyle('B13')->getFont()->setSize(16);
        $hoja->getStyle('B13')->getAlignment()->setHorizontal('center');
        $libro->encabezado($hoja, ['Nº', 'RUT', 'NOMBRES', 'APELLIDO PATERNO', 'APELLIDO MATERNO',
            'INGRESO', 'TÉRMINO', 'CENTRO', 'CARGO', 'ESTATUS', 'TOTAL GARANTIZABLE IMPONIBLE',
            'TOTAL PRODUCTIVIDAD IMPONIBLE', 'TOTAL IMPONIBLE PAGO', 'BONO ASISTENCIA IMPONIBLE', 'REFERENCIA TRAS 19 %'], 14, 2);
        $libro->banda($hoja, 'B14:K14', '191919');
        $libro->banda($hoja, 'L14:P14', '371CD6');
        $hoja->getRowDimension(14)->setRowHeight(36);
        $hoja->getStyle('B14:P14')->getFont()->setSize(10);
        $hoja->getStyle('L14:P14')->getAlignment()->setHorizontal('center');

        $libro->fila($hoja, 2, ['PERÍODO', $periodo], 14);
        $libro->fila($hoja, 3, ['PERSONAS', count($filas)], 14);
        $libro->fila($hoja, 4, ['REFERENCIA PLANTILLA', 0.19], 14);
        $hoja->getStyle('O4')->getNumberFormat()->setFormatCode('0%');
        $hoja->setCellValue('N6', 'VALOR BONO (%)')->setCellValue('O6', '=RESUMEN_GENERAL!O6');
        $hoja->getStyle('O6')->getNumberFormat()->setFormatCode('0.000000%');
        $r = 14;
        foreach ($filas as $persona) {
            ++$r;
            $libro->fila($hoja, $r, [$r - 14, $persona['rut'], $persona['nombre'], $persona['paterno'] ?? null,
                $persona['materno'] ?? null, isset($persona['ingreso']) ? Date::PHPToExcel($persona['ingreso']) : null,
                isset($persona['termino']) ? Date::PHPToExcel($persona['termino']) : null,
                $centro, $persona['cargo'] ?? null, $persona['estado'] ?? 'Por verificar'], 2);
            $hoja->setCellValue("L$r", "=RESUMEN_GENERAL!L$r");
            $hoja->setCellValue("M$r", "=RESUMEN_GENERAL!M$r");
            $hoja->setCellValue("O$r", $jornada ? 0 : "=RESUMEN_GENERAL!O$r");
            $hoja->setCellValue("N$r", "=SUM(L$r,M$r,O$r)");
            $hoja->setCellValue("P$r", '=N'.$r.'*(1-$O$4)');
            $hoja->getRowDimension($r)->setRowHeight(30);
        }
        foreach ([8 => ['GARANTIZABLE IMPONIBLE', 'L'], 9 => ['PRODUCTIVIDAD IMPONIBLE', 'M'],
            10 => ['BONO ASISTENCIA', 'O'], 11 => ['TOTAL IMPONIBLE', 'N']] as $i => [$texto, $col]) {
            $hoja->setCellValue("N$i", $texto)->setCellValue("O$i", "=SUM({$col}15:$col$r)");
        }
        $libro->banda($hoja, 'N11:O11', '371CD6');
        $hoja->getRowDimension(11)->setRowHeight(24);
        $hoja->getStyle('N2:O10')->getFont()->setSize(10);
        $hoja->getStyle("C15:C$r")->getFill()->setFillType('solid')->getStartColor()->setRGB('FFFF00');
        $hoja->getStyle("D15:K$r")->getAlignment()->setWrapText(true);
        $hoja->getStyle("B15:P$r")->getFont()->setSize(10);
        $hoja->getStyle("G15:H$r")->getNumberFormat()->setFormatCode('dd-mm-yyyy');
        $hoja->getStyle("L15:P$r")->getNumberFormat()->setFormatCode(Libro::TARIFA);
        $hoja->getStyle('O8:O11')->getNumberFormat()->setFormatCode(Libro::TARIFA);
        $hoja->getStyle("B14:P$r")->getBorders()->getAllBorders()->setBorderStyle('thin')->getColor()->setRGB('ADBAC9');
        $hoja->getPageSetup()->setPrintArea("B2:P$r")->setRowsToRepeatAtTopByStartAndEnd(13, 14);
        $hoja->freezePane('D15');
        $libro->excel->setActiveSheetIndex(0);
    }
}
