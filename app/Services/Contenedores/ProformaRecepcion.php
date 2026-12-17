<?php

namespace App\Services\Contenedores;

use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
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

        [$datos, $ficha, $parcial] = ConciliacionProforma::preparar($datos, $filtros);
        $lineas = $ficha['lineas'] ?? [];
        $formato = $filtros['formato'];
        $penon = $formato === 'penon';
        $quilicura = $formato === 'quilicura';
        $libro = new Libro();
        $control = $libro->hoja('_control', [26, 48]);
        $origenes = $datos->map(fn ($d) => $d->raw_row['grupo'] ?? null)->unique();
        $grupo = $ficha['grupo'] ?? $filtros['grupo'] ?? ($origenes->count() === 1 ? $origenes->first() : null);
        $plantilla = FormatoProforma::plantilla($grupo ?: $filtros['centro'], $filtros['prefijo']);
        if ($plantilla && TablaDescargas::formatoGrupo($plantilla['grupo']) !== $formato) {
            $plantilla = [];
        }
        $glosa = $libro->hoja('GLOSA_CLIENTE', [4, 23, 41, 14, 19, 48]);
        FormatoProforma::cabecera($libro, $glosa, $filtros, $plantilla, $datos->first()->tarifa_cliente_snapshot, $datos->count());
        if ($parcial) {
            $libro->titulo($glosa, 'B12:F12', 'Selección parcial o mixta', '955019');
        }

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
                $filas = $secciones->get($tipo, collect());
                $hoja = $tabla->agregar($libro, $filas, $filtros['prefijo'].'_'.$nombre, $formato, true);
                if ($ficha) {
                    $this->marcasOriginales($hoja, $filas, $tipo === 'ADICIONALES' ? ($ficha['ceros_adicionales'] ?? []) : []);
                }
            }
        }

        // Una línea por combinación de servicio, unidad y precio histórico.
        $grupos = $datos->groupBy(fn ($d) => json_encode([$d->fact_codigo,
            $lineas[$d->fact_codigo]['detalle'] ?? $d->tarifa_proceso_snapshot,
            $d->unidad_cobro_snapshot, $d->costo_unitario_snapshot], JSON_THROW_ON_ERROR))->sortKeys();
        if ($lineas) {
            if ($grupos->count() !== count($lineas) || $datos->pluck('fact_codigo')->unique()->diff(array_keys($lineas))->isNotEmpty()) {
                throw ValidationException::withMessages(['tipo' => 'Hay diferencias en los servicios de la proforma conciliada.']);
            }
            $grupos = $grupos->sortBy(fn ($grupo) => $lineas[$grupo->first()->fact_codigo]['fila']);
        }
        $nombre = $plantilla['hoja'] ?? ($quilicura ? 'LTS_QUILICURA' : 'Recepcion');
        $formatoDetalle = match ($plantilla['grupo'] ?? '') {
            'E-COMMERCE' => 'general',
            'CAMPOS DE CHILE' => 'maersk',
            default => $formato,
        };
        $base = $tabla->agregar($libro, $grupos->flatten(1), $nombre, $formatoDetalle, true);
        $referencia = "'$nombre'";
        foreach ($plantilla['filas'] ?? [] as $pos => [$etiqueta, $descripcion]) {
            if ($plantilla['grupo'] === 'MATTEL' && isset($lineas['CNT001'])) {
                $etiqueta = $lineas['CNT001']['item'];
            }
            $libro->fila($glosa, $pos, [$etiqueta, $descripcion, 0], 2);
            $glosa->setCellValue("F$pos", "=ROUND(D$pos*E$pos,2)");
        }
        if ($ficha && ($penon || $quilicura)) {
            $this->marcasOriginales($base, $grupos->flatten(1));
        }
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
        $n = max(array_keys($plantilla['filas'] ?? [13 => null]));
        $ocupadas = [];
        $origen = 2;
        $hauler = [];
        $i = 1;
        foreach ($grupos as $grupo) {
            ++$i;
            $d = $grupo->first();
            $codigo = $d->fact_codigo;
            $lineaCliente = $lineas[$codigo] ?? [];
            $item = $quilicura ? (self::QUILICURA[$codigo] ?? $codigo) : $codigo;
            $pos = $lineaCliente['fila'] ?? FormatoProforma::posicion($plantilla, $codigo, $item);
            $modelo = $plantilla['filas'][$pos] ?? [];
            // Dos tarifas históricas del mismo servicio necesitan líneas independientes.
            if ($pos === null || isset($ocupadas[$pos])) {
                $pos = $n + 1;
            }
            $ocupadas[$pos] = true;
            $n = max($n, $pos);
            if ($penon && $codigo === 'AHL001') {
                $hauler[] = "F$pos";
            }
            $unidad = $d->unidad_cobro_snapshot;
            $precio = (float) $d->costo_unitario_snapshot;
            $proceso = $lineaCliente['detalle'] ?? ($d->tarifa_proceso_snapshot ?: $codigo);
            $libro->fila($tarifa, $i, [$codigo, $proceso, $precio, $unidad]);
            $libro->fila($resumen, $i, [$codigo, $proceso, null, null, $unidad]);
            $col = match ($unidad) {
                'caja' => $formatoDetalle === 'transporte' ? 'K' : 'L',
                'pallet' => $formatoDetalle === 'transporte' ? 'L' : 'M',
                default => $quilicura ? 'V' : ($formatoDetalle === 'transporte' ? 'T' : 'U'),
            };
            $fin = $origen + $grupo->count() - 1;
            for ($linea = $origen; $linea <= $fin; ++$linea) {
                $base->setCellValue("X$linea", $i);
            }
            $rango = "$referencia!X2:X$ultima";
            $resumen->setCellValue("C$i", $unidad === 'descarga'
                ? "=COUNTIF($rango,$i)"
                : "=SUMIF($rango,$i,$referencia!{$col}2:$col$ultima)");
            $resumen->setCellValue("D$i", "=Tarifa!C$i");
            $origen = $fin + 1;
            $libro->fila($glosa, $pos, [$lineaCliente['item'] ?? $modelo[0] ?? $item,
                $lineaCliente['detalle'] ?? $modelo[1] ?? "$proceso · $unidad"], 2);
            $glosa->setCellValue("D$pos", "=Consolidado!C$i");
            $glosa->setCellValue("E$pos", "=Consolidado!D$i");
            $glosa->setCellValue("F$pos", "=ROUND(D$pos*E$pos,2)");
        }
        // La base es el importe del servicio, incluso cuando hay varias tarifas de Hauler.
        $baseDescuento = $hauler ? implode(',', $hauler) : "F14:F$n";
        $n = max($n + 1, $ficha['fila_descuento'] ?? 0);
        $libro->fila($glosa, $n, [$hauler ? 'AHL001' : 'DESCUENTO',
            $hauler ? 'Descuento manual sobre apoyo Hauler (%)' : 'Descuento manual sobre el subtotal (%)', 0], 2);
        $glosa->setCellValue("E$n", "=SUM($baseDescuento)");
        $glosa->setCellValue("F$n", "=ROUND(-D$n*E$n,2)");
        $glosa->getRowDimension($n)->setRowHeight(32);
        $entrada = $glosa->getStyle("D$n");
        $entrada->getNumberFormat()->setFormatCode('0.00%');
        $entrada->getFont()->setBold(true)->getColor()->setRGB('174EA6');
        $entrada->getFill()->setFillType('solid')->getStartColor()->setRGB('FFF2BC');
        $glosa->getCell("D$n")->getDataValidation()
            ->setType(DataValidation::TYPE_DECIMAL)->setOperator(DataValidation::OPERATOR_BETWEEN)
            ->setFormula1('0')->setFormula2('1')->setAllowBlank(true)
            ->setShowInputMessage(true)->setPromptTitle('Descuento opcional')
            ->setPrompt('Escribe el porcentaje con el signo %. Deja 0 % si no corresponde.')
            ->setShowErrorMessage(true)->setErrorStyle(DataValidation::STYLE_STOP)
            ->setError('Escribe un porcentaje entre 0 % y 100 %.');
        $neto = max($n + 2, $ficha['fila_neto'] ?? $plantilla['neto'] ?? ($penon ? 35 : ($quilicura ? 28 : 20)));
        $iva = $neto + 1;
        $total = $iva + 1;
        $glosa->setCellValue("E$neto", 'Neto')->setCellValue("F$neto", "=SUM(F14:F$n)");
        $glosa->setCellValue("E$iva", 'IVA (19%)')->setCellValue("F$iva", "=ROUND(F$neto*19%,2)");
        $glosa->setCellValue("E$total", 'TOTAL GENERAL')->setCellValue("F$total", "=F$neto+F$iva");
        $glosa->getStyle("B14:F$n")->getBorders()->getHorizontal()->setBorderStyle('thin')->getColor()->setRGB('D9E4EE');
        $glosa->getStyle("C14:C$n")->getAlignment()->setWrapText(true);
        $glosa->getStyle("E14:E$n")->getNumberFormat()->setFormatCode(Libro::TARIFA);
        $glosa->getStyle("F14:F$total")->getNumberFormat()->setFormatCode(Libro::PESOS);
        $glosa->getStyle("F$n")->getNumberFormat()->setFormatCode('"$"#,##0.00;[Red]("$"#,##0.00);"$"0');
        if ($ficha && round((float) $glosa->getCell("F$neto")->getCalculatedValue(), 2) !== (float) $ficha['neto']) {
            throw ValidationException::withMessages(['tipo' => 'El neto calculado no coincide con la proforma de referencia.']);
        }
        $glosa->getStyle("F$neto:F$total")->getNumberFormat()->setFormatCode(Libro::TARIFA);
        $libro->banda($glosa, "E$total:F$total", '0B776F');
        $glosa->getRowDimension($total)->setRowHeight(27);
        FormatoProforma::terminar($glosa, $n, $neto, $total);
        $libro->titulo($control, 'A1:B1', 'CONTROL DE PROFORMA');
        $libro->fila($control, 3, ['Centro', $filtros['centro']]);
        $libro->fila($control, 4, ['Período', $filtros['periodo']]);
        $libro->fila($control, 6, ['Registros', $datos->count()]);
        $libro->fila($control, 7, ['Facturación', $filtros['facturacion_mes'] ?? 'Según rango de fechas']);
        $control->setCellValue('A10', 'Neto facturado')->setCellValue('B10', "=GLOSA_CLIENTE!F$neto");
        $control->getStyle('B10')->getNumberFormat()->setFormatCode(Libro::PESOS);
        $libro->fila($control, 12, ['Emisión', now()->format('d-m-Y')]);
        $libro->excel->setActiveSheetIndex(1);

        return $libro;
    }

    // Algunas plantillas distinguen expresamente guiones, celdas vacías y ceros.
    private function marcasOriginales(Worksheet $hoja, Collection $filas, array $ceros = []): void
    {
        $n = 1;
        foreach ($filas as $d) {
            ++$n;
            if ($d->cajas === null) {
                if (in_array($d->id, $ceros, true)) {
                    $hoja->setCellValue("L$n", 0);
                } elseif (($d->raw_row['valores']['L'] ?? null) === '-') {
                    $hoja->setCellValue("L$n", '-');
                }
            }
            if ($d->pallets === null && ($d->raw_row['valores']['M'] ?? null) === '-') {
                $hoja->setCellValue("M$n", '-');
            }
        }
    }
}
