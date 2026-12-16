<?php

namespace App\Services\Contenedores;

use App\Models\DescargaContenedor;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class TablaDescargas
{
    public const FORMATOS = [
        'general' => 'General · Campos de Chile / DHL',
        'penon' => 'El Peñón · Recepción',
        'quilicura' => 'Quilicura / Benedor',
        'obs' => 'Brazo / Perros y Gatos',
        'maersk' => 'Maersk',
        'transporte' => 'Transporte / E-commerce',
    ];

    public static function formatoGrupo(?string $grupo): ?string
    {
        return match (Str::upper(Str::ascii(trim((string) $grupo)))) {
            'BRAZOS', 'PERROS Y GATOS' => 'obs',
            'E-COMMERCE' => 'transporte',
            'MATTEL', 'LA VARA' => 'maersk',
            'EL PENON' => 'penon',
            'QUILICURA' => 'quilicura',
            'CAMPOS DE CHILE', 'DHL GLOBAL' => 'general',
            default => null,
        };
    }

    public static function formato(string $centro): string
    {
        $texto = Str::upper(Str::ascii($centro));

        return match (true) {
            Str::contains($texto, ['TRANSPORTE', 'ECOMMERCE', 'E-COMMERCE']) => 'transporte',
            Str::contains($texto, ['BRAZO', 'PERROS']) => 'obs',
            str_contains($texto, 'PENON') => 'penon',
            Str::contains($texto, ['QUILICURA', 'BENEDOR']) => 'quilicura',
            str_contains($texto, 'MAERSK') => 'maersk',
            default => 'general',
        };
    }

    public static function seccion(DescargaContenedor $d): string
    {
        return match (true) {
            str_contains(Str::upper($d->equipo_descarga ?? ''), 'BRAZO') => 'BRAZOS',
            $d->fact_codigo === 'CNT000' => 'SP',
            Str::startsWith($d->fact_codigo ?? '', ['AHL', 'REP', 'BRTR', 'BHTR', 'DESV', 'ETI', 'RMCT']),
            (bool) preg_match('/H[AO]ULL?ER/i', $d->contenedor ?? '') => 'ADICIONALES',
            str_starts_with($d->fact_codigo ?? '', 'PAS') => 'PASTAS',
            str_starts_with($d->fact_codigo ?? '', 'ACE') => 'ACEITES',
            str_starts_with($d->fact_codigo ?? '', 'CNT') => 'CONT',
            default => 'OTROS',
        };
    }

    public function agregar(Libro $libro, Collection $datos, string $nombre, string $formato, bool $cliente = false): Worksheet
    {
        $transporte = $formato === 'transporte';
        $turno = $formato === 'quilicura';
        $obs = !$cliente && in_array($formato, ['penon', 'obs'], true);
        $pagos = !$cliente && $formato === 'penon';
        $titulos = ['OPERACIÓN', $formato === 'maersk' ? 'OPERACIÓN' : 'BODEGA', $turno ? 'ENCARGADO' : 'SUP. EQUIPO',
            'FACTURACION', 'FECHA', 'Contenedor', 'E.Descarga', 'H.Cita', 'Hi DESCARGA', 'Ht DESCARGA',
            'Item', 'Cajas', 'Pallets', 'Productos', 'Observación', 'AÑO', 'MES', 'SEMANA', 'DIA'];
        $anchos = [18, 26, 26, 17, 14, 21, 18, 12, 14, 14, 9, 11, 11, 26, 34, 9, 16, 11, 16];
        if ($transporte) {
            array_shift($titulos);
            array_shift($anchos);
        }
        $extras = $turno ? ['DIA.1.0', 'DATO.', 'FACT.', 'TURNO'] : ['DATO.', 'FACT.'];
        if ($obs) {
            array_push($extras, 'OBS', 'OBS WALMART');
        }
        if ($pagos) {
            array_push($extras, 'A PAGAR', 'A PAGAR 9%');
        }
        $titulos = array_merge($titulos, $extras);
        $hoja = $libro->hoja($nombre, array_merge($anchos, array_fill(0, count($extras), 19)), '078078');
        $libro->encabezado($hoja, $titulos);
        $ultima = Coordinate::stringFromColumnIndex(count($titulos));
        $libro->banda($hoja, ($transporte ? 'O' : 'P')."1:{$ultima}1", '2877AC');
        $n = 1;
        foreach ($datos as $d) {
            ++$n;
            $fila = [$d->operacion, $d->bodega, $d->supervisor_nombre, $d->facturacion_mes,
                Date::PHPToExcel($d->fecha), $d->contenedor, $d->equipo_descarga,
                $this->hora($d->hora_cita), $this->hora($d->hora_inicio_descarga), $this->hora($d->hora_termino_descarga),
                $d->item, $d->cajas, $d->pallets === null ? null : (float) $d->pallets, $d->producto,
                $cliente ? $d->observacion_cliente : $d->observacion, null,
                mb_strtoupper($d->fecha->locale('es')->translatedFormat('F')), null,
                mb_strtoupper($d->fecha->locale('es')->translatedFormat('l'))];
            if ($transporte) {
                array_shift($fila);
            }
            if ($turno) {
                $fila[] = (int) ($d->feriado || $d->fecha->isSunday());
            }
            array_push($fila, null, $d->fact_codigo);
            if ($turno) {
                $fila[] = $d->turno;
            }
            if ($obs) {
                array_push($fila, $d->observacion_interna, $d->observacion_cliente);
            }
            $libro->fila($hoja, $n, $fila);
            $fecha = ($transporte ? 'D' : 'E').$n;
            $contenedor = ($transporte ? 'E' : 'F').$n;
            $hoja->setCellValue(($transporte ? 'O' : 'P').$n, "=YEAR($fecha)");
            $hoja->setCellValue(($transporte ? 'Q' : 'R').$n, "=WEEKNUM($fecha,1)");
            $hoja->setCellValue(($transporte ? 'S' : ($turno ? 'U' : 'T')).$n, "=LEN($contenedor)");
            if ($pagos && !$d->requiere_revision_tarifa && $d->pago_colaborador_snapshot !== null) {
                $hoja->setCellValue("X$n", (float) $d->pago_colaborador_snapshot);
                $hoja->setCellValue("Y$n", "=ROUND(X$n*(1+3000/33000),2)");
            }
        }
        if ($n > 1) {
            $hoja->getStyle($transporte ? "D2:D$n" : "E2:E$n")->getNumberFormat()->setFormatCode('dd-mm-yyyy');
            $hoja->getStyle($transporte ? "G2:I$n" : "H2:J$n")->getNumberFormat()->setFormatCode('hh:mm');
            if ($pagos) {
                $hoja->getStyle("X2:Y$n")->getNumberFormat()->setFormatCode(Libro::TARIFA);
            }
            $libro->tabla($hoja, $ultima, $n);
        }

        return $hoja;
    }

    private function hora(?string $valor): ?float
    {
        if (!$valor) {
            return null;
        }
        [$h, $m] = explode(':', $valor);

        return ((int) $h * 60 + (int) $m) / 1440;
    }
}
