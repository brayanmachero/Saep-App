<?php

namespace App\Services\Contenedores;

use App\Models\DescargaContenedor;
use App\Models\DescargaContenedorCarga;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class ConciliacionProforma
{
    // Solo los lotes de Excel conciliados internamente contienen esta ficha.
    public static function lotes()
    {
        return DescargaContenedorCarga::where('origen', 'excel')->whereNotNull('raw_payload->proforma');
    }

    public static function huella(DescargaContenedor $d): string
    {
        return hash('sha256', json_encode([
            $d->id, $d->carga_id, $d->fecha->toDateString(), $d->contenedor, $d->tarifa_cliente_snapshot,
            $d->fact_codigo, $d->unidad_cobro_snapshot, $d->costo_unitario_snapshot, $d->cobro_total_snapshot,
            $d->cajas, $d->pallets,
        ], JSON_THROW_ON_ERROR));
    }

    public static function firma(Collection $datos): string
    {
        return hash('sha256', $datos->sortBy('id')->map(self::huella(...))->implode(''));
    }

    private static function comprobar(bool $valido): void
    {
        if (!$valido) {
            throw ValidationException::withMessages(['tipo' => 'El lote cambió desde la conciliación. Revisa el detalle y las tarifas antes de descargar la proforma.']);
        }
    }

    public static function preparar(Collection $datos, array $filtros): array
    {
        $ids = $datos->pluck('carga_id')->filter()->unique();
        $lotes = $ids->isEmpty() ? collect() : self::lotes()->whereKey($ids->all())->get()->keyBy('id');
        $ficha = [];
        $parcial = false;
        foreach ($lotes as $lote) {
            $info = $lote->raw_payload['proforma'];
            $filas = $datos->where('carga_id', $lote->id);
            if ($filas->count() === $lote->filas_creadas && $filas->count() === $datos->count()) {
                self::comprobar(self::firma($datos) === $info['firma']);
                if ($filtros['periodo'] !== $info['periodo'] || $filtros['formato'] !== TablaDescargas::formatoGrupo($info['grupo'])) {
                    throw ValidationException::withMessages(['tipo' => 'El período o el formato difiere del original. Usa la descarga por lote conciliado.']);
                }
                if (!empty($filtros['ajuste']) && isset($info['descuento'])) {
                    throw ValidationException::withMessages(['ajuste' => 'El lote ya incluye el descuento de la proforma original. Deja el ajuste vacío.']);
                }
                $ficha = $info;
            } elseif (isset($info['descuento'])) {
                $parcial = true;
            }
        }
        if (isset($filtros['carga_id'])) {
            self::comprobar(!empty($ficha));
        }

        // Nunca se persiste la representación del cliente en la descarga operativa.
        $detalle = $datos->map(function ($d) use ($lotes) {
            $cambio = $lotes->get($d->carga_id)?->raw_payload['proforma']['correcciones'][$d->id] ?? null;
            if (!$cambio) {
                return $d;
            }
            self::comprobar(self::huella($d) === $cambio['origen']);
            $cliente = clone $d;
            if (isset($cambio['fact'])) {
                self::comprobar($d->unidad_cobro_snapshot === 'descarga');
                $cliente->fact_codigo = $cambio['fact'];
                $cliente->tarifa_proceso_snapshot = $cambio['proceso'];
                $cliente->costo_unitario_snapshot = $cambio['precio'];
                $cliente->cobro_total_snapshot = $cambio['precio'];
            }
            foreach (['cajas', 'pallets'] as $campo) {
                if (array_key_exists($campo, $cambio)) {
                    self::comprobar($d->unidad_cobro_snapshot === 'descarga');
                    $cliente->$campo = $cambio[$campo];
                }
            }

            return $cliente;
        });

        return [$detalle, $ficha, $parcial];
    }
}
