<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><style>
@page { margin:30px 34px; } body {font-family:DejaVu Sans,sans-serif;color:#17233e;font-size:10px;} h1{font-size:23px;margin:0 0 6px;} h2{font-size:13px;margin:18px 0 8px;} table{width:100%;border-collapse:collapse;} th{background:#edf1f7;color:#475569;text-align:left;} td,th{padding:7px;border-bottom:1px solid #e5eaf1;} .header{background:#0f1b4c;color:white;padding:18px;border-bottom:4px solid #ff713d;} .muted{color:#64748b;line-height:1.6;} .number{font-size:24px;font-weight:bold;color:#0f1b4c;} .kpis td{background:#f3f6fa;text-align:center;border-top:3px solid #ff713d;} tr{page-break-inside:avoid;} .footer{margin-top:20px;color:#64748b;font-size:9px;}
</style></head><body>
<div class="header"><img src="{{ $logo }}" width="115"><div style="font-size:10px;margin-top:9px;">PREVENCIÓN DE RIESGOS · REPORTE SEMANAL</div></div>
<h1 style="margin-top:18px;">Eventos CCU</h1>
<p class="muted">Respuestas recibidas: {{ $report['start'] }} → {{ $report['end'] }} (corte final exclusivo).<br>Hora de Chile · Ventana de siete días.</p>
<table class="kpis"><tr><td><div class="number">{{ $report['total'] }}</div>Eventos reportados</td><td><div class="number">{{ count($report['centers']) }}</div>CD con eventos</td><td><div class="number">{{ $report['evidenceCount'] }}</div>Evidencias originales</td></tr></table>
<p class="muted">Semana anterior: {{ $report['previous'] }} · Diferencia: {{ $report['delta']>0?'+':'' }}{{ $report['delta'] }} eventos reportados.</p>
<h2>Tipo de evento</h2><table><tr><th>Clasificación</th><th>Cantidad</th><th>Participación</th></tr>
@foreach($report['types'] as $type=>$count)<tr><td>{{ $type }}</td><td>{{ $count }}</td><td>{{ $report['total']?round(100*$count/$report['total'],1).'%':'Sin base' }}</td></tr>@endforeach</table>
<h2>Centros de distribución</h2><table><tr><th>CD</th><th>Eventos</th></tr>@forelse($report['centers'] as $center=>$count)<tr><td>{{ $center }}</td><td>{{ $count }}</td></tr>@empty<tr><td colspan="2">Sin registros recibidos en el período.</td></tr>@endforelse</table>
<p class="muted"><strong>Por turno:</strong> @forelse($report['shifts'] as $shift=>$count) {{ $shift }}: {{ $count }}{{ !$loop->last?' · ':'' }} @empty Sin registros @endforelse<br>Eventos de fechas anteriores reportados en esta ventana: {{ $report['older'] }}.</p>
<h2>Documentación de respaldo</h2><p class="muted">El Excel incluye el listado breve y enlaces a las fichas en SAEP. @if($report['evidenceCount']>0)El ZIP conserva las evidencias originales, agrupadas por número de registro.@else No se registraron evidencias en este período.@endif</p>
<p class="footer">Uso interno · SAEP Servicios Profesionales<br>Se cuentan respuestas, no personas únicas. Borradores, rechazados y eliminados excluidos. Cero reportes no implica ausencia de eventos.</p>
</body></html>
