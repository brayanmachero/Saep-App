<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

class RecruitmentTalanaCenters
{
    private const CACHE_KEY = 'recruitment-talana-centers-v1';

    public function refresh(): array
    {
        $centers = [];
        $companyNames = config('services.recruitment_catalog.company_names', ['SUB' => 'SAEP', 'EST' => 'SAEP EST']);
        foreach (config('services.talana.inventory_companies', ['SUB' => 1039, 'EST' => 1081]) as $mode => $companyId) {
            $rows = app(TalanaService::class)->centrosCosto((int) $companyId);
            if ($rows === []) {
                throw new \RuntimeException('Talana devolvió un catálogo vacío; se conserva la última sincronización.');
            }
            foreach ($rows as $row) {
                if ((int) $row['empresa'] !== (int) $companyId || empty($row['id']) || trim($row['nombre']) === '') {
                    throw new \RuntimeException('Talana devolvió un centro sin identidad o empresa válida.');
                }
                if (! $row['vigente']) {
                    continue;
                }
                $centers[] = [
                    'id' => 'talana-'.$row['id'],
                    'name' => trim($row['nombre']),
                    'company' => $companyNames[$mode],
                    'master_code' => $row['codigo'].'-'.$mode,
                ];
            }
        }
        $snapshot = ['updated_at' => now()->toIso8601String(), 'centers' => $centers];
        // Publish both companies together; a failed refresh preserves the previous snapshot.
        Cache::forever(self::CACHE_KEY, $snapshot);

        return $snapshot;
    }

    public function snapshot(): array
    {
        $snapshot = Cache::get(self::CACHE_KEY);
        if ($snapshot === null) {
            throw new \RuntimeException('Ejecuta recruitment:sync-centers antes de habilitar el catálogo.');
        }

        return $snapshot;
    }
}
