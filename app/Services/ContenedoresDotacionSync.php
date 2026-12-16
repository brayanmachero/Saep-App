<?php

namespace App\Services;

use App\Models\TalanaTrabajador;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ContenedoresDotacionSync
{
    /** Actualiza solo fichas de contratos del ámbito de Contenedores. No toca centros operativos ni participaciones. */
    public function run(bool $dryRun = false): array
    {
        $normal = static fn ($text) => Str::of((string) $text)->ascii()->upper()->squish()->toString();
        $centros = DB::table('centros_costo')->where('activo', true)
            ->get(Schema::hasColumn('centros_costo', 'codigo_talana')
                ? ['id', 'nombre', 'codigo', 'codigo_talana'] : ['id', 'nombre', 'codigo']);
        $centrosPorNombre = $centros->groupBy(fn ($c) => $normal($c->nombre));
        $codigos = config('descarga_contenedores.centros_talana', []);
        $ids = $centros->filter(fn ($c) => in_array($c->codigo, $codigos, true)
            || in_array($c->codigo_talana ?? null, $codigos, true))->pluck('id')->all();
        $nombres = array_map($normal, config('descarga_contenedores.centros', []));
        $cargos = array_map($normal, config('descarga_contenedores.cargos', []));
        $locales = collect(config('descarga_contenedores.cargos_por_centro', []))
            ->mapWithKeys(fn ($puestos, $centro) => [$normal($centro) => array_map($normal, $puestos)]);
        $incluido = static fn ($centro, $id, $cargo) =>
            (in_array($id, $ids, true) || Str::contains($normal($centro), $nombres))
            && (Str::contains($normal($cargo), $cargos)
                || in_array($normal($cargo), $locales->get($normal($centro), []), true));
        $cargosPorNombre = DB::table('cargos')->get(['id','nombre'])->keyBy(fn ($c) => $normal($c->nombre));
        $rutKey = static fn ($rut) => strtoupper(preg_replace('/[.\s-]/', '', (string) $rut));

        // Primero resolver el último contrato iniciado por RUT, incluso si cambió de centro o fue finiquitado.
        $contratos = DB::table('talana_contratos as c')
            ->leftJoin('talana_personas as p', 'p.talana_id', '=', 'c.persona_talana_id')
            ->where(fn ($q) => $q->whereNull('c.desde')->orWhereDate('c.desde', '<=', now('America/Santiago')->toDateString()))
            ->orderByDesc('c.desde')
            // En altas simultáneas preferir el vínculo con la ficha de persona confirmada.
            ->orderByRaw("CASE WHEN p.rut IS NOT NULL
                AND UPPER(REPLACE(REPLACE(REPLACE(p.rut, '.', ''), '-', ''), ' ', '')) =
                    UPPER(REPLACE(REPLACE(REPLACE(c.persona_rut, '.', ''), '-', ''), ' ', ''))
                THEN 0 ELSE 1 END")
            ->orderByDesc('c.id')
            ->select(['c.id', 'c.talana_id', 'c.persona_talana_id', 'c.persona_nombre', 'c.persona_rut',
                'c.centro_costo_nombre', 'c.cargo_nombre', 'c.empresa_nombre', 'c.tipo_contrato_nombre',
                'c.desde', 'c.hasta', 'c.finiquitado', 'c.activo_talana', 'p.rut', 'p.nombre', 'p.apellido_paterno', 'p.apellido_materno']);

        return DB::transaction(function () use ($contratos, $incluido, $normal, $rutKey, $centrosPorNombre, $cargosPorNombre, $dryRun) {
            $workers = TalanaTrabajador::query()->get()->groupBy(fn ($w) => $rutKey($w->rut));
            $seen = [];
            $stats = ['nuevos' => 0, 'actualizados' => 0, 'desactivados' => 0, 'conflictos' => 0];
            foreach ($contratos->cursor() as $c) {
                $rut = $rutKey($c->rut ?: $c->persona_rut);
                if (!preg_match('/^\d{7,8}[\dK]$/', $rut) || isset($seen[$rut])) {
                    continue;
                }
                $seen[$rut] = true;
                $matches = $workers->get($rut, collect());
                $worker = $matches->first();
                $center = $centrosPorNombre->get($normal($c->centro_costo_nombre));
                $centroId = $center?->count() === 1 ? $center->first()->id : null;
                // Un contrato vencido puede estar renovándose. Un estado desconocido no equivale a inactivo.
                $vigente = !$c->finiquitado && ($c->activo_talana === null || $c->activo_talana);
                $antes = $worker && ($incluido($worker->centro_costo_nombre, $worker->centro_costo_id, $worker->cargo_nombre)
                    || $incluido($worker->centro_operativo_nombre, $worker->centro_operativo_id, $worker->cargo_nombre));
                if (!$antes && (!$vigente || !$incluido($c->centro_costo_nombre, $centroId, $c->cargo_nombre))) {
                    continue;
                }
                // Un alta manual o un RUT ambiguo se debe revisar, nunca sobrescribir ni duplicar.
                if ($matches->count() > 1 || ($worker && $worker->origen !== 'talana_contratos')) {
                    $stats['conflictos']++;
                    continue;
                }
                if (!$vigente) {
                    if ($worker->activo) {
                        $stats['desactivados']++;
                        if (!$dryRun) {
                            $worker->update(['activo' => false]);
                        }
                    }
                    continue;
                }
                $nombre = trim((string) ($c->nombre ?: $c->persona_nombre));
                if ($nombre === '' || !$c->persona_talana_id || !$c->cargo_nombre || !$c->centro_costo_nombre) {
                    $stats['conflictos']++;
                    continue;
                }
                $worker ??= new TalanaTrabajador();
                $worker->fill([
                    'talana_id' => (string) $c->persona_talana_id,
                    'rut' => $rut, 'nombre' => $nombre,
                    'apellido_paterno' => $c->nombre ? $c->apellido_paterno : null,
                    'apellido_materno' => $c->nombre ? $c->apellido_materno : null,
                    'centro_costo_nombre' => trim($c->centro_costo_nombre), 'centro_costo_id' => $centroId,
                    'cargo_nombre' => trim($c->cargo_nombre), 'cargo_id' => $cargosPorNombre->get($normal($c->cargo_nombre))?->id,
                    'razon_social' => $c->empresa_nombre, 'tipo_nomina' => $c->tipo_contrato_nombre,
                    'fecha_ingreso' => $c->desde, 'fecha_termino' => $c->hasta,
                    'origen' => 'talana_contratos', 'activo' => true,
                ]);
                if (!$worker->exists || $worker->isDirty() || ($worker->raw_payload['contrato_id'] ?? null) !== $c->id) {
                    $stats[$worker->exists ? 'actualizados' : 'nuevos']++;
                    if (!$dryRun) {
                        $worker->raw_payload = [...($worker->raw_payload ?? []), 'contrato_id' => $c->id, 'contrato_talana_id' => $c->talana_id];
                        $worker->save();
                    }
                }
            }

            return $stats;
        });
    }
}
