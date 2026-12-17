<?php

namespace App\Services\Contenedores;

use App\Models\DescargaContenedor;
use App\Models\TalanaContrato;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Shared\Date;

final class ProduccionVariable
{
    public function crear(Collection $datos, array $filtros): Libro
    {
        $porDescarga = ($filtros['base_reparto'] ?? 'descarga') === 'descarga';
        $libro = new Libro();
        $resumen = $libro->hoja('RESUMEN_GENERAL', [8, 7, 18, 34, 17, 18, 16, 16, 32, 27, 18, 19, 18, 24, 19, 20, 20, 30]);
        $ctrl = $libro->hoja('CTRL', [15, 22, 14, 14, 13, 13, 18, 12, 18, 16, 25], '027B72');
        $asist = $libro->hoja('ASIST', array_merge([18, 34, 11, 12, 12, 16, 19], array_fill(0, 31, 15)), '2877AC');
        $detalle = $libro->hoja('DETALLE', [13, 15, 24, 22, 15, 14, 13, 16, 19, 17, 18]);
        $libro->encabezado($ctrl, ['Fecha', 'Equipo', 'Turno', 'Registros', 'Cajas', 'Pallets', 'Producción', 'Personas', 'Por persona', 'Sobrante', 'Control de reparto']);
        $libro->encabezado($detalle, ['ID', 'Fecha', 'Contenedor', 'Equipo', 'Turno', 'FACT', 'Unidad', 'Cantidad', 'Valor unitario', 'Pago equipo', 'Por persona']);
        $libro->titulo($resumen, 'C2:K2', 'SIMULACIÓN DE PRODUCCIÓN · '.$filtros['centro'].' · '.$filtros['periodo']);
        $libro->titulo($resumen, 'C3:K3', $filtros['desde'].' al '.$filtros['hasta'].' · '.$filtros['estado'].' · Sin cambios en liquidaciones', '0B776F');
        $libro->titulo($resumen, 'C5:K5', ($porDescarga ? 'Reparto por descarga.' : 'Reparto por equipo, turno y día.').' El saldo queda sin asignar. La columna Q compara la base con SAEP.', '2877AC');
        $libro->titulo($resumen, 'C6:K6', 'ASIST usa días con dotación salvo que indiques días de bono al final. Verifica faltas y licencias antes de confirmar.', '2877AC');
        $libro->titulo($resumen, 'C7:K7', 'Si hay corte de ingreso, solo se aplica productividad con fecha anterior al corte. Revisa las fechas vacías.', '2877AC');
        $alcance = empty($filtros['parcial']) ? 'Completo' : 'PARCIAL · '.($filtros['excluidos'] ?? 0).' excluidos';
        $libro->titulo($resumen, 'C8:K8', $alcance.' · '.$datos->count().' descargas · '.($filtros['grupo'] ?? 'Todas las operaciones seleccionadas'), '0B776F');
        $libro->fila($resumen, 3, ['Bono mes', (float) ($filtros['bono'] ?? 0)], 14);
        $libro->fila($resumen, 4, ['Divisor de días', (int) ($filtros['divisor'] ?? 31)], 14);
        $libro->fila($resumen, 5, ['Corte de ingreso', empty($filtros['corte']) ? null : Date::stringToExcel($filtros['corte'])], 14);
        $resumen->getStyle('O3')->getNumberFormat()->setFormatCode(Libro::PESOS);
        $resumen->getStyle('O5')->getNumberFormat()->setFormatCode('dd-mm-yyyy');
        $libro->fila($resumen, 6, ['Productividad', (float) $filtros['variable'] / 100], 14);
        $resumen->getStyle('O6')->getNumberFormat()->setFormatCode('0.000000%');
        $libro->encabezado($resumen, ['N°', 'RUT', 'Nombre', 'Días', 'Confirmada', 'Ingreso', 'Turnos', 'Centro', 'Cargo', 'Elegibilidad', 'Base', 'Productividad', 'Total imponible', 'Bono asistencia', 'Pago SAEP base', 'Diferencia base', 'Origen del ingreso'], 14, 2);

        $fechas = $datos->map(fn ($d) => $d->fecha->format('Y-m-d'))->unique()->values();
        $libro->encabezado($asist, ['RUT', 'Nombre', 'Días', 'Faltas', 'Licencias', 'Confirmar SÍ', 'Bono', ...$fechas, 'Días bono verificados'], 1);
        $asist->freezePane('H2');
        $grupos = $datos->groupBy(fn ($d) => json_encode([$d->fecha->toDateString(),
            mb_strtoupper(trim($d->equipo_descarga ?? '')), mb_strtoupper(trim($d->turno ?? ''))], JSON_THROW_ON_ERROR));

        $personas = [];
        $i = $n = 1;
        foreach ($grupos as $grupo) {
            ++$i;
            $primero = $grupo->first();
            $fecha = $primero->fecha->toDateString();
            $equipo = $primero->participantes->pluck('talana_trabajador_id')->sort()->values();
            $desde = $n + 1;
            foreach ($grupo as $d) {
                if (blank($d->equipo_descarga) || !$equipo->count() || $equipo->containsStrict(null)
                    || $equipo->unique()->count() !== $equipo->count() || $d->requiere_revision_tarifa
                    || $d->pago_colaborador_snapshot === null || $d->pago_unitario_snapshot === null || !$d->unidad_pago_snapshot) {
                    $this->detener($d, 'Completa el equipo, la dotación y la tarifa por unidad.');
                }
                if ($equipo->all() !== $d->participantes->pluck('talana_trabajador_id')->sort()->values()->all()) {
                    $this->detener($d, 'Hay distintas dotaciones para el mismo equipo y día. Distingue el turno o equipo.');
                }
                foreach ($d->participantes as $p) {
                    if ((int) round(100 * (float) $p->porcentaje_participacion) !== DescargaContenedor::cuotaEnCentesimas($equipo->count())
                        || $p->monto_calculado === null) {
                        $this->detener($d, 'Reparto manual o pendiente. La simulación diaria solo admite repartos iguales.');
                    }
                    $id = $p->talana_trabajador_id;
                    $personas[$id]['persona'] = $p;
                    $personas[$id]['base'] = ($personas[$id]['base'] ?? 0) + $p->monto_calculado;
                    $personas[$id]['dias'][$fecha][$i] = "CTRL!I$i";
                }
                ++$n;
                $cantidad = match ($d->unidad_pago_snapshot) {
                    'caja' => $d->cajas,
                    'pallet' => (float) $d->pallets,
                    default => 1,
                };
                $libro->fila($detalle, $n, [$d->id, $fecha, $d->contenedor, $d->equipo_descarga, $d->turno,
                    $d->fact_codigo, $d->unidad_pago_snapshot, $cantidad, (float) $d->pago_unitario_snapshot]);
                $detalle->setCellValue("J$n", "=ROUND(H$n*I$n,2)");
                $detalle->setCellValue("K$n", "=IF(CTRL!H$i=1,J$n,INT(J$n/CTRL!H$i))");
            }
            $libro->fila($ctrl, $i, [$fecha, $primero->equipo_descarga, $primero->turno, $grupo->count(),
                $grupo->sum('cajas'), $grupo->sum('pallets'), null, $equipo->count()]);
            $ctrl->setCellValue("G$i", "=SUM(DETALLE!J$desde:J$n)");
            $ctrl->setCellValue("I$i", $porDescarga ? "=SUM(DETALLE!K$desde:K$n)" : "=INT(G$i/H$i)");
            $ctrl->setCellValue("J$i", "=ROUND(G$i-I$i*H$i,2)");
            $ctrl->setCellValue("K$i", '=IF(J'.$i.'=0,"Cuadra","Saldo sin asignar")');
        }
        $libro->tabla($ctrl, 'K', $i);
        $libro->tabla($detalle, 'K', $n);
        $detalle->getStyle("I2:K$n")->getNumberFormat()->setFormatCode(Libro::TARIFA);
        $ctrl->getStyle("I2:J$i")->getNumberFormat()->setFormatCode(Libro::TARIFA);
        $ctrl->getStyle("G2:G$i")->getNumberFormat()->setFormatCode(Libro::TARIFA);
        $fin = Coordinate::stringFromColumnIndex(7 + $fechas->count());
        $diasBono = Coordinate::stringFromColumnIndex(8 + $fechas->count());
        $asist->getColumnDimension($diasBono)->setWidth(24);
        $ingresos = $this->ingresosDelPeriodo($personas);
        $filasCentro = [];
        $a = 1;
        foreach ($personas as $id => $persona) {
            ++$a;
            $r = $a + 13;
            $p = $persona['persona'];
            [$ingreso, $origen] = $ingresos[$id];
            $ficha = $p->talanaTrabajador;
            $coincide = $ficha && filled($ficha->nombre) && $ficha->nombre_completo === $p->nombre_snapshot;
            $termino = $origen === 'Ficha del trabajador' ? $ficha?->fecha_termino : null;
            $filasCentro[] = [
                'rut' => $p->rut_snapshot, 'nombre' => $coincide ? $ficha->nombre : $p->nombre_snapshot,
                'paterno' => $coincide ? $ficha->apellido_paterno : null,
                'materno' => $coincide ? $ficha->apellido_materno : null,
                'ingreso' => $ingreso, 'termino' => $termino, 'cargo' => $p->cargo_snapshot,
                'estado' => !$ingreso ? 'Revisar ingreso' : ($termino && $termino->toDateString() < max(array_keys($persona['dias'])) ? 'Revisar término' : 'Con registro'),
            ];
            $libro->fila($asist, $a, [$p->rut_snapshot, $p->nombre_snapshot, null, 0, 0, 'NO']);
            foreach ($fechas as $pos => $fecha) {
                if (isset($persona['dias'][$fecha])) {
                    $asist->setCellValue([8 + $pos, $a], '='.implode('+', $persona['dias'][$fecha]));
                }
            }
            $asist->setCellValue("C$a", "=COUNT(H$a:$fin$a)");
            $dias = "IF(ISBLANK($diasBono$a),C$a,$diasBono$a)";
            $asist->setCellValue("G$a", '=IF(AND(F'.$a.'="SÍ",ISNUMBER(D'.$a.'),ISNUMBER(E'.$a.'),D'.$a.'=0,E'.$a.'=0,RESUMEN_GENERAL!$O$4>0,ISNUMBER('.$dias.'),'.$dias.'>=0,'.$dias.'<=31,'.$dias.'=INT('.$dias.')),ROUND(MIN(1,'.$dias.'/RESUMEN_GENERAL!$O$4)*RESUMEN_GENERAL!$O$3,0),0)');
            $libro->fila($resumen, $r, [$a - 1, $p->rut_snapshot, $p->nombre_snapshot, null, null,
                $ingreso ? Date::PHPToExcel($ingreso) : null, array_sum(array_map('count', $persona['dias'])),
                $filtros['centro'], $p->cargo_snapshot, null, null, null, null, null, (float) $persona['base'], null, $origen], 2);
            $resumen->setCellValue("E$r", "=ASIST!C$a");
            $resumen->setCellValue("F$r", "=ASIST!F$a");
            $resumen->setCellValue("K$r", '=IF(ISBLANK($O$5),"Sí",IF(ISBLANK(G'.$r.'),"Revisar",IF(G'.$r.'<$O$5,"Sí","No")))');
            $resumen->setCellValue("L$r", "=SUM(ASIST!H$a:$fin$a)");
            $resumen->setCellValue("M$r", '=IF(K'.$r.'="Sí",L'.$r.'*$O$6,0)');
            $resumen->setCellValue("N$r", "=SUM(L$r,M$r,O$r)");
            $resumen->setCellValue("O$r", "=ASIST!G$a");
            $resumen->setCellValue("Q$r", "=ROUND(L$r-P$r,2)");
        }
        $asist->setDataValidation("F2:F$a", (new DataValidation())
            ->setType('list')->setFormula1('"NO,SÍ"')->setShowDropDown(true)
            ->setShowErrorMessage(true)->setError('Selecciona SÍ o NO.'));
        $asist->setDataValidation("D2:E$a", (new DataValidation())
            ->setType('whole')->setOperator('greaterThanOrEqual')->setFormula1('0')
            ->setShowErrorMessage(true)->setError('Indica la cantidad de días.'));
        $asist->setDataValidation("{$diasBono}2:$diasBono$a", (new DataValidation())
            ->setType('whole')->setOperator('between')->setFormula1('0')->setFormula2('31')
            ->setAllowBlank(true)->setShowErrorMessage(true)->setError('Usa de 0 a 31 días o deja la celda en blanco.'));
        $asist->getStyle("{$diasBono}2:$diasBono$a")->getFill()->setFillType('solid')->getStartColor()->setRGB('FFF2CF');
        $asist->getStyle("D2:F$a")->getFill()->setFillType('solid')->getStartColor()->setRGB('FFF2CF');
        $asist->getStyle("G2:$fin$a")->getNumberFormat()->setFormatCode(Libro::PESOS);
        $resumen->getStyle("G15:G$r")->getNumberFormat()->setFormatCode('dd-mm-yyyy');
        $resumen->getStyle("L15:Q$r")->getNumberFormat()->setFormatCode(Libro::PESOS);
        $resumen->setCellValue('P8', "=SUM(P15:P$r)");
        $resumen->setCellValue('Q8', "=SUM(Q15:Q$r)");
        $resumen->setCellValue('P7', 'Base SAEP');
        $resumen->setCellValue('Q7', 'Diferencia');
        $resumen->getStyle('P8:Q8')->getNumberFormat()->setFormatCode(Libro::TARIFA);
        $j = 7;
        foreach (['L' => 'Base', 'M' => 'Productividad', 'O' => 'Bono asistencia', 'N' => 'Total imponible'] as $col => $texto) {
            ++$j;
            $resumen->setCellValue("N$j", $texto);
            $resumen->setCellValue("O$j", "=SUM({$col}15:$col$r)");
        }
        $resumen->getStyle('O8:O11')->getNumberFormat()->setFormatCode(Libro::PESOS);
        $libro->banda($resumen, 'N11:O11', '0B776F');
        $resumen->freezePane('E15');
        $this->pendientes($libro, $datos, $filtros['pendientes'] ?? collect());
        FormatoProduccion::agregar($libro, $filtros['periodo'], ($filtros['grupo'] ?? null) ?: $filtros['centro'],
            $filasCentro, $alcance.' · '.$datos->count().' descargas · '.$filtros['desde'].' al '.$filtros['hasta'].' · Sin cambios en liquidaciones');

        return $libro;
    }

