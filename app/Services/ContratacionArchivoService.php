<?php

namespace App\Services;

use App\Models\PostulanteContratacion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ContratacionArchivoService
{
    public const FIELDS = ['carnet_frontal', 'carnet_reverso', 'certificado_afp', 'certificado_fonasa', 'licencia_conducir_frontal', 'licencia_conducir_reverso'];

    public function __construct(private OneDriveService $graph) {}

    public function inspect(PostulanteContratacion $p): array
    {
        $cutoff = now()->subDays(30);
        if (!$p->created_at || $p->created_at->gt($cutoff)) {
            throw new RuntimeException('menos_de_30_dias');
        }
        $sync = $p->syncLogs()->first();
        if (!$sync || $sync->status !== 'exitoso' || !$sync->sharepoint_item_id || !$sync->finished_at || !$sync->started_at) {
            throw new RuntimeException('sin_sincronizacion_exitosa');
        }
        $manifest = [];
        foreach (self::FIELDS as $field) {
            if (!$path = $p->$field) continue;
            $file = $this->localFile($path);
            if (!$file) throw new RuntimeException('original_ausente_o_ruta_insegura');
            $stat = stat($file);
            if ($stat['mtime'] > $cutoff->timestamp || $stat['mtime'] > $sync->started_at->timestamp) {
                throw new RuntimeException('documento_reciente_o_sync_desactualizado');
            }
            $shared = PostulanteContratacion::withTrashed()->where('id', '<>', $p->id)
                ->where(function ($q) use ($path) {
                    foreach (self::FIELDS as $other) $q->orWhere($other, $path);
                })->exists();
            if ($shared) throw new RuntimeException('original_compartido');
            $manifest[$field] = ['path' => $path, 'size' => $stat['size'], 'mtime' => $stat['mtime'], 'inode' => $stat['ino']];
        }
        if (!$manifest) throw new RuntimeException('sin_originales');
        $remote = $this->graph->readArchiveFicha($sync->sharepoint_site, $sync->sharepoint_item_id);
        if (!$remote || $remote['size'] !== (int) $sync->archivo_tamano) {
            throw new RuntimeException('ficha_remota_no_verificada');
        }
        if (strtotime($remote['modified_at']) > $sync->finished_at->timestamp + 120) {
            throw new RuntimeException('ficha_remota_modificada');
        }
        unset($remote['content']);
        $remote['site'] = $sync->sharepoint_site;
        $remote['fields'] = array_keys($manifest);
        $remote['sync_id'] = $sync->id;
        return ['remote' => $remote, 'manifest' => $manifest, 'bytes' => array_sum(array_column($manifest, 'size'))];
    }

    public function archive(PostulanteContratacion $p, array $inspection): int
    {
        // Persistir el enlace y la lista de retirada ANTES de eliminar un byte.
        DB::transaction(function () use ($p, $inspection) {
            $locked = PostulanteContratacion::whereKey($p->id)->lockForUpdate()->firstOrFail();
            if ($locked->documentos_archivados_at || $locked->syncLogs()->first()?->id !== $inspection['remote']['sync_id']) {
                throw new RuntimeException('expediente_modificado');
            }
            foreach ($inspection['manifest'] as $field => $entry) {
                if ($locked->$field !== $entry['path'] || !$this->unchanged($entry)) throw new RuntimeException('original_modificado');
            }
            $locked->forceFill([
                'archivo_sharepoint' => $inspection['remote'],
                'documentos_purga_pendiente' => $inspection['manifest'],
                'documentos_archivados_at' => now(),
            ])->save();
        });
        return $this->finishPurge($p->fresh());
    }

    public function finishPurge(PostulanteContratacion $p): int
    {
        $pending = $p->documentos_purga_pendiente ?? [];
        if (!$pending) return 0;
        $archive = $p->archivo_sharepoint;
        $remote = $this->graph->readArchiveFicha($archive['site'], $archive['item_id']);
        if (!$remote || !hash_equals($archive['sha256'], $remote['sha256'])) {
            throw new RuntimeException('ficha_remota_no_verificada');
        }
        $bytes = 0;
        foreach ($pending as $field => $entry) {
            if (!in_array($field, self::FIELDS, true)) throw new RuntimeException('campo_invalido');
            if ($p->$field !== $entry['path']) throw new RuntimeException('original_modificado');
            $absolute = Storage::disk('local')->path($entry['path']);
            if (file_exists($absolute) || is_link($absolute)) {
                if (!$this->unchanged($entry)) throw new RuntimeException('original_modificado');
                if (!Storage::disk('local')->delete($entry['path'])) throw new RuntimeException('borrado_fallido');
                $bytes += $entry['size'];
            }
            unset($pending[$field]);
            $p->forceFill([$field => null, 'documentos_purga_pendiente' => $pending ?: null])->save();
        }
        return $bytes;
    }

    private function localFile(string $path): ?string
    {
        if (!str_starts_with($path, 'contratacion/') || str_contains($path, '..') || str_contains($path, '\\')) return null;
        $root = realpath(Storage::disk('local')->path('contratacion'));
        $file = Storage::disk('local')->path($path);
        $real = realpath($file);
        return $root && $real && is_file($real) && !is_link($file) && str_starts_with($real, $root.DIRECTORY_SEPARATOR) ? $real : null;
    }

    private function unchanged(array $entry): bool
    {
        clearstatcache();
        if (!$file = $this->localFile($entry['path'])) return false;
        $s = stat($file);
        return $s['size'] === $entry['size'] && $s['mtime'] === $entry['mtime'] && $s['ino'] === $entry['inode'];
    }
}
