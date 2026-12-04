<?php

namespace App\Console\Commands;

use App\Mail\EventosCcuWeeklyMail;
use App\Models\Configuracion;
use App\Services\EventosCcuReport;
use App\Services\EventosCcuReportFiles;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class EventosCcuWeeklyReport extends Command
{
    protected $signature='eventos-ccu:weekly-report {--send : Enviar a los destinatarios configurados} {--at= : Corte para vista previa, ISO 8601}';
    protected $description='Reporte semanal Eventos CCU con indicadores, PDF, Excel y evidencias originales';

    public function handle(EventosCcuReport $builder, EventosCcuReportFiles $export): int
    {
        if ($this->option('send') && $this->option('at')) { $this->error('--at solo admite vista previa.'); return self::FAILURE; }
        if ($this->option('send') && Configuracion::get('eventos_ccu_weekly_enabled','0')!=='1') { $this->info('Envío desactivado.'); return self::SUCCESS; }
        $cutoff=$this->option('at') ? CarbonImmutable::parse($this->option('at'),EventosCcuReport::TZ) : $builder->cutoff();
        $lock=Cache::lock('eventos-ccu-report-'.$cutoff->format('YmdHi'),600);
        if (!$lock->get()) { $this->warn('Reporte ya en ejecución.'); return self::FAILURE; }
        try {
            $report=$builder->build($cutoff);
            $dir=storage_path('app/private/eventos-ccu/'.$report['key'].($this->option('send')?'/envio':'/preview'));
            $files=$export->generate($report,$dir);
            $this->info('Vista previa y adjuntos: '.$dir.' | Eventos: '.$report['total']);
            if (!$this->option('send')) return self::SUCCESS;
            $recipients=collect(explode(',',Configuracion::get('eventos_ccu_weekly_recipients','')))->map(fn($e)=>trim($e))->filter()->unique();
            if ($recipients->isEmpty() || $recipients->contains(fn($e)=>!filter_var($e,FILTER_VALIDATE_EMAIL))) throw new \RuntimeException('Destinatarios ausentes o inválidos.');
            foreach ($recipients as $email) {
                $receipt=$dir.'/delivery-'.hash('sha256',mb_strtolower($email)).'.json';
                if (file_exists($receipt)) {
                    $prior=json_decode(file_get_contents($receipt),true);
                    if (($prior['status']??'')==='sent') continue;
                    throw new \RuntimeException('Envío anterior incierto; revisar antes de reenviar para evitar duplicados.');
                }
                file_put_contents($receipt,json_encode(['status'=>'sending','at'=>now()->toIso8601String()]),LOCK_EX);
                Mail::to($email)->send(new EventosCcuWeeklyMail($report,$files));
                file_put_contents($receipt,json_encode(['status'=>'sent','at'=>now()->toIso8601String()]),LOCK_EX);
                Log::info('Eventos CCU: reporte semanal enviado',['period'=>$report['key'],'total'=>$report['total'],'recipient'=>$email]);
            }
            return self::SUCCESS;
        } catch (\Throwable $e) {
            Log::error('Eventos CCU: reporte semanal falló',['error'=>$e->getMessage()]);
            $this->error($e->getMessage()); return self::FAILURE;
        } finally { $lock->release(); }
    }
}
