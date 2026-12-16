<?php

namespace App\Services\Contenedores;

use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class ProformaRecepcion
{
    private const QUILICURA = [
        'CNT001' => 'GO001', 'CAJ002' => 'GO003', 'CAJ001' => 'GO004', 'REP001' => 'GO006',
        'BHTR001' => 'GO008', 'BHTR002' => 'GO009', 'CNT002' => 'GO010', 'CNT003' => 'GO011',
        'CNT000' => 'GO000',
    ];

    public function crear(Collection $datos, array $filtros): Libro
    {
        $incompletos = $datos->filter(fn ($d) => !$d->fact_codigo || !$d->tarifa_cliente_snapshot
            || $d->requiere_revision_tarifa || $d->costo_unitario_snapshot === null
            || !$d->unidad_cobro_snapshot || $d->cobro_total_snapshot === null);
        if ($incompletos->isNotEmpty()) {
            throw ValidationException::withMessages(['tipo' => 'Revisa y guarda en borrador las tarifas y cantidades de los registros '.$incompletos->take(10)->pluck('id')->join(', ').' antes de crear la proforma.']);
        }
        if ($datos->pluck('tarifa_cliente_snapshot')->unique()->count() > 1) {
            throw ValidationException::withMessages(['cliente' => 'Selecciona un solo cliente para emitir la proforma.']);
        }

        $formato = $filtros['formato'];
        $penon = $formato === 'penon';
        $quilicura = $formato === 'quilicura';
        $libro = new Libro();
        $control = $libro->hoja('_control', [26, 48]);
        $glosa = $libro->hoja('GLOSA_CLIENTE', [3, 18, 46, 14, 19, 21]);
        $cliente = $datos->first()->tarifa_cliente_snapshot;
        $libro->titulo($glosa, 'B3:F3', 'PROFORMA DE RECEPCIÓN  ·  '.$filtros['periodo']);
        $libro->fila($glosa, 5, ['Cliente', $cliente], 2);
        $libro->fila($glosa, 6, ['Centro', $filtros['centro']], 2);
        $libro->fila($glosa, 7, ['Desde', $filtros['desde'], 'Hasta', $filtros['hasta']], 2);
        $libro->fila($glosa, 8, ['Facturación', $filtros['facturacion_mes'] ?? 'Según rango de fechas'], 2);
        $libro->fila($glosa, 9, ['Emisión', now()->format('d-m-Y')], 2);
        $libro->titulo($glosa, 'B11:F11', 'Vista previa · '.$datos->count().' registros · '.$filtros['estado'], '0B776F');
        $libro->encabezado($glosa, ['ITEM', 'DESCRIPCIÓN', 'Cantidad', 'Precio unitario', 'Total'], 13, 2);

        $tabla = new TablaDescargas();
        if ($penon) {
            $secciones = $datos->groupBy(fn ($d) => TablaDescargas::seccion($d));
            $nombres = [
                'CONT' => 'LTS_EL_PEÑON_CONT', 'PASTAS' => 'MMPP_PASTAS', 'ACEITES' => 'MMPP_ACEITES',
                'ADICIONALES' => 'ADICIONALES', 'SP' => 'LTS_EL_PEÑON_SP',
                'BRAZOS' => 'BRAZOS', 'OTROS' => 'OTROS',
            ];
            foreach ($nombres as $tipo => $nombre) {
                if (!$secciones->has($tipo) && in_array($tipo, ['BRAZOS', 'OTROS'], true)) {
                    continue;
                }
                $tabla->agregar($libro, $secciones->get($tipo, collect()), $filtros['prefijo'].'_'.$nombre, $formato, true);
            }
        }

        // Una línea por combinación de servicio, unidad y precio histórico.
        $grupos = $datos->groupBy(fn ($d) => json_encode([$d->fact_codigo, $d->tarifa_proceso_snapshot,
            $d->unidad_cobro_snapshot, $d->costo_unitario_snapshot], JSON_THROW_ON_ERROR))->sortKeys();
        $nombre = $quilicura ? 'LTS_QUILICURA' : 'Recepcion';
        $base = $tabla->agregar($libro, $grupos->flatten(1), $nombre, $formato, true);
        // La clave acompaña a la fila aunque el usuario reordene la tabla.
        $base->setCellValue('X1', 'Línea de glosa');
        $base->getColumnDimension('X')->setVisible(false);
        $ultima = $datos->count() + 1;
        $base->setAutoFilter("A1:X$ultima");
        $tarifa = $libro->hoja('Tarifa', [17, 44, 17, 16]);
        $libro->encabezado($tarifa, ['FACT', 'Proceso', 'Valor cliente', 'Unidad']);
        $tarifa->setSheetState(Worksheet::SHEETSTATE_HIDDEN);
        $resumen = $libro->hoja('Consolidado', [16, 40, 14, 19, 18]);
        $libro->encabezado($resumen, ['FACT', 'Servicio', 'Cantidad', 'Tarifa', 'Unidad']);
        $resumen->setSheetState(Worksheet::SHEETSTATE_HIDDEN);
        $n = 13;
        $origen = 2;
        foreach ($grupos as $grupo) {
            ++$n;
            $i = $n - 12;
            $d = $grupo->first();
            $codigo = $d->fact_codigo;
            $unidad = $d->unidad_cobro_snapshot;
            $precio = (float) $d->costo_unitario_snapshot;
            $proceso = $d->tarifa_proceso_snapshot ?: $codigo;
            $libro->fila($tarifa, $i, [$codigo, $proceso, $precio, $unidad]);
            $libro->fila($resumen, $i, [$codigo, $proceso, null, null, $unidad]);
            $col = match ($unidad) {
                'caja' => $formato === 'transporte' ? 'K' : 'L',
                'pallet' => $formato === 'transporte' ? 'L' : 'M',
                default => $quilicura ? 'V' : ($formato === 'transporte' ? 'T' : 'U'),
            };
            $fin = $origen + $grupo->count() - 1;
            for ($linea = $origen; $linea <= $fin; ++$linea) {
                $base->setCellValue("X$linea", $i);
            }
            $rango = "$nombre!X2:X$ultima";
            $resumen->setCellValue("C$i", $unidad === 'descarga'
                ? "=COUNTIF($rango,$i)"
                : "=SUMIF($rango,$i,$nombre!{$col}2:$col$ultima)");
            $resumen->setCellValue("D$i", "=Tarifa!C$i");
            $origen = $fin + 1;
            $item = $quilicura ? (self::QUILICURA[$codigo] ?? $codigo) : $codigo;
            $libro->fila($glosa, $n, [$item, "$proceso · $unidad"], 2);
            $glosa->setCellValue("D$n", "=Consolidado!C$i");
            $glosa->setCellValue("E$n", "=Consolidado!D$i");
            $glosa->setCellValue("F$n", "=ROUND(D$n*E$n,2)");
        }
        if ((float) ($filtros['ajuste'] ?? 0) != 0) {
            ++$n;
            $libro->fila($glosa, $n, ['AJUSTE', $filtros['motivo'], 1, (float) $filtros['ajuste']], 2);
            $glosa->setCellValue("F$n", "=D$n*E$n");
            $glosa->getStyle("C$n")->getAlignment()->setWrapText(true);
            $glosa->getRowDimension($n)->setRowHeight(mb_strlen($filtros['motivo']) > 42 ? 60 : 22);
        }
        $neto = max($n + 3, $penon ? 35 : ($quilicura ? 28 : 20));
        $iva = $neto + 1;
        $total = $iva + 1;
        $glosa->setCellValue("E$neto", 'Neto')->setCellValue("F$neto", "=SUM(F14:F$n)");
        $glosa->setCellValue("E$iva", 'IVA (19%)')->setCellValue("F$iva", "=ROUND(F$neto*19%,2)");
        $glosa->setCellValue("E$total", 'TOTAL GENERAL')->setCellValue("F$total", "=F$neto+F$iva");
        $glosa->getStyle("B14:F$n")->getBorders()->getHorizontal()->setBorderStyle('thin')->getColor()->setRGB('D9E4EE');
        $glosa->getStyle("C14:C$n")->getAlignment()->setWrapText(true);
        $glosa->getStyle("E14:E$n")->getNumberFormat()->setFormatCode(Libro::TARIFA);
        $glosa->getStyle("F14:F$total")->getNumberFormat()->setFormatCode(Libro::PESOS);
        $libro->banda($glosa, "E$total:F$total", '0B776F');
        $glosa->getRowDimension($total)->setRowHeight(27);
        $libro->titulo($control, 'A1:B1', 'CONTROL DE PROFORMA');
        $libro->fila($control, 3, ['Centro', $filtros['centro']]);
        $libro->fila($control, 4, ['Período', $filtros['periodo']]);
        $libro->fila($control, 6, ['Registros', $datos->count()]);
        $control->setCellValue('A10', 'Neto facturado')->setCellValue('B10', "=GLOSA_CLIENTE!F$neto");
        $control->getStyle('B10')->getNumberFormat()->setFormatCode(Libro::PESOS);
        $libro->fila($control, 12, ['Emisión', now()->format('d-m-Y')]);
        $libro->excel->setActiveSheetIndex(1);

        return $libro;
    }
}
