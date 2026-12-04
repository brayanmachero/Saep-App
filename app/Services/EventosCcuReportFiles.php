<?php

namespace App\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use ZipArchive;

class EventosCcuReportFiles
{
    public function generate(array $report, string $directory): array
    {
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('No se pudo crear la carpeta privada del reporte.');
        }
        $logo = 'data:image/png;base64,'.base64_encode(file_get_contents(public_path('brand/wp/logo-saep-email.png')));
        file_put_contents($directory.'/correo.html', view('emails.eventos_ccu_weekly', compact('report','logo'))->render());
        $pdf = $directory.'/Resumen_Eventos_CCU.pdf';
        Pdf::loadView('pdf.eventos_ccu_weekly', compact('report','logo'))->setPaper('a4')->save($pdf);
        $book = new Spreadsheet();
        $summary = $book->getActiveSheet()->setTitle('Indicadores');
        $summary->fromArray([
            ['SAEP | Eventos CCU'], ['Respuestas recibidas · Hora de Chile'],
            ['Desde', $report['start']], ['Hasta (exclusivo)', $report['end']],
            ['Eventos reportados', $report['total']], ['Semana anterior', $report['previous']],
            ['Diferencia', $report['delta']], ['CD con eventos', count($report['centers'])],
            ['Eventos de fechas anteriores', $report['older']], ['Evidencias', $report['evidenceCount']],
            [], ['Tipo de evento', 'Cantidad'],
        ], null, 'A1', true);
        $n=13;
        foreach ($report['types'] as $type=>$count) $summary->fromArray([$type,$count],null,'A'.$n++,true);
        $n++;
        foreach ($report['centers'] as $center=>$count) {
            $summary->setCellValueExplicit('A'.$n,$center,DataType::TYPE_STRING);
            $summary->setCellValue('B'.$n++,$count);
        }
        $detail = $book->createSheet()->setTitle('Eventos');
        $detail->fromArray([['ID','Fecha del evento','Recibido (Chile)','CD','Tipo','Turno','Área','Fecha anterior al período','Evidencias','Ficha SAEP']]);
        foreach ($report['rows'] as $i=>$row) {
            $values=[$row['id'],$row['date'],$row['received'],$row['cd'],$row['type'],$row['shift'],$row['area'],$row['older']?'Sí':'No',count($row['files']),$row['url']];
            foreach ($values as $c=>$value) {
                // Form text must never become an Excel formula.
                $detail->setCellValueExplicit([$c+1,$i+2],(string)$value,DataType::TYPE_STRING);
            }
            $detail->getCell('J'.($i+2))->getHyperlink()->setUrl($row['url']);
        }
        foreach ($book->getAllSheets() as $sheet) {
            $sheet->setShowGridlines(false);
            $sheet->getStyle($sheet->calculateWorksheetDimension())->getFont()->setName('Calibri')->setSize(11);
            $sheet->getStyle('A1:'.$sheet->getHighestColumn().'1')->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
            $sheet->getStyle('A1:'.$sheet->getHighestColumn().'1')->getFill()->setFillType('solid')->getStartColor()->setARGB('FF0F1B4C');
            $sheet->getRowDimension(1)->setRowHeight(30);
            $sheet->freezePane('A2');
        }
        $summary->getColumnDimension('A')->setWidth(44); $summary->getColumnDimension('B')->setWidth(25);
        foreach (['A'=>10,'B'=>20,'C'=>24,'D'=>25,'E'=>22,'F'=>12,'G'=>40,'H'=>29,'I'=>15,'J'=>48] as $column=>$width) $detail->getColumnDimension($column)->setWidth($width);
        $detail->getStyle('A1:J'.max(2,count($report['rows'])+1))->getAlignment()->setWrapText(true)->setVertical('top');
        $detail->setAutoFilter('A1:J'.max(1,count($report['rows'])+1));
        $xlsx=$directory.'/Eventos_CCU.xlsx'; (new Xlsx($book))->save($xlsx); $book->disconnectWorksheets();
        $files=[$pdf,$xlsx];
        if ($report['evidenceCount']>0) {
            $zipPath=$directory.'/Evidencias_originales.zip'; $zip=new ZipArchive();
            if ($zip->open($zipPath,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true) throw new RuntimeException('No se pudo crear ZIP de evidencias.');
            try {
                foreach ($report['rows'] as $row) foreach ($row['files'] as $i=>$file) {
                    $path=$file['path']??'';
                    if (!str_starts_with($path,'respuestas/adjuntos/') || str_contains($path,'..') || !Storage::disk('public')->exists($path)) {
                        throw new RuntimeException('Evidencia no disponible para respuesta '.$row['id']);
                    }
                    $name=preg_replace('/[\\\\\/:*?"<>|\x00-\x1f]/u','_',basename($file['name']??$path));
                    if (!$zip->addFile(Storage::disk('public')->path($path),$row['id'].'/'.($i+1).'_'.$name)) throw new RuntimeException('No se pudo adjuntar evidencia '.$row['id']);
                }
            } finally { $zip->close(); }
            $files[]=$zipPath;
        }
        if (array_sum(array_map('filesize',$files)) > 18*1024*1024) throw new RuntimeException('Adjuntos superan 18 MB; requiere entrega alternativa. No se enviaron evidencias incompletas.');
        return $files;
    }
}
