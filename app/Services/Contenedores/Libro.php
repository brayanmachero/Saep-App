<?php

namespace App\Services\Contenedores;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class Libro
{
    public const PESOS = '"$"#,##0;[Red]("$"#,##0);"-"';
    public const TARIFA = '"$"#,##0.00';
    public readonly Spreadsheet $excel;

    public function __construct()
    {
        $this->excel = new Spreadsheet();
        $this->excel->removeSheetByIndex(0);
        $this->excel->getDefaultStyle()->getFont()->setName('Calibri')->setSize(10);
        $this->excel->getProperties()->setCreator('SAEP')->setTitle('Descarga de contenedores');
    }

    public function hoja(string $nombre, array $anchos, string $color = '153C64'): Worksheet
    {
        $hoja = $this->excel->createSheet()->setTitle($nombre);
        $hoja->setShowGridlines(false);
        $hoja->getTabColor()->setRGB($color);
        $hoja->getPageSetup()->setOrientation('landscape')->setFitToWidth(1)->setFitToHeight(0);
        foreach ($anchos as $i => $ancho) {
            $hoja->getColumnDimension(Coordinate::stringFromColumnIndex($i + 1))->setWidth($ancho);
        }

        return $hoja;
    }

    // Los textos de operación, incluso si empiezan con "=", nunca se ejecutan.
    public function fila(Worksheet $hoja, int $fila, array $datos, int $inicio = 1): void
    {
        foreach (array_values($datos) as $i => $valor) {
            if ($valor !== null && $valor !== '') {
                $hoja->setCellValueExplicit([$inicio + $i, $fila], $valor,
                    is_string($valor) ? DataType::TYPE_STRING : DataType::TYPE_NUMERIC);
            }
        }
    }

    public function encabezado(Worksheet $hoja, array $titulos, int $fila = 1, int $inicio = 1): void
    {
        $this->fila($hoja, $fila, $titulos, $inicio);
        $desde = Coordinate::stringFromColumnIndex($inicio);
        $hasta = Coordinate::stringFromColumnIndex($inicio + count($titulos) - 1);
        $this->banda($hoja, "{$desde}{$fila}:{$hasta}{$fila}");
        $hoja->getRowDimension($fila)->setRowHeight(25);
        $hoja->freezePane('B'.($fila + 1));
        $hoja->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd($fila, $fila);
    }

    public function banda(Worksheet $hoja, string $rango, string $color = '153C64'): void
    {
        $hoja->getStyle($rango)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => $color]],
            'alignment' => ['vertical' => 'center', 'wrapText' => true],
        ]);
    }

    public function titulo(Worksheet $hoja, string $rango, string $titulo, string $color = '153C64'): void
    {
        $hoja->mergeCells($rango);
        $inicio = explode(':', $rango)[0];
        $hoja->setCellValueExplicit($inicio, $titulo, DataType::TYPE_STRING);
        $hoja->getRowDimension(Coordinate::coordinateFromString($inicio)[1])->setRowHeight(30);
        $this->banda($hoja, $rango, $color);
    }

    public function tabla(Worksheet $hoja, string $ultima, int $fin, int $inicio = 1): void
    {
        if ($fin <= $inicio) {
            return;
        }
        $hoja->setAutoFilter("A{$inicio}:{$ultima}{$fin}");
        $hoja->getStyle('A'.($inicio + 1).":{$ultima}{$fin}")->getBorders()
            ->getHorizontal()->setBorderStyle('hair')->getColor()->setRGB('CCDDEC');
    }
}
