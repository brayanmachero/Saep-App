<?php

namespace App\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

class HorarioReservaPortal
{
    public static function minimo(?CarbonInterface $referencia = null): Carbon
    {
        $ahora = $referencia ? Carbon::instance($referencia) : Carbon::now();
        $corte = (int) config('services.reservas_vehiculos.same_day_cutoff_hour', 16);
        $min = $ahora->copy()->ceilMinutes(15);
        if ($ahora->hour >= $corte || !$min->isSameDay($ahora) || $min->hour >= 17) {
            return $ahora->addDay()->setTime(8, 0);
        }

        return $min->hour < 8 ? $min->setTime(8, 0) : $min;
    }

    public static function fecha(string $valor): Carbon
    {
        if (!preg_match('/^\d{4}-\d\d-\d\d[T ]\d\d:\d\d(:00)?$/D', $valor)) {
            throw ValidationException::withMessages(['inicio'=>'Elige una fecha y hora válidas de Chile.']);
        }
        $hora = str_replace('T', ' ', substr($valor, 0, 16));
        try {
            $fecha = Carbon::createFromFormat('!Y-m-d H:i', $hora);
        } catch (\Throwable) {
            $fecha = null;
        }
        if (!$fecha || $fecha->format('Y-m-d H:i') !== $hora) {
            throw ValidationException::withMessages(['inicio'=>'La fecha indicada no existe.']);
        }

        return $fecha;
    }

    /** @return list<array{Carbon,Carbon}> */
    public static function jornadas(Carbon $inicio, Carbon $termino, bool $semana): array
    {
        if ($semana) {
            if (!$inicio->isMonday() || $inicio->format('H:i') !== '08:00'
                || !$termino->equalTo($inicio->copy()->addDays(4)->setTime(17, 0))) {
                throw ValidationException::withMessages(['inicio'=>'La semana completa va de lunes a viernes, de 08:00 a 17:00 cada día.']);
            }
            return array_map(fn ($dia) => [
                $inicio->copy()->addDays($dia), $inicio->copy()->addDays($dia)->setTime(17, 0),
            ], range(0, 4));
        }

        if (!$inicio->isSameDay($termino) || $inicio->hour < 8 || $termino->gt($inicio->copy()->setTime(17, 0))
            || $inicio->minute % 15 || $termino->minute % 15 || $termino->lte($inicio)) {
            throw ValidationException::withMessages(['termino'=>'Elige un tramo del mismo día entre 08:00 y 17:00, en intervalos de 15 minutos.']);
        }
        return [[$inicio, $termino]];
    }

    public static function validarAmpliacion(CarbonInterface $fin, CarbonInterface $nuevo): void
    {
        if (!$nuevo->isFuture() || !$nuevo->isSameDay($fin) || $nuevo->minute % 15 ||
            $nuevo->gt($fin->copy()->setTime(17, 0)) || $nuevo->hour < 8) {
            throw ValidationException::withMessages(['termino'=>'Solo puedes ampliar hasta las 17:00 del mismo día en intervalos de 15 minutos. Para un regreso posterior, informa un retraso a Bodega.']);
        }
    }
}
