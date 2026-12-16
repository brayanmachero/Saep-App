<?php

namespace App\Http\Controllers;

use App\Models\InventarioCentroCosto;
use App\Services\MatrizEpp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MatrizEppController extends Controller
{
    public function index(Request $request)
    {
        $base = json_decode(file_get_contents(resource_path('epp-centros-rv01.json')), true, 512, JSON_THROW_ON_ERROR);
        $centros = InventarioCentroCosto::where('activo', true)->orderBy('nombre')->get(['id','codigo_origen','nombre']);
        $centro = $request->has('centro') ? $centros->firstWhere('id', $request->integer('centro'))
            : ($centros->first(fn ($c) => isset($base[$c->codigo_origen])) ?? $centros->first());
        abort_unless($centro, 404);
        $referencia = $base[$centro->codigo_origen] ?? null;
        $vigentes = MatrizEpp::publicadas();
        $historial = DB::table('epp_matrices')->where('centro_id', $centro->id)->latest('id')->get();
        $ultima = $historial->first();
        $catalogo = MatrizEpp::catalogo()->get()->filter([MatrizEpp::class, 'visible'])
            ->toBase()->sortBy('producto.nombre')->groupBy('producto.codigo');
        $filas = collect($referencia['filas'] ?? []);
        $sugeridos = $filas->filter(fn ($f) => $f['cantidad'] !== null && !$f['nota'] && empty($referencia['nota']))
            ->keyBy('codigo');
        $seleccion = $ultima ? json_decode($ultima->variantes, true)
            : $catalogo->only($sugeridos->keys()->all())->flatten(1)
                ->filter(fn ($v) => in_array($v->talla, $sugeridos[$v->producto->codigo]['tallas'], true))
                ->pluck('id')->all();
        return view('epp.matriz', compact('centros','centro','base','referencia','vigentes','historial','ultima','catalogo','filas','seleccion'));
    }

    public function guardar(Request $request, int $centro)
    {
        $data = $request->validate([
            'accion' => 'required|in:borrador,publicar,general',
            'version' => 'required|integer|min:0',
            'variantes' => 'required_if:accion,publicar|array|max:500',
            'variantes.*' => 'integer|min:1|distinct',
            'motivo' => 'required|string|max:500',
        ], [
            'variantes.required_if' => 'Elige al menos una talla o artículo para publicar.',
            'motivo.required' => 'Registra el motivo del cambio.',
            'motivo.max' => 'El motivo admite hasta 500 caracteres.',
        ]);
        DB::transaction(function () use ($centro, $data, $request) {
            InventarioCentroCosto::where('activo', true)->lockForUpdate()->findOrFail($centro);
            $last = DB::table('epp_matrices')->where('centro_id', $centro)->max('id');
            if ((int) $last !== (int) $data['version']) {
                throw ValidationException::withMessages(['version'=>'Otra persona modificó la matriz. Recarga antes de continuar.']);
            }
            $ids = array_map('intval', array_values($data['variantes'] ?? []));
            if (count($ids) !== MatrizEpp::catalogo()->whereKey($ids)->get()->filter([MatrizEpp::class,'visible'])->count()) {
                throw ValidationException::withMessages(['variantes'=>'La selección contiene artículos fuera del catálogo público. Revisa las tallas.']);
            }
            DB::table('epp_matrices')->insert([
                'centro_id'=>$centro, 'usuario_id'=>$request->user()->id, 'autor'=>$request->user()->name,
                'accion'=>$data['accion'], 'motivo'=>$data['motivo'], 'variantes'=>json_encode($ids, JSON_THROW_ON_ERROR),
                'created_at'=>now(),
            ]);
        });
        return redirect()->route('inventario-bodega.epp.matriz', ['centro'=>$centro])->with('matriz', match ($data['accion']) {
            'publicar'=>'Lista publicada para este centro.', 'general'=>'Se restableció el catálogo general.',
            default=>'Borrador guardado. El formulario público sigue igual.',
        });
    }
}
