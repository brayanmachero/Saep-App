<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class InspeccionPreventivaPdr extends Model
{
    protected $table = 'inspecciones_preventivas_pdr';

    protected $guarded = ['id'];

    protected $casts = [
        'fecha_inspeccion' => 'date',
        'kizeo_created_at' => 'datetime',
        'kizeo_updated_at' => 'datetime',
        'synced_at' => 'datetime',
        'detalle_medidas' => 'array',
        'acompanada' => 'boolean',
    ];

    public static function resumenDeMedidas(array $lines): array
    {
        $effective = collect($lines)->where('aplica', true);
        $tokens = static function (string $field) use ($effective): ?string {
            $values = $effective->pluck($field)->filter();
            return $values->isEmpty() ? null : '|'.$values->implode('|').'|';
        };

        return [
            'detalle_medidas' => $lines,
            'medidas_count' => $effective->count(),
            'medidas_resumen' => $lines === [] ? null : mb_substr(implode("\n", array_column($lines, 'descripcion')), 0, 4000),
            'frecuencias_text' => $tokens('frecuencia'),
            'verificaciones_text' => $tokens('verificacion'),
            'responsable_medida' => $effective->first()['responsable'] ?? null,
        ];
    }

    protected function centro(): Attribute
    {
        return Attribute::get(fn (?string $value) => Str::isUuid($value ?? '') ? null : $value);
    }
}
