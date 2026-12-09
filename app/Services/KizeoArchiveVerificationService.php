<?php

namespace App\Services;

use App\Models\KizeoAutomationRun;
use App\Support\KizeoAutomationDisplay as Display;
use App\Support\PdrArchiveCatalog;
use Illuminate\Support\Facades\DB;

class KizeoArchiveVerificationService
{
    public function __construct(private KizeoService $kizeo, private OneDriveService $drive) {}

    public function run(int $id): void
    {
        $check = DB::table('kizeo_archive_checks')->find($id);
        if (! $check || $check->status === 'completed') {
            return;
        }
        DB::table('kizeo_archive_checks')->where('id', $id)->update(['status' => 'running', 'started_at' => now(), 'error' => null, 'updated_at' => now()]);
        DB::table('kizeo_archive_check_items')->where('check_id', $id)->delete();
        $errors = [];
        foreach (PdrArchiveCatalog::forms() as $form => $config) {
            try {
                $rows = $this->kizeo->getFormData((string) $form, true);
            } catch (\Throwable$e) {
                $errors[] = $config[0].': '.$e->getMessage();

                continue;
            }
            foreach ($rows as $row) {
                $created = substr($row['create_time'] ?? '', 0, 10);
                $answered = substr($row['answer_time'] ?? '', 0, 10);
                if ($created < '2026-11-01' || ! in_array($row['direction'] ?? '', ['Terminado', 'Registrado'])) {
                    continue;
                }
                $inPeriod = fn ($d) => $d >= $check->from_date && $d <= $check->to_date;
                if (! $inPeriod($created) && ! $inPeriod($answered)) {
                    continue;
                }
                $run = KizeoAutomationRun::where('form_id', $form)->where('data_id', $row['id'])->where('status', 'success')->latest('id')->first();
                $status = 'missing';
                $file = null;
                $error = null;
                $path = $run?->sharepoint_path;
                try {
                    if ($path && str_starts_with($path, $config[0].'/')) {
                        $file = $this->drive->getFileMetadataForSite('PDR', $path);
                    }
                    if ($file && ($file['size'] ?? 0) > 100 && ($file['file']['mimeType'] ?? '') === 'application/pdf') {
                        $status = 'verified';
                    } else {
                        $error = $path ? 'No se confirmó un PDF en la carpeta vigente.' : 'No existe un guardado exitoso registrado para este formulario y registro.';
                    }
                } catch (\Throwable$e) {
                    $status = 'unverified';
                    $error = $e->getMessage();
                }
                $priorError = KizeoAutomationRun::where('form_id', $form)->where('data_id', $row['id'])->where('status', 'error')->exists();
                $previous = DB::table('kizeo_archive_check_items')->where('check_id', '<', $id)->where('form_id', $form)->where('data_id', $row['id'])->whereNotNull('metadata->incident_note')->latest('id')->value('metadata');
                $metadata = ['prior_error' => $priorError, 'answer_time' => $row['answer_time'] ?? null];
                if ($previous) {
                    $metadata['incident_note'] = json_decode($previous, true)['incident_note'];
                }
                DB::table('kizeo_archive_check_items')->updateOrInsert(['check_id' => $id, 'form_id' => (string) $form, 'data_id' => (string) $row['id']], [
                    'category' => Display::category((string) $form), 'form_name' => $config[0], 'center' => Display::center($path),
                    'source_created_at' => $row['create_time'] ?? null, 'activity_date' => preg_match('/^\d{4}-\d{2}-\d{2}/', basename($path ?? ''), $m) ? $m[0] : null,
                    'status' => $status, 'sharepoint_path' => $path, 'file_item_id' => $file['id'] ?? null, 'size' => $file['size'] ?? null, 'web_url' => $file['webUrl'] ?? null,
                    'error' => $error, 'metadata' => json_encode($metadata), 'checked_at' => now(),
                ]);
            }
        }
        $counts = DB::table('kizeo_archive_check_items')->where('check_id', $id)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        DB::table('kizeo_archive_checks')->where('id', $id)->update([
            'status' => $errors || ($counts['unverified'] ?? 0) > 0 ? 'partial' : 'completed', 'total' => $counts->sum(), 'verified' => $counts['verified'] ?? 0, 'missing' => $counts['missing'] ?? 0, 'unverified' => $counts['unverified'] ?? 0,
            'error' => $errors ? implode("\n", $errors) : null, 'finished_at' => now(), 'updated_at' => now(),
        ]);
    }
}
