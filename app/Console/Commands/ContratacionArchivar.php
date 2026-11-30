<?php

namespace App\Console\Commands;

use App\Models\PostulanteContratacion;
use App\Services\ContratacionArchivoService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ContratacionArchivar extends Command
{
    protected $signature = 'contratacion:archivar {--apply : Retirar originales verificados} {--limit=200} {--id= : Limitar a un expediente}';
    protected $description = 'Conserva la ficha SharePoint y retira originales locales mayores de 30 dias; simulacion por defecto';

    public function handle(ContratacionArchivoService $service): int
    {
        $lock = Cache::lock('contratacion-archivo-30-dias', 14400);
        if (!$lock->get()) { $this->error('Ya hay una ejecución activa.'); return self::FAILURE; }
        $stats = ['evaluados' => 0, 'verificados' => 0, 'archivados' => 0, 'bytes' => 0, 'omitidos' => []];
        try {
            // El portal antiguo está en lectura; no competir con cargas del corte anterior.
            if ($this->option('apply') && !config('recruitment_cutover.unified_form_url')) {
                $this->error('La escritura documental antigua debe estar desactivada antes de aplicar.'); return self::FAILURE;
            }
            $limit = max(1, min(1000, (int) $this->option('limit')));
            $pending = PostulanteContratacion::query()->whereNotNull('documentos_purga_pendiente');
            if ($this->option('id')) $pending->whereKey($this->option('id'));
            if ($this->option('apply')) {
                foreach ($pending->limit($limit)->get() as $p) $stats['bytes'] += $service->finishPurge($p);
            }
            $query = PostulanteContratacion::query()->whereNull('documentos_archivados_at')->where('created_at', '<=', now()->subDays(30));
            if ($this->option('id')) $query->whereKey($this->option('id'));
            // Recorrer todos para que los primeros omitidos no bloqueen a los restantes.
            foreach ($query->orderBy('id')->lazyById(100) as $p) {
                $stats['evaluados']++;
                try {
                    $check = $service->inspect($p);
                    $stats['verificados']++;
                    if ($this->option('apply')) {
                        $stats['bytes'] += $service->archive($p, $check);
                        $stats['archivados']++;
                    } else $stats['bytes'] += $check['bytes'];
                } catch (\Throwable $e) {
                    $reason = $e instanceof \RuntimeException ? $e->getMessage() : 'error_verificacion';
                    // No incluir nombres, rutas personales ni respuestas Graph en la salida.
                    if (strlen($reason) > 80 || !preg_match('/^[a-z_]+$/', $reason)) $reason = 'error_verificacion';
                    $stats['omitidos'][$reason] = ($stats['omitidos'][$reason] ?? 0) + 1;
                }
                if ($stats['verificados'] >= $limit) break;
            }
            $stats['aplicado'] = (bool) $this->option('apply');
            $this->line(json_encode($stats));
            if ($this->option('apply')) Log::info('Contratacion archivo 30 dias', $stats);
            return self::SUCCESS;
        } finally { $lock->release(); }
    }
}
