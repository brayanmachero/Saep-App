<?php

namespace App\Jobs;

use App\Models\ReservaVehiculo;
use App\Services\ReservaVehiculoService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class PublicarJornadaReservaVehiculo implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 60;

    public int $tries = 3;

    public array $backoff = [30, 120];

    public function __construct(public readonly int $reservaId) {}

    public function handle(ReservaVehiculoService $servicio): void
    {
        $reserva = ReservaVehiculo::with('vehiculo')
            ->whereNotNull('serie_uuid')
            ->where('estado', 'CONFIRMADA')
            ->find($this->reservaId);

        if ($reserva && !$reserva->eventos()->where('accion', 'TEAMS_NOTIFICADO')->exists()) {
            $servicio->publicarReserva($reserva);
        }
    }
}
