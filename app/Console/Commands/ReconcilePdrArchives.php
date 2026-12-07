<?php

namespace App\Console\Commands;

use App\Models\KizeoAutomationRule;
use App\Models\KizeoAutomationRun;
use App\Services\KizeoAutomationService;
use App\Services\KizeoService;
use App\Services\OneDriveService;
use App\Support\PdrArchiveCatalog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class ReconcilePdrArchives extends Command
{
    protected $signature='kizeo:reconcile-pdr-archives {--batch=20261207} {--prepare} {--apply} {--form=} {--worker=0} {--workers=1} {--report}';
    protected $description='Concilia formularios completados con las carpetas nuevas; conserva históricos y registra cada recuperación';

    public function handle(KizeoService $kizeo, KizeoAutomationService $automation, OneDriveService $drive): int
    {
        $batch=(string)$this->option('batch');
        if (!preg_match('/^[a-zA-Z0-9_-]+$/',$batch)) return self::FAILURE;
        if ($this->option('form') && !PdrArchiveCatalog::supports((string)$this->option('form'))) return self::FAILURE;
        $dir=storage_path('app/private/pdr-reconcile/'.$batch);
        if (!is_dir($dir)) mkdir($dir,0700,true);
        if ($this->option('prepare')) {
            if (file_exists($dir.'/manifest.json')) { $this->error('El manifiesto ya existe; se conserva para reanudar.'); return self::FAILURE; }
            $manifest=[];
            foreach (PdrArchiveCatalog::forms() as $form=>$config) {
                $rule=KizeoAutomationRule::active()->forForm((string)$form)->where('sharepoint_folder',$config[0])->firstOrFail();
                $rows=$kizeo->getFormData((string)$form,true);
                foreach ($rows as $r) {
                    if (!in_array($r['direction']??'', ['Terminado','Registrado'])) continue;
                    if (!$this->inScope($r['create_time']??null)) continue;
                    $manifest[]=['form'=>(string)$form,'data'=>(string)$r['id'],'rule'=>$rule->id,'folder'=>$config[0],'created'=>$r['create_time']??null];
                }
                $this->line(json_encode(['form'=>$form,'rows'=>count($rows),'completed'=>count(array_filter($manifest,fn($r)=>$r['form']===(string)$form))]));
            }
            $this->save($dir.'/manifest.json',$manifest);
            return self::SUCCESS;
        }
        if (!file_exists($dir.'/manifest.json')) { $this->error('Preparar manifiesto primero.'); return self::FAILURE; }
        $manifest=json_decode(file_get_contents($dir.'/manifest.json'),true,512,JSON_THROW_ON_ERROR);
        // Corte confirmado por el usuario: creación en Kizeo, no fecha de actividad.
        // También protege manifiestos preparados antes de corregir el alcance.
        $manifest=array_values(array_filter($manifest,fn($item)=>$this->inScope($item['created']??null)));
        if ($this->option('report')) {
            $summary=[];
            foreach (PdrArchiveCatalog::forms() as $id=>$cfg) $summary[(string)$id]=['folder'=>$cfg[0],'total'=>0,'existing'=>0,'recovered'=>0,'error'=>0,'pending'=>0];
            foreach ($manifest as $item) {
                $state=$this->state($dir,$item);$key=$state['status']??'pending';
                if (!in_array($key,['existing','recovered','error']))$key='pending';
                $summary[$item['form']]['total']++;$summary[$item['form']][$key]++;
            }
            $this->save($dir.'/summary.json',$summary);
            $this->line(json_encode($summary,JSON_UNESCAPED_UNICODE));
            return self::SUCCESS;
        }
        if (!$this->option('apply')) { $this->info(count($manifest).' registros preparados. Usar --apply para recuperar.'); return self::SUCCESS; }
        $workers=(int)$this->option('workers');$worker=(int)$this->option('worker');
        if ($workers<1||$workers>16||$worker<0||$worker>=$workers) return self::FAILURE;
        $lock=Cache::lock('pdr-reconcile-'.$batch.'-'.$worker,86400);
        if (!$lock->get()) { $this->error('Worker ya activo.');return self::FAILURE; }
        try {
            foreach ($manifest as $index=>$item) {
                if ($this->option('form') && $item['form']!==(string)$this->option('form')) continue;
                if ($index%$workers!==$worker) continue;
                $state=$this->state($dir,$item);
                if (in_array($state['status']??'', ['existing','recovered'])) continue;
                $attempt=(int)($state['attempts']??0);
                for (;$attempt<3;$attempt++) {
                    try {
                        $run=KizeoAutomationRun::where('kizeo_automation_rule_id',$item['rule'])->where('data_id',$item['data'])->where('status','success')->latest('id')->first();
                        if ($run && str_starts_with($run->sharepoint_path,$item['folder'].'/') && $this->verify($drive,$run->sharepoint_path)) {
                            $this->saveState($dir,$item,['status'=>$attempt===0?'existing':'recovered','attempts'=>$attempt,'run'=>$run->id,'path'=>$run->sharepoint_path]);
                            break;
                        }
                        $result=$automation->process($item['form'],$item['data'],['recovery_batch'=>$batch]);
                        if ($result['failed']>0||$result['succeeded']!==1) throw new \RuntimeException(implode('; ',$result['errors'])?:'No hubo una única regla exitosa');
                        $run=KizeoAutomationRun::where('kizeo_automation_rule_id',$item['rule'])->where('data_id',$item['data'])->where('status','success')->latest('id')->firstOrFail();
                        if (!$this->verify($drive,$run->sharepoint_path)) throw new \RuntimeException('SharePoint no confirmó existencia y PDF del archivo');
                        $this->saveState($dir,$item,['status'=>'recovered','attempts'=>$attempt+1,'run'=>$run->id,'path'=>$run->sharepoint_path]);
                        break;
                    } catch (\Throwable $e) {
                        $this->saveState($dir,$item,['status'=>'error','attempts'=>$attempt+1,'error'=>$e->getMessage()]);
                        if ($attempt<2) usleep(1000000*($attempt+1));
                    }
                }
                $this->line(json_encode(['form'=>$item['form'],'data'=>$item['data'],'status'=>$this->state($dir,$item)['status']??'unknown']));
            }
            return self::SUCCESS;
        } finally { $lock->release(); }
    }

    private function inScope(?string $created): bool
    {
        $date=substr($created??'',0,10);
        $parsed=\DateTimeImmutable::createFromFormat('!Y-m-d',$date);
        return $parsed && $parsed->format('Y-m-d')===$date && $date>='2026-11-01';
    }

    private function verify(OneDriveService $drive,string $path): bool
    {
        $file=$drive->getFileMetadataForSite('PDR',$path);
        return $file && ($file['size']??0)>100 && ($file['file']['mimeType']??'')==='application/pdf';
    }

    private function state(string $dir,array $item): array
    {
        $path=$dir.'/'.$item['form'].'-'.$item['data'].'.json';
        return file_exists($path)?json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR):[];
    }

    private function saveState(string $dir,array $item,array $state): void
    {
        $this->save($dir.'/'.$item['form'].'-'.$item['data'].'.json',$item+$state+['updated_at'=>now()->toIso8601String()]);
    }

    private function save(string $path,array $data): void
    {
        file_put_contents($path.'.tmp',json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),LOCK_EX);
        rename($path.'.tmp',$path);
    }
}
