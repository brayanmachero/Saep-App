<?php

namespace Tests\Feature;

use App\Models\Rol;
use App\Models\User;
use App\Support\PdrDashboardNavigation;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ViewErrorBag;
use Mockery;
use Tests\TestCase;

class PdrIndicatorsNavigationTest extends TestCase
{
    private function signIn(array $modules): void
    {
        $u = Mockery::mock(User::class)->makePartial();
        $u->name = 'Prueba PDR';
        $u->setRelation('rol', new Rol(['nombre' => 'Prevencion']));
        $u->shouldReceive('tieneAcceso')->andReturnUsing(fn ($m, $a = 'puede_ver') => in_array($m, $modules, true) && $a === 'puede_ver');
        $this->actingAs($u)->withoutMiddleware();
        view()->share('errors', new ViewErrorBag);
    }

    public function test_hub_rejects_users_without_any_dashboard_permission(): void
    {
        $this->signIn([]);
        $this->get('/indicadores-pdr')->assertForbidden();
    }

    public function test_ccu_only_user_sees_only_the_authorized_view(): void
    {
        $this->signIn(['pdr_ccu_dashboard']);
        $this->assertCount(1, PdrDashboardNavigation::available(auth()->user()));
        $this->get('/indicadores-pdr')->assertOk()->assertSee('Observaciones CCU')->assertDontSee('Reportes preliminares PDR')->assertDontSee('Reglas de Oro SOP / PDR');
    }

    public function test_hub_lists_all_authorized_views_and_existing_routes_remain_protected(): void
    {
        $this->signIn(['kizeo_analytics', 'pdr_ccu_dashboard']);
        $response = $this->get('/indicadores-pdr');
        $response->assertOk()->assertSee('Charlas SOP')->assertSee('Reglas de Oro SOP / PDR')->assertSee('Observaciones CCU')->assertSee('Reportes preliminares PDR');
        $this->assertCount(4, PdrDashboardNavigation::available(auth()->user()));
        $this->assertContains('modulo:pdr_ccu_dashboard', app('router')->getRoutes()->getByName('pdr-ccu-dashboard.index')->gatherMiddleware());
        $this->assertContains('modulo:kizeo_analytics', app('router')->getRoutes()->getByName('reglas-oro.index')->gatherMiddleware());
        if (is_dir(base_path('.codex'))) {
            file_put_contents(base_path('.codex/preview-pdr-hub.html'), $response->getContent());
        }
    }

    public function test_charts_handle_zero_data_and_keep_exact_values(): void
    {
        $html = Blade::render('<x-pdr-donut :counts="$counts" label="Tipo" />', ['counts' => collect(['A' => 3, 'B' => 1])]);
        $this->assertStringContainsString('75%', $html);
        $this->assertStringContainsString('25%', $html);
        $this->assertStringNotContainsString('<svg', Blade::render('<x-pdr-donut :counts="$counts" label="Tipo" />', ['counts' => collect()]));
        $line = Blade::render('<x-pdr-trend :counts="$counts" label="Mes" />', ['counts' => collect(['2027-01' => 0])]);
        $this->assertStringNotContainsString('NaN', $line);
        $this->assertStringContainsString('2027-01',$line);
    }
}