    private function pendientes(Libro $libro, Collection $incluidas, Collection $excluidas): void
    {
        $repetida = fn ($d) => in_array('Fila repetida en origen', $d->raw_row['alertas'] ?? [], true);
        $revisar = $incluidas->filter($repetida);
        if ($excluidas->isEmpty() && $revisar->isEmpty()) {
            return;
        }
        $hoja = $libro->hoja('PENDIENTES', [12, 15, 27, 20, 15, 16, 18, 16, 62], '9D5618');
        $libro->encabezado($hoja, ['ID SAEP', 'Fecha', 'Contenedor', 'Equipo', 'FACT', 'Fila origen',
            'Base conocida', 'Simulada', 'Qué revisar']);
        $n = 1;
        foreach ([[$excluidas, false], [$revisar, true]] as [$registros, $incluida]) {
            foreach ($registros as $d) {
                $motivos = [];
                if (!$incluida) {
                    if (!$d->participantes_count) {
                        $motivos[] = 'Falta nómina';
                    }
                    if (blank($d->equipo_descarga)) {
                        $motivos[] = 'Falta equipo';
                    }
                    if ($d->unidad_pago_snapshot === 'caja' && !$d->cajas) {
                        $motivos[] = 'Faltan cajas';
                    }
                    if ($d->unidad_pago_snapshot === 'pallet' && (float) $d->pallets <= 0) {
                        $motivos[] = 'Faltan pallets';
                    }
                    if ($d->requiere_revision_tarifa || $d->pago_unitario_snapshot === null || !$d->unidad_pago_snapshot) {
                        $motivos[] = 'Revisar tarifa de pago';
                    }
                    if (!$motivos) {
                        $motivos[] = 'Revisar montos del reparto';
                    }
                }
                if ($repetida($d)) {
                    $motivos[] = 'Fila repetida en origen. Verificar respaldo';
                }
                $libro->fila($hoja, ++$n, [$d->id, $d->fecha->toDateString(), $d->contenedor, $d->equipo_descarga,
                    $d->fact_codigo, $d->raw_row['fila'] ?? null,
                    $d->pago_colaborador_snapshot === null ? null : (float) $d->pago_colaborador_snapshot,
                    $incluida ? 'Sí' : 'No', implode(' · ', $motivos)]);
                $hoja->getRowDimension($n)->setRowHeight(34);
            }
        }
        $hoja->getStyle("G2:G$n")->getNumberFormat()->setFormatCode(Libro::TARIFA);
        $hoja->getStyle("I2:I$n")->getAlignment()->setWrapText(true);
        $libro->tabla($hoja, 'I', $n);
    }

