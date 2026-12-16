<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DescargaContenedorTarifa extends Model
{
    protected $table = 'descarga_contenedor_tarifas';

    protected $fillable = [
        'cliente',
        'centro_costo_id',
        'codigo',
        'proceso',
        'unidad_cobro',
        'unidad_pago',
        'costo_unitario',
        'pago_colaborador',
        'requiere_revision',
        'observaciones',
        'activo',
    ];

    protected $casts = [
        'costo_unitario' => 'decimal:2',
        'pago_colaborador' => 'decimal:2',
        'requiere_revision' => 'boolean',
        'activo' => 'boolean',
    ];

    public function unidad(string $concepto): string
    {
        $unidad = $this->getAttribute('unidad_'.$concepto);
        if ($unidad) {
            return $unidad;
        }

        // Valores observados en las plantillas WM. Cada tarifa puede sobrescribirlos.
        return match (true) {
            $this->cliente !== 'WM' => 'descarga',
            in_array($this->codigo, ['CAJ001', 'CAJ002'], true) => 'caja',
            $this->codigo === 'AHL001', $concepto === 'cobro' && $this->codigo === 'REP001' => 'pallet',
            default => 'descarga',
        };
    }

    public function importes(array $datos): array
    {
        $resultado = ['pago_unitario_snapshot' => $this->pago_colaborador];
        $revisar = $this->requiere_revision;
        foreach (['pago', 'cobro'] as $concepto) {
            $unidad = $this->unidad($concepto);
            $resultado["unidad_{$concepto}_snapshot"] = $unidad;
            $cantidad = match ($unidad) {
                'caja' => (float) ($datos['cajas'] ?? 0),
                'pallet' => round((float) ($datos['pallets'] ?? 0), 2),
                default => 1,
            };
            $pago = $concepto === 'pago';
            $precio = $pago ? $this->pago_colaborador : $this->costo_unitario;
            $total = $precio === null ? null : round($cantidad * (float) $precio, 2);
            if ($cantidad <= 0 || $total >= ($pago ? 1e10 : 1e16)) {
                $total = null;
                $revisar = true;
            }
            $resultado[$pago ? 'pago_colaborador_snapshot' : 'cobro_total_snapshot'] = $total;
        }

        return $resultado + ['requiere_revision_tarifa' => $revisar];
    }

    public function centroCosto()
    {
        return $this->belongsTo(CentroCosto::class, 'centro_costo_id');
    }
}
