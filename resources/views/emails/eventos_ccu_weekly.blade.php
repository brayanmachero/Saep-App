<!DOCTYPE html>
<html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>SAEP · Eventos CCU</title></head>
<body style="margin:0;padding:0;background:#f1f4f8;font-family:Arial,Helvetica,sans-serif;color:#17233e;">
<div style="display:none;max-height:0;overflow:hidden;">{{ $report['total'] }} eventos reportados · Resumen semanal de prevención CCU.</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:24px 10px;">
<table role="presentation" width="680" cellpadding="0" cellspacing="0" style="width:100%;max-width:680px;background:#ffffff;border:1px solid #e3e8ef;border-radius:14px;overflow:hidden;">
@include('emails.partials.saep_header', ['logoUrl'=>$logo ?? asset('brand/wp/logo-saep-email.png'), 'subtitle'=>'Prevención de riesgos', 'module'=>'Operaciones CCU', 'badge'=>'Reporte semanal','badgeColor'=>'#285878'])
<tr><td style="padding:28px 30px 18px;">
<p style="margin:0 0 8px;color:#ef6c32;font-size:11px;font-weight:bold;letter-spacing:2px;">SEGURIDAD EN OPERACIONES</p>
<h1 style="margin:0 0 10px;font-size:27px;line-height:1.2;color:#0f1b4c;">Eventos CCU</h1>
<p style="margin:0;font-size:13px;line-height:1.7;color:#64748b;">Respuestas recibidas del <strong>{{ $report['start'] }}</strong><br>al <strong>{{ $report['end'] }}</strong> · Hora de Chile.</p>
</td></tr>
<tr><td style="padding:0 30px 20px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
@foreach([['Eventos reportados',$report['total'],'#ff713d'],['CD con eventos',count($report['centers']),'#285878'],['Evidencias originales',$report['evidenceCount'],'#16978b']] as [$label,$value,$color])
<td width="33%" valign="top" style="padding:12px 8px;background:#f5f7fb;border-top:3px solid {{ $color }};text-align:center;">
<div style="font-size:31px;font-weight:bold;color:#0f1b4c;">{{ $value }}</div><div style="font-size:11px;line-height:1.5;color:#64748b;">{{ $label }}</div></td>
@endforeach
</tr></table>
<p style="margin:12px 0 0;padding:10px 12px;background:#edf5fc;font-size:12px;color:#285878;line-height:1.6;">
<strong>{{ $report['delta']>0?'+':'' }}{{ $report['delta'] }} eventos</strong> frente a los siete días anteriores ({{ $report['previous'] }}). Comparación de reportes recibidos.</p>
@if($report['total']===0)<p style="font-size:14px;line-height:1.7;">No se recibieron eventos durante este período. Esto no acredita ausencia de eventos en la operación.</p>@endif
</td></tr>
<tr><td style="padding:0 30px 22px;">
<h2 style="font-size:16px;margin:0 0 15px;">¿Qué se reportó?</h2>
<table width="100%" cellpadding="0" cellspacing="0" style="font-size:12px;">
@foreach($report['types'] as $type=>$count)
<tr><td width="140" style="padding:7px 4px 7px 0;color:#475569;">{{ $type }}</td><td style="padding:7px 8px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#edf0f5;"><tr>
@if($count>0)<td width="{{ round(100*$count/max(1,$report['total'])) }}%" height="12" style="background:{{ in_array($type,['Accidente','Incidente'])?'#ef6c32':'#285878' }};font-size:1px;line-height:12px;">&nbsp;</td>@endif
<td height="12" style="font-size:1px;line-height:12px;">&nbsp;</td></tr></table></td>
<td width="48" align="right" style="font-weight:bold;">{{ $count }}</td></tr>
@endforeach
</table></td></tr>
<tr><td style="padding:0 30px 24px;">
<h2 style="font-size:16px;margin:0 0 12px;">Distribución por centro</h2>
<table width="100%" cellpadding="0" cellspacing="0" style="font-size:12px;">
<tr style="background:#f3f5f9;color:#64748b;"><th align="left" style="padding:9px;">Centro de distribución</th><th align="right" style="padding:9px;">Eventos</th></tr>
@forelse($report['centers'] as $center=>$count)<tr><td style="padding:10px 9px;border-bottom:1px solid #edf0f5;">{{ $center }}</td><td align="right" style="padding:10px 9px;border-bottom:1px solid #edf0f5;font-weight:bold;">{{ $count }}</td></tr>
@empty<tr><td colspan="2" style="padding:10px;color:#64748b;">Sin registros en el período.</td></tr>@endforelse
</table>
<p style="margin:14px 0 0;font-size:12px;color:#64748b;"><strong>Por turno:</strong> @forelse($report['shifts'] as $shift=>$count) {{ $shift }}: {{ $count }}{{ !$loop->last?' · ':'' }} @empty Sin registros @endforelse</p>
@if($report['older']>0)<p style="padding:12px;border-left:3px solid #ef6c32;background:#fff5ee;font-size:12px;line-height:1.6;">{{ $report['older'] }} evento(s) corresponden a fechas anteriores al período y fueron reportados esta semana.</p>@endif
</td></tr>
<tr><td style="padding:0 30px 26px;">
<table role="presentation" width="100%" style="background:#f5f7fb;border:1px solid #e3e8ef;border-radius:8px;"><tr><td style="padding:16px;">
<h2 style="font-size:14px;margin:0 0 10px;">Adjuntos de este reporte</h2>
<p style="margin:0;font-size:12px;line-height:1.9;color:#475569;"><strong>PDF</strong> · Resumen ejecutivo e indicadores<br><strong>Excel</strong> · Listado breve y acceso a cada ficha
@if($report['evidenceCount']>0)<br><strong>ZIP</strong> · {{ $report['evidenceCount'] }} evidencias originales, agrupadas por número de registro
@endif</p>
</td></tr></table>
<p style="margin:14px 0 0;font-size:11px;line-height:1.6;color:#64748b;">Se cuentan respuestas recibidas, no trabajadores únicos. El corte final es exclusivo. Se excluyen borradores, rechazados y eliminados. La fecha del evento se conserva en el Excel. El aviso individual por respuesta continúa activo.</p>
</td></tr>
@include('emails.partials.saep_footer',['note'=>'Reporte de gestión · Eventos CCU','context'=>'Uso interno · Prevención de Riesgos SAEP'])
</table></td></tr></table></body></html>
