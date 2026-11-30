<?php

namespace Tests\Feature;

use App\Services\KizeoService;
use App\Support\PdrHistoricalLabels;
use Mockery;
use Tests\TestCase;

class PdrHistoricalLabelsTest extends TestCase
{
    public function test_resolves_known_historical_ids_and_preserves_unknown_evidence(): void
    {
        $known = 'a29ac3fe-e5fd-4d56-a03c-0c78adb92dc4';
        $unknown = 'a028a980-7db9-4779-a66c-10c67431fca1';
        $api = Mockery::mock(KizeoService::class);
        $api->shouldReceive('getListItems')->once()->with('466395')->andReturn([['id' => $known, 'label' => 'Atrapamiento entre objetos']]);
        $resolver = new PdrHistoricalLabels($api);
        $raw = $resolver->resolve('contacto', $known.', '.$unknown);
        $this->assertSame('Atrapamiento entre objetos, '.$unknown, $raw);
        $this->assertSame('Atrapamiento entre objetos, Categoría histórica sin etiqueta', PdrHistoricalLabels::display($raw));
        $this->assertSame('Manos', $resolver->resolve('cuerpo', 'Manos'));
        Mockery::close();
    }
}
