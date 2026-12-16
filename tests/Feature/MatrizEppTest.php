<?php

namespace Tests\Feature;

use App\Http\Middleware\ForcePasswordChange;
use App\Http\Middleware\VerificarConsentimientoDatos;
use App\Models\InventarioCentroCosto;
use App\Models\InventarioProducto;
use App\Models\Rol;
use App\Models\User;
use App\Services\MatrizEpp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class MatrizEppTest extends TestCase
{
    use RefreshDatabase;

    public function test_matrix_controls_public_orders_only_after_publication(): void
    {
        $this->withoutMiddleware([ForcePasswordChange::class, VerificarConsentimientoDatos::class]);
        Http::preventStrayRequests();
        $user = User::create(['name'=>'Prueba', 'email'=>'matriz.test@saep.cl', 'password'=>bcrypt('test'), 'activo'=>true,
            'rol_id'=>Rol::where('codigo','BODEGA_VEHICULOS')->firstOrFail()->id]);
        $this->actingAs($user);
        $center = InventarioCentroCosto::create(['nombre'=>'CENTRO PRUEBA','nombre_normalizado'=>'centro prueba','codigo_origen'=>'8-SUB','activo'=>true]);
        $other = InventarioCentroCosto::create(['nombre'=>'OTRO','nombre_normalizado'=>'otro','activo'=>true]);
        $item = InventarioProducto::create(['nombre'=>'Guante especial','codigo'=>'TEST-EPP','activo'=>true]);
        $first = $item->variantes()->create(['talla'=>'S','activo'=>true])->id;
        $second = $item->variantes()->create(['talla'=>'M','activo'=>true])->id;
        $guante = InventarioProducto::create(['nombre'=>'Guante Pu-Flex','codigo'=>'GUANTE-PU-FLEX-EUROGLOVES-NITRILO-RAC','activo'=>true]);
        $suggested = $guante->variantes()->create(['talla'=>'7','activo'=>true])->id;
        $guante->variantes()->create(['talla'=>'11','activo'=>true]);
        $this->get(route('epp.portal'))->assertOk()->assertViewHas('suggestions', [$center->id=>[$suggested]]);
        $excluded = InventarioProducto::create(['nombre'=>'Chaleco Citylux','codigo'=>'TEST-EXC','activo'=>true])
            ->variantes()->create(['talla'=>'S','activo'=>true])->id;
        $url = route('inventario-bodega.epp.matriz.guardar',$center);
        $view = route('inventario-bodega.epp.matriz',['centro'=>$center->id]);
        $input = ['accion'=>'publicar','version'=>0,'variantes'=>[$first]];
        $this->post($url, $input)->assertForbidden();
        $user->update(['rol_id'=>Rol::where('codigo','BODEGA_JEFATURA')->firstOrFail()->id]);
        $this->actingAs($user->fresh());
        $this->get($view)->assertOk()->assertSee('CCU Modelo Sub')->assertSee('Guante especial')->assertDontSee('TEST-EXC');
        $this->post($url, ['variantes'=>[$excluded]]+$input)->assertSessionHasErrors('variantes');
        $this->post($url, ['motivo'=>str_repeat('a',501)]+$input)->assertSessionHasErrors('motivo');
        $this->post($url, ['accion'=>'borrador','motivo'=>'']+$input)->assertSessionHasNoErrors();
        $this->assertSame([],MatrizEpp::publicadas());
        $this->post($url, $input)->assertSessionHasErrors('version');
        $this->post($url, ['version'=>1]+$input)->assertSessionHasNoErrors();
        $this->post($url, ['version'=>2,'accion'=>'borrador','motivo'=>'Selección por centro','variantes'=>[$second]]+$input)->assertSessionHasNoErrors();
        $this->get(route('epp.portal'))->assertOk()->assertViewHas('matrices',[$center->id=>[$first]])->assertViewHas('suggestions', []);
        $this->get($view)->assertOk()->assertSee('Borrador sin publicar')
            ->assertSee('Motivo del cambio (opcional)')->assertSee('Selección por centro')
            ->assertSee('Lista publicada · 1 variante')->assertSee('Solo seleccionados')
            ->assertSee('Historial de cambios')->assertSee('Ver tallas')
            ->assertViewHas('seleccion', [$second])->assertViewHas('vigentes', [$center->id=>[$first]]);
        $order = ['folio'=>(string) Str::uuid(),'centro_id'=>$center->id,'mes'=>'2026-12','cantidades'=>[$second=>1]];
        $this->post(route('epp.store'),$order)->assertSessionHasErrors('cantidades');
        $this->assertDatabaseCount('solicitudes_epp',0);
        $this->post(route('epp.store'),['centro_id'=>$other->id]+$order)->assertSessionHas('pedido_ok');
        $this->post(route('epp.store'),['folio'=>(string) Str::uuid(),'cantidades'=>[$first=>2]]+$order)->assertSessionHas('pedido_ok');
        $this->post($url, ['version'=>3,'accion'=>'general']+$input)->assertSessionHasNoErrors();
        $this->assertSame([],MatrizEpp::publicadas());
        $this->assertDatabaseCount('epp_matrices',4);
        foreach (['borrador', 'publicar', 'general'] as $action) {
            $this->assertDatabaseHas('epp_matrices', ['centro_id'=>$center->id, 'accion'=>$action, 'motivo'=>'']);
        }

        \App\Models\InventarioUbicacion::create(['nombre'=>'Central','codigo'=>'SAEP-CENTRAL','activo'=>true]);
        $inbox = route('inventario-bodega.epp.index');
        $this->get($inbox)->assertOk()->assertSee('Seguimiento del pedido')->assertSee('Faltan 2 uds.')
            ->assertViewHas('counts', fn ($counts) => $counts['pendientes'] === 2 && $counts['todas'] === 2);
        $this->get($inbox.'?estado=completadas')->assertOk()->assertSee('Ver todas las solicitudes del mes');
        $this->get($inbox.'?buscar=sin-coincidencias')->assertOk()->assertSee('Quitar búsqueda');
        $this->get($inbox.'?mes='.now()->addMonthNoOverflow()->format('Y-m'))->assertOk()
            ->assertSee('2 pendientes')->assertSee('No se recibieron solicitudes')
            ->assertViewHas('counts', fn ($counts) => $counts['todas'] === 0);
    }
}
