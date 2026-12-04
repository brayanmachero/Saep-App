<?php

namespace Tests\Unit;

use App\Models\Respuesta;
use App\Services\EventosCcuReport;
use App\Services\EventosCcuReportFiles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;
use ZipArchive;

class EventosCcuReportTest extends TestCase
{
    private function row(int $id, string $received, array $data=[], string $status='Aprobado'): Respuesta
    {
        $r=new Respuesta(['created_at'=>$received,'estado'=>$status,'datos_json'=>json_encode($data+[
            'f_yjiqzz6r'=>'cuasi incidente','f_v34vhv9a'=>'CCU CENTRAL','f_yn5pvg5h'=>'B','f_l0g633r3'=>'2026-12-02',
        ])]);
        $r->id=$id; $r->created_at=$received;
        return $r;
    }

    public function test_half_open_week_normalizes_categories_and_excludes_non_submitted_rows(): void
    {
        $rows=collect([
            $this->row(1,'2026-11-27 16:05:00',['f_l0g633r3'=>'2026-11-15']),
            $this->row(2,'2026-12-03 12:00:00'),
            $this->row(3,'2026-12-04 16:05:00'),
            $this->row(4,'2026-11-27 16:04:59'),
            $this->row(5,'2026-12-02 12:00:00',[],'Borrador'),
            $this->row(6,'2026-12-02 12:00:00',[],'Rechazado'),
        ]);
        $deleted=$this->row(7,'2026-12-02 12:00:00'); $deleted->deleted_at='2026-12-03 12:00:00'; $rows->push($deleted);
        $report=(new EventosCcuReport())->summarize($rows,CarbonImmutable::parse('2026-12-04 16:05','America/Santiago'));
        $this->assertSame(2,$report['total']); $this->assertSame(1,$report['previous']);
        $this->assertSame(1,$report['older']); $this->assertSame(2,$report['types']['Cuasi incidente']);
        $this->assertSame([1,2],array_column($report['rows'],'id'));
    }

    public function test_cutoff_is_friday_1605_chile_and_stays_stable_for_retries(): void
    {
        try {
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-04 16:04:59','America/Santiago'));
            $this->assertSame('2026-11-27 16:05',(new EventosCcuReport())->cutoff()->format('Y-m-d H:i'));
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-04 16:06','America/Santiago'));
            $this->assertSame('2026-12-04 16:05',(new EventosCcuReport())->cutoff()->format('Y-m-d H:i'));
        } finally { CarbonImmutable::setTestNow(); }
    }

    public function test_attachments_keep_original_bytes_and_excel_text_is_not_a_formula(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('respuestas/adjuntos/2/evidence.txt','original evidence');
        $r=$this->row(1,'2026-12-03 12:00:00',[
            'f_v34vhv9a'=>'=1+1', 'f_1hzulyzb'=>[['path'=>'respuestas/adjuntos/2/evidence.txt','name'=>'evidence.txt']],
        ]);
        $report=(new EventosCcuReport())->summarize(collect([$r]),CarbonImmutable::parse('2026-12-04 16:05','America/Santiago'));
        $dir=storage_path('framework/testing/eventos-ccu-'.uniqid());
        try {
            $files=(new EventosCcuReportFiles())->generate($report,$dir);
            $this->assertCount(3,$files);
            $this->assertStringStartsWith('%PDF-',file_get_contents($files[0]));
            $book=IOFactory::load($files[1]);
            $this->assertSame(0,$book->getSheetByName('Indicadores')->getCell('B9')->getValue());
            $this->assertSame(0,$book->getSheetByName('Indicadores')->getCell('B13')->getValue());
            $this->assertSame('s',$book->getSheetByName('Eventos')->getCell('D2')->getDataType());
            $this->assertSame('=1+1',$book->getSheetByName('Eventos')->getCell('D2')->getValue());
            $book->disconnectWorksheets();
            $zip=new ZipArchive();$zip->open($files[2]);
            $this->assertSame('original evidence',$zip->getFromName('1/1_evidence.txt'));$zip->close();
        } finally {
            foreach (glob($dir.'/*')?:[] as $path) unlink($path);
            if (is_dir($dir)) rmdir($dir);
        }
    }
}
