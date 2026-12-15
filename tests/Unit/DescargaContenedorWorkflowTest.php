<?php

namespace Tests\Unit;

use App\Models\DescargaContenedor;
use App\Models\DescargaContenedorParticipante;
use Illuminate\Support\Collection;
use Tests\TestCase;

class DescargaContenedorWorkflowTest extends TestCase
{
    public function test_equal_payouts_are_whole_pesos_independent_of_displayed_percentages(): void
    {
        foreach ([[33000, 3, 11000], [30000, 6, 5000], [10000, 7, 1428], [10001, 2, 5000], [320.83, 3, 106], [1, 3, 0]] as [$total, $n, $expected]) {
            $shares = collect(array_fill(0, $n, DescargaContenedor::cuotaEnCentesimas($n) / 100));
            $amounts = DescargaContenedor::montosParticipantes($total, $shares);
            $this->assertSame(array_fill(0, $n, $expected), $amounts->all());
            $this->assertGreaterThanOrEqual(0, $total - $amounts->sum());
            $this->assertLessThan($n, $total - $amounts->sum());
        }

        $this->assertSame([null, null], DescargaContenedor::montosParticipantes(null, collect([50, 50]))->all());
        $this->assertSame([320.83], DescargaContenedor::montosParticipantes(320.83, collect([100]))->all());
        $this->assertSame([6000.6, 4000.4], DescargaContenedor::montosParticipantes(10001, collect([60, 40]))->all());
    }

    public function test_tariff_blocker_explains_that_payment_is_completed_from_the_fact_tariff(): void
    {
        $descarga = new DescargaContenedor([
            'estado' => 'borrador',
            'fecha' => '2026-07-22',
            'contenedor' => 'MRKU0666691',
            'bodega' => 'Campos de Chile',
            'fact_codigo' => 'CNT001',
            'requiere_revision_tarifa' => false,
        ]);
        $descarga->setRelation('participantes', new Collection([
            new DescargaContenedorParticipante(['porcentaje_participacion' => 100]),
        ]));

        $action = $descarga->validationNextAction();

        $this->assertSame('Completar tarifa FACT', $action['label']);
        $this->assertSame('#tarifa_picker', $action['anchor']);
    }
}
