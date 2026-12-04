<?php

namespace App\Services;

use App\Models\Formulario;
use App\Models\Respuesta;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class EventosCcuReport
{
    public const TZ = 'America/Santiago';

    public function cutoff(): CarbonImmutable
    {
        $now = CarbonImmutable::now(self::TZ);
        $friday = $now->startOfWeek()->addDays(4)->setTime(16, 5);
        return $friday->greaterThan($now) ? $friday->subWeek() : $friday;
    }

    public function build(CarbonImmutable $end): array
    {
        $form = Formulario::where('codigo', 'FORM-0001')->where('nombre', 'Eventos CCU')->firstOrFail();
        $end = $end->setTimezone(self::TZ);
        $start = $end->subWeek();
        // created_at is written by SAEP in app.timezone. fecha_envio is a DB
        // default with a different timezone in legacy records; do not mix them.
        $rows = Respuesta::where('formulario_id', $form->id)
            ->whereIn('estado', ['Pendiente', 'Aprobado', 'Revisión'])
            ->where('created_at', '>=', $start->subWeek()->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s'))
            ->where('created_at', '<', $end->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s'))
            ->orderBy('created_at')->get();
        return $this->summarize($rows, $end);
    }

    public function summarize(Collection $rows, CarbonImmutable $end): array
    {
        $end = $end->setTimezone(self::TZ);
        $start = $end->subWeek();
        $current = []; $previous = 0;
        foreach ($rows as $row) {
            if (!in_array($row->estado, ['Pendiente', 'Aprobado', 'Revisión']) || $row->deleted_at) continue;
            $received = CarbonImmutable::parse($row->created_at, config('app.timezone'))->setTimezone(self::TZ);
            if ($received->lessThan($start->subWeek()) || !$received->lessThan($end)) continue;
            if ($received->lessThan($start)) { $previous++; continue; }
            $d = is_array($row->datos_json) ? $row->datos_json : json_decode($row->datos_json, true, 512, JSON_THROW_ON_ERROR);
            $type = match(mb_strtolower(trim($d['f_yjiqzz6r'] ?? ''))) {
                'cuasi incidente' => 'Cuasi incidente', 'industrial' => 'Industrial',
                'merma' => 'Merma', 'incidente' => 'Incidente', 'accidente' => 'Accidente', default => 'Sin clasificar',
            };
            $files = $d['f_1hzulyzb'] ?? [];
            if (is_string($files)) $files = [['path'=>$files, 'name'=>basename($files)]];
            if (isset($files['path'])) $files = [$files];
            $date = (string)($d['f_l0g633r3'] ?? '');
            $current[] = [
                'id'=>$row->id, 'received'=>$received->format('d/m/Y H:i'), 'date'=>$date,
                'type'=>$type, 'cd'=>trim($d['f_v34vhv9a'] ?? '') ?: 'Sin CD',
                'shift'=>trim($d['f_yn5pvg5h'] ?? '') ?: 'Sin turno',
                'area'=>trim($d['f_u3fg1cgf'] ?? '') ?: 'Sin área',
                'older'=>$date !== '' && $date < $start->format('Y-m-d'),
                'files'=>$files, 'url'=>route('respuestas.show', $row->id),
            ];
        }
        $items = collect($current);
        $types = array_fill_keys(['Merma', 'Cuasi incidente', 'Industrial', 'Incidente', 'Accidente'], 0);
        foreach ($items->countBy('type') as $key=>$value) $types[$key]=$value;
        return [
            'start'=>$start->format('d/m/Y H:i'), 'end'=>$end->format('d/m/Y H:i'),
            'key'=>$end->format('Ymd-Hi'), 'rows'=>$current, 'total'=>$items->count(),
            'previous'=>$previous, 'delta'=>$items->count()-$previous, 'types'=>$types,
            'centers'=>$items->countBy('cd')->sortDesc()->all(),
            'shifts'=>$items->countBy('shift')->sortKeys()->all(),
            'older'=>$items->where('older', true)->count(),
            'evidenceCount'=>$items->sum(fn($r)=>count($r['files'])),
        ];
    }
}
