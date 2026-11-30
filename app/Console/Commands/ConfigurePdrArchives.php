<?php

namespace App\Console\Commands;

use App\Models\KizeoAutomationRule;
use App\Support\PdrArchiveCatalog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ConfigurePdrArchives extends Command
{
    protected $signature = 'kizeo:configure-pdr-archives {--apply : Guardar las reglas; por defecto solo muestra la propuesta}';
    protected $description = 'Configura archivo PDR/SOP para registros creados desde diciembre 2026 sin mover históricos';

    public function handle(): int
    {
        $forms = PdrArchiveCatalog::forms();
        $this->table(['Formulario', 'Carpeta', 'Nombre PDF'], collect($forms)->map(function ($f, $id) {
            return [$id, $f[0].'/{pdr_anio}/{pdr_mes}/{pdr_cd}', $this->filename($f)];
        })->all());
        if (!$this->option('apply')) return self::SUCCESS;
        $backup = 'private/pdr-archive-rules-'.now()->format('Ymd-His').'.json';
        Storage::disk('local')->put($backup, KizeoAutomationRule::whereIn('form_id', array_keys($forms))->get()->toJson(JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        DB::transaction(function () use ($forms) {
            foreach ($forms as $id => $form) {
                $name = $form[0].' | desde 2026-12';
                foreach (KizeoAutomationRule::active()->forForm((string)$id)->where('name', '!=', $name)->get() as $old) {
                    $conditions = collect($old->conditions ?? [])->reject(fn($c) => ($c['field'] ?? '') === 'pdr_archive_version')->values()->all();
                    $conditions[] = ['field'=>'pdr_archive_version', 'operator'=>'not_equals', 'value'=>PdrArchiveCatalog::VERSION];
                    $old->update(['conditions'=>$conditions]);
                }
                KizeoAutomationRule::updateOrCreate(['form_id'=>(string)$id, 'name'=>$name], [
                    'form_name'=>$form[0], 'enabled'=>true, 'priority'=>5,
                    'conditions'=>[['field'=>'pdr_archive_version', 'operator'=>'equals', 'value'=>PdrArchiveCatalog::VERSION]],
                    'sharepoint_site'=>'PDR', 'sharepoint_folder'=>$form[0],
                    'folder_template'=>'{pdr_anio}/{pdr_mes}/{pdr_cd}',
                    'filename_template'=>$this->filename($form), 'export_id'=>$form[4], 'continue_legacy'=>false,
                ]);
            }
        });
        $this->info('17 reglas guardadas. Respaldo: '.$backup.'. No se movieron ni reprocesaron archivos.');
        return self::SUCCESS;
    }

    private function filename(array $form): string
    {
        return '{pdr_fecha} - '.implode(' - ', array_map(fn($i)=>'{pdr_parte_'.$i.'}', range(1,count($form[3])))).'.pdf';
    }
}
