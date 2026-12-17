<?php

namespace App\Services\Contenedores;

use App\Models\DescargaContenedor;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

final class ProduccionPorJornada
{
    // Fuentes internas cifradas. La solicitud solo elige una simulación ya registrada.
    public const DIRECTORIO = 'contenedores/jornadas';

    public function disponibles(): array
    {
        $opciones = [];
        foreach (Storage::disk('local')->files(self::DIRECTORIO) as $archivo) {
            if (!preg_match('/^([a-z0-9-]+)\.enc$/D', basename($archivo), $m)) {
                continue;
            }
            $datos = $this->leer($m[1]);
            $equipos = collect($datos['equipos']);
            $opciones[$m[1]] = [
                'grupo' => $datos['grupo'], 'periodo' => $datos['periodo'],
                'incluidas' => $equipos->filter(fn ($e) => $e['asist'])->sum('cantidad'),
                'pendientes' => $equipos->reject(fn ($e) => $e['asist'])->sum('cantidad'),
            ];
        }

        return $opciones;
    }

    public function leer(string $clave): array
    {
        abort_unless(preg_match('/^[a-z0-9-]+$/D', $clave), 404);
        $archivo = Storage::disk('local')->get(self::DIRECTORIO.'/'.$clave.'.enc');
        abort_if(!$archivo, 404);

        return json_decode(Crypt::decryptString($archivo), true, 512, JSON_THROW_ON_ERROR);
    }

    private function comprobar(bool $ok, string $mensaje): void
    {
        if (!$ok) {
            throw ValidationException::withMessages(['jornada' => $mensaje]);
        }
    }

    private function verificar(array $fuente): void
    {
        $desde = \Carbon\CarbonImmutable::parse($fuente['periodo'].'-01');
        $tarifa = $fuente['tarifa'];
        $this->comprobar($tarifa > 0 && $fuente['variable'] >= 0, 'Revisa la tarifa y la variable del período.');
        $descargas = DescargaContenedor::where('centro_costo_id', $fuente['centro_id'])
            ->where('raw_row->grupo', $fuente['grupo'])
            ->where('fecha', '>=', $desde->toDateString())->where('fecha', '<', $desde->addMonth()->toDateString())
            ->withCount('participantes')->get();
        $this->comprobar($descargas->isNotEmpty() && $descargas->every(fn ($d) =>
            $d->estado === 'borrador' && !$d->participantes_count && !$d->requiere_revision_tarifa
            && $d->unidad_pago_snapshot === 'descarga' && (float) $d->pago_unitario_snapshot === (float) $tarifa
            && (float) $d->pago_colaborador_snapshot === (float) $tarifa),
            'La tarifa, la dotación o el estado de las descargas cambió. Revisa la simulación por jornada.');

        $equipos = collect($fuente['equipos']);
        $volumen = $equipos->groupBy('fecha')->map(fn ($filas) => $filas->sum('cantidad'))->sortKeys();
        $real = $descargas->countBy(fn ($d) => $d->fecha->toDateString())->sortKeys();
        $this->comprobar($real->all() === $volumen->all(), 'Las cantidades por fecha de CTRL y recepción no coinciden.');
        $this->comprobar($equipos->unique(fn ($e) => $e['fecha'].'/'.$e['equipo'])->count() === $equipos->count(),
            'Hay equipos repetidos en una jornada.');
        $personas = collect($fuente['personas']);
        $ruts = $personas->map(fn ($p) => strtoupper(preg_replace('/[.\s-]/', '', $p['rut'])));
        $this->comprobar($ruts->isNotEmpty() && $ruts->unique()->count() === $ruts->count()
            && $ruts->every(fn ($rut) => preg_match('/^\d{7,8}[\dK]$/D', $rut)), 'Hay RUT vacíos, inválidos o duplicados en ASIST.');
        foreach ($equipos as $e) {
            $this->comprobar(is_int($e['cantidad']) && $e['cantidad'] > 0
                && count(array_unique($e['asist'])) === count($e['asist'])
                && !array_diff($e['asist'], $personas->keys()->all()), 'Revisa el volumen y la nómina por equipo de ASIST.');
        }
        $this->comprobar($equipos->pluck('asist')->flatten()->unique()->count() === $personas->count(),
            'Hay personas sin equipo en el período.');
    }