    /** Una renovación posterior no debe alterar la elegibilidad de un mes ya trabajado. */
    private function ingresosDelPeriodo(array $personas): array
    {
        $resultado = $pendientes = [];
        foreach ($personas as $id => $datos) {
            $p = $datos['persona'];
            $ficha = $p->talanaTrabajador;
            $primera = min(array_keys($datos['dias']));
            $ingreso = $ficha?->fecha_ingreso;
            if ($ingreso && $ingreso->toDateString() <= $primera) {
                $resultado[$id] = [$ingreso, 'Ficha del trabajador'];
                continue;
            }

            $resultado[$id] = [null, 'Revisar contrato'];
            $rut = $this->rut($p->rut_snapshot);
            if ($rut !== '' && ctype_digit((string) $ficha?->talana_id)) {
                $pendientes[$id] = [(int) $ficha->talana_id, $rut, $primera, max(array_keys($datos['dias']))];
            }
        }
        if (!$pendientes) {
            return $resultado;
        }

        $contratos = TalanaContrato::whereIn('persona_talana_id', array_unique(array_column($pendientes, 0)))
            ->whereDate('desde', '<=', max(array_column($pendientes, 2)))
            ->where(fn ($q) => $q->whereNull('hasta')->orWhereDate('hasta', '>=', min(array_column($pendientes, 3))))
            ->get(['persona_talana_id', 'persona_rut', 'desde', 'hasta'])
            ->groupBy('persona_talana_id');
        foreach ($pendientes as $id => [$persona, $rut, $primera, $ultima]) {
            $coinciden = $contratos->get($persona, collect())->filter(fn ($c) =>
                $this->rut($c->persona_rut) === $rut && $c->desde->toDateString() <= $primera
                && (!$c->hasta || $c->hasta->toDateString() >= $ultima));
            if ($coinciden->count() === 1) {
                $resultado[$id] = [$coinciden->first()->desde, 'Contrato del período'];
            }
        }

        return $resultado;
    }

    private function rut(?string $rut): string
    {
        return strtoupper(preg_replace('/[.\s-]/', '', (string) $rut));
    }

    private function detener(DescargaContenedor $d, string $mensaje): never
    {
        throw ValidationException::withMessages(['tipo' => "Registro #{$d->id}. $mensaje"]);
    }
}
