<?php

namespace App\Services;

use App\Models\InventarioVariante;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MatrizEpp
{
    public static function catalogo()
    {
        return InventarioVariante::with('producto')->where('activo', true)
            ->whereHas('producto', fn ($q) => $q->where('activo', true));
    }

    public static function visible(InventarioVariante $variant): bool
    {
        $type = Str::lower(trim(Str::ascii($variant->producto->tipo ?? '')));
        $category = Str::lower(trim(Str::ascii($variant->producto->categoria ?? '')));
        if (in_array($type, ['uniforme', 'uniformes'], true) || $category === 'calzado') return false;
        $name = Str::lower(Str::ascii($variant->producto->nombre));
        return !preg_match('/\b(poleras?|pantalon(?:es)?|zapatos?|botin(?:es)?|micropolar(?:es)?|parkas?|jardineras?|primeras?\s+capas?|cuellos?|gorros?|geologos?|chalecos?\s+citylux)\b/', $name);
    }

    // La última publicación sigue vigente mientras Bodega prepara otro borrador.
    public static function publicadas(?int $centro = null): array
    {
        $ids = DB::table('epp_matrices')->selectRaw('MAX(id)')
            ->when($centro, fn ($q) => $q->where('centro_id', $centro))
            ->whereIn('accion', ['publicar', 'general'])->groupBy('centro_id');

        return DB::table('epp_matrices')->whereIn('id', $ids)->where('accion', 'publicar')
            ->pluck('variantes', 'centro_id')->map(fn ($json) => json_decode($json, true, 512, JSON_THROW_ON_ERROR))->all();
    }
}