    public function crear(array $fuente): Libro
    {
        $this->verificar($fuente);
        $libro = new Libro();
        $res = $libro->hoja('RESUMEN_GENERAL', [3, 25, 18, 40, 11, 19, 14, 19, 19, 18, 15, 19, 19, 26, 20]);
        $ctrl = $libro->hoja('CTRL', [16, 12, 13, 15, 14, 19, 18, 18, 19, 16, 27], '047762');
        $fechas = collect($fuente['equipos'])->pluck('fecha')->unique()->sort()->values();
        $asist = $libro->hoja('ASIST', [18, 40, 12, ...array_fill(0, $fechas->count(), 15)]);
        $nomina = $libro->hoja('NOMINA', [16, 12, 16, 18, 42, 19]);
        $pend = $libro->hoja('PENDIENTES', [16, 12, 15, 17, 20, 42], '975313');
        $libro->encabezado($ctrl, ['Fecha', 'Equipo', 'Descargas', 'Divisor CTRL', 'RUT ASIST', 'Base equipo',
            'Por descarga y RUT', 'Por RUT del día', 'Distribuido', 'Saldo', 'Estado']);
        $libro->encabezado($nomina, ['Fecha', 'Equipo', 'Fila ASIST origen', 'RUT', 'Nombre', 'Base del equipo por RUT']);
        $libro->encabezado($pend, ['Fecha', 'Equipo', 'Descargas', 'Divisor CTRL', 'Base pendiente', 'Respaldo requerido']);
        $libro->encabezado($asist, ['RUT', 'Nombre', 'Días', ...$fechas]);
        $asist->freezePane('D2');
        $dias = [];
        $i = $p = $n = 1;
        foreach ($fuente['equipos'] as $e) {
            ++$i;
            $libro->fila($ctrl, $i, [$e['fecha'], $e['equipo'], $e['cantidad'], $e['divisor']]);
            $ctrl->setCellValue("F$i", '=C'.$i.'*RESUMEN_GENERAL!$O$2');
            if (!$e['asist']) {
                $libro->fila($ctrl, $i, ['Sin nómina'], 11);
                $libro->fila($pend, ++$p, [$e['fecha'], $e['equipo'], $e['cantidad'], $e['divisor'], null, 'Nómina de RUT por fecha y equipo']);
                $pend->setCellValue("E$p", "=CTRL!F$i");
                continue;
            }
            $inicio = $n + 1;
            foreach ($e['asist'] as $fila) {
                $persona = $fuente['personas'][$fila];
                $libro->fila($nomina, ++$n, [$e['fecha'], $e['equipo'], $fila, $persona['rut'], $persona['nombre']]);
                $nomina->setCellValue("F$n", "=CTRL!H$i");
                $dias[$fila][$e['fecha']][] = "CTRL!H$i";
            }
            $ctrl->setCellValue("E$i", "=COUNTA(NOMINA!D$inicio:D$n)");
            $ctrl->setCellValue("G$i", '=INT(RESUMEN_GENERAL!$O$2/E'.$i.')');
            $ctrl->setCellValue("H$i", "=G$i*C$i");
            $ctrl->setCellValue("I$i", "=H$i*E$i");
            $ctrl->setCellValue("J$i", "=F$i-I$i");
            $ctrl->setCellValue("K$i", '=IF(D'.$i.'=E'.$i.',"Coincide","Revisar divisor")');
            if ($e['divisor'] !== count($e['asist'])) {
                $ctrl->getStyle("D$i:E$i")->getFill()->setFillType('solid')->getStartColor()->setRGB('FFE4AC');
            }
        }
        $libro->titulo($res, 'B2:K2', 'SIMULACIÓN POR JORNADA · '.$fuente['grupo'].' · '.$fuente['periodo']);
        $libro->titulo($res, 'B3:K3', 'Volumen de CTRL y nómina de ASIST. Sin asignación de contenedores ni cambios en liquidaciones.', '076F66');
        $libro->titulo($res, 'B5:K5', 'Reparto en pesos enteros por descarga. Se usa la nómina completa, incluso si difiere del divisor de CTRL.', '2877AC');
        $libro->titulo($res, 'B6:K6', 'La base original abarca todos los equipos. Las diferencias incluyen jornadas sin nómina.', '2877AC');
        $libro->titulo($res, 'B7:K7', 'Fuente · '.$fuente['origen'], '2877AC');
        $libro->fila($res, 2, ['Base por descarga', $fuente['tarifa']], 14);
        $libro->fila($res, 3, ['Variable por descarga', $fuente['variable']], 14);
        $res->setCellValue('N6', 'Tasa de productividad')->setCellValue('O6', '=O3/O2');
        $res->getStyle('O6')->getNumberFormat()->setFormatCode('0.000000%');
        $libro->encabezado($res, ['Nº', 'RUT', 'Nombre', 'Días', 'Fila ASIST', 'Fila resumen', 'Base original',
            'Dif. base', 'Equipos × día', 'Descargas¹', 'Base simulada', 'Variable', 'Total simulado'], 14, 2);
        $libro->titulo($res, 'B12:K12', '¹ Descargas de los equipos en los que participa la persona. El total del centro cuenta cada descarga una vez.', '2877AC');
        $fin = Coordinate::stringFromColumnIndex(3 + $fechas->count());
        $a = 1;
        foreach (collect($fuente['personas'])->sortBy('fila') as $fila => $persona) {
            ++$a;
            $r = $a + 13;
            $libro->fila($asist, $a, [$persona['rut'], $persona['nombre']]);
            foreach ($fechas as $pos => $fecha) {
                if (isset($dias[$fila][$fecha])) {
                    $asist->setCellValue([4 + $pos, $a], '='.implode('+', $dias[$fila][$fecha]));
                }
            }
            $asist->setCellValue("C$a", "=COUNT(D$a:$fin$a)");
            $turnos = collect($fuente['equipos'])->filter(fn ($e) => in_array($fila, $e['asist'], true));
            $libro->fila($res, $r, [$a - 1, $persona['rut'], $persona['nombre'], null, $fila, $persona['fila'],
                $persona['base_original'], null, $turnos->count(), $turnos->sum('cantidad')], 2);
            $res->setCellValue("E$r", "=ASIST!C$a");
            $res->setCellValue("I$r", "=L$r-H$r");
            $res->setCellValue("L$r", "=SUM(ASIST!D$a:$fin$a)");
            $res->setCellValue("M$r", '=L'.$r.'*$O$6');
            $res->setCellValue("N$r", "=L$r+M$r");
        }
        $libro->fila($res, 8, ['Descargas con nómina', null, 'Base distribuida'], 2);
        $libro->fila($res, 9, ['Sin nómina', null, 'Base pendiente'], 2);
        $libro->fila($res, 10, ['Total centro', null, 'Saldo sin asignar'], 2);
        foreach (['8' => 'Base distribuida', '9' => 'Variable', '11' => 'Total simulado'] as $j => $label) {
            $col = [8 => 'L', 9 => 'M', 11 => 'N'][$j];
            $res->setCellValue("N$j", $label)->setCellValue("O$j", "=SUM({$col}15:$col$r)");
        }
        $res->setCellValue('C9', $p > 1 ? "=SUM(PENDIENTES!C2:C$p)" : 0);
        $res->setCellValue('C10', "=SUM(CTRL!C2:C$i)")->setCellValue('C8', '=C10-C9');
        $res->setCellValue('F8', '=O8')->setCellValue('F9', $p > 1 ? "=SUM(PENDIENTES!E2:E$p)" : 0);
        $res->setCellValue('F10', "=SUM(CTRL!J2:J$i)");
        $res->setCellValue('N10', 'Diferencia de control')->setCellValue('O10', "=SUM(CTRL!F2:F$i)-SUM(F8:F10)");
        $control = $res->getCell('O10')->getCalculatedValue();
        $this->comprobar(is_numeric($control) && (float) $control === 0.0, 'La base distribuida, el saldo y los pendientes no cuadran con CTRL.');
        $libro->banda($res, 'N11:O11', '076F66');
        $res->freezePane('E15');
        foreach ([[$ctrl, 'K', $i], [$nomina, 'F', $n], [$pend, 'F', $p], [$asist, $fin, $a]] as [$hoja, $col, $ultima]) {
            $libro->tabla($hoja, $col, $ultima);
        }
        foreach ([[$res, 'O2:O3'], [$res, 'O8:O11'], [$res, 'F8:F10'], [$res, "H15:I$r"], [$res, "L15:N$r"],
            [$ctrl, "F2:J$i"], [$nomina, "F2:F$n"], [$pend, 'E2:E'.max(2, $p)], [$asist, "D2:$fin$a"]] as [$hoja, $rango]) {
            $hoja->getStyle($rango)->getNumberFormat()->setFormatCode(Libro::TARIFA);
        }
        FormatoProduccion::agregar($libro, $fuente['periodo'], $fuente['grupo'],
            collect($fuente['personas'])->sortBy('fila')->values()->all(),
            'Simulación por jornada · '.$res->getCell('C8')->getCalculatedValue().' con nómina · '
            .$res->getCell('C9')->getCalculatedValue().' pendientes · Sin cambios en liquidaciones', true);

        return $libro;
    }
}
