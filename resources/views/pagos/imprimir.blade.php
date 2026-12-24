@php
    $empresa = $pago->empresa;
    $cliente = $pago->cliente;
    $numero = $pago->numero_recibo ?: $pago->id;
    $logo = $empresa?->logo ? \Illuminate\Support\Facades\Storage::url($empresa->logo) : null;
@endphp
<!doctype html><html lang="es"><head><meta charset="utf-8"><title>Recibo de pago {{ $numero }}</title>
<style>
*{box-sizing:border-box;margin:0} @page{size:A4 portrait;margin:0} body{font:11px Arial;color:#000;background:#fff}.pagina{width:210mm;height:297mm;padding:6mm 8mm;margin:auto}.boleta{height:136mm;border:1.5px solid #000;padding:4mm 5mm;margin-bottom:5mm;display:flex;flex-direction:column;gap:2mm}.header{display:flex;justify-content:space-between;gap:3mm;border-bottom:1.5px solid #000;padding-bottom:3mm}.header-left{border:1.5px solid #000;padding:2mm 3mm;display:flex;align-items:center;gap:3mm;flex:1}.logo{width:20mm;height:16mm;object-fit:contain}.empresa{text-align:center;flex:1}.empresa b{font-size:12px}.right{text-align:right;min-width:55mm;display:flex;flex-direction:column;justify-content:center}.titulo{font-weight:bold;font-size:13px;color:#1a56db}.numero{font:bold 14px 'Courier New';color:#1a56db;margin-top:1.5mm}.cliente{border:1px solid #ccc;padding:2mm 3mm;display:grid;grid-template-columns:1fr 1fr;gap:1mm 4mm;font-size:10.5px}.label{color:#666;font-size:9px;text-transform:uppercase}.valor{font-weight:bold}.subtitulo{font-weight:bold;color:#1a56db;text-transform:uppercase;margin-top:1mm}table{width:100%;border-collapse:collapse;font-size:10px}th{background:#1a56db;color:#fff;padding:2mm;text-align:left;font-size:9px;text-transform:uppercase}td{padding:1.8mm 2mm;border-bottom:1px solid #eee}.r{text-align:right}.total td{font-weight:bold;background:#f0f4ff;border-top:1.5px solid #1a56db;color:#1a56db;font-size:13px}.footer{margin-top:auto;display:flex;justify-content:space-between;align-items:flex-end}.firma{text-align:center}.linea{border-bottom:1px dotted #000;width:55mm;height:10mm}.corte{text-align:center;height:5mm;color:#777;font-size:9px}
</style></head><body><div class="pagina">
@for($copia=0;$copia<2;$copia++)<section class="boleta">
<div class="header"><div class="header-left">@if($logo)<img class="logo" src="{{ $logo }}">@endif<div class="empresa"><b>{{ strtoupper($empresa->nombre ?? '') }}</b><br>{{ strtoupper(($empresa->ciudad ?? '') . ' - ' . ($empresa->pais ?? 'PARAGUAY')) }}<br>Tel: {{ $empresa->telefono ?? '' }}</div></div><div class="right"><div class="titulo">COMPROBANTE DE PAGO</div><small>Fecha: {{ optional($pago->fecha_pago)->format('d/m/Y') }}</small><div class="numero">N° {{ str_pad($numero, 6, '0', STR_PAD_LEFT) }}</div></div></div>
<div class="cliente"><div><div class="label">Cliente</div><div class="valor">{{ strtoupper($cliente->nombre_completo ?? ($cliente->nombre.' '.$cliente->apellido)) }}</div><div class="label">Dirección</div><div class="valor">{{ $cliente->direccion ?? '—' }}</div></div><div><div class="label">C.I. / R.U.C.</div><div class="valor">{{ $cliente->cedula ?? '—' }}</div><div class="label">Barrio</div><div class="valor">{{ $cliente->barrio->nombre ?? '—' }}</div></div></div>
<div class="subtitulo">Detalle del pago realizado</div><table><thead><tr><th>Concepto</th><th>Factura / período</th><th>Vencimiento</th><th>Método</th><th class="r">Monto (Gs.)</th></tr></thead><tbody>
@php
    $restanteComprobante = (float) $pago->monto_pagado;
    $asignaciones = $pago->asignaciones->groupBy(fn ($item) => $item->factura_id . '|' . $item->periodo)->map(function ($items) use (&$restanteComprobante) {
        $monto = min((float) $items->sum('monto'), $restanteComprobante);
        $restanteComprobante -= $monto;
        $primera = $items->first();
        $primera->monto = $monto;
        return $primera;
    })->filter(fn ($item) => $item->monto > 0)->values();
@endphp
@if($asignaciones->isNotEmpty())
@foreach($asignaciones as $asignacion)
@php
    $periodoTexto = preg_replace('/^(Servicio de agua|Deuda acumulada)\s*-\s*/i', '', $asignacion->periodo);
    $meses = ['enero'=>1,'febrero'=>2,'marzo'=>3,'abril'=>4,'mayo'=>5,'junio'=>6,'julio'=>7,'agosto'=>8,'septiembre'=>9,'setiembre'=>9,'octubre'=>10,'noviembre'=>11,'diciembre'=>12];
    preg_match('/([a-záéíóú]+)\s+(\d{4})/i', $periodoTexto, $periodoPartes);
    $mesPeriodo = $meses[strtolower($periodoPartes[1] ?? '')] ?? null;
    $anioPeriodo = (int) ($periodoPartes[2] ?? 0);
    $diaVencimiento = $asignacion->factura?->fecha_vencimiento?->day ?? 1;
    $vencimientoPeriodo = $mesPeriodo && $anioPeriodo ? \Carbon\Carbon::create($anioPeriodo, $mesPeriodo, 1)->addMonth()->day(min($diaVencimiento, \Carbon\Carbon::create($anioPeriodo, $mesPeriodo, 1)->addMonth()->daysInMonth)) : $asignacion->factura?->fecha_vencimiento;
@endphp
<tr><td>Pago confirmado</td><td>{{ $asignacion->factura?->numero_factura ?? 'Pago general' }} / {{ $periodoTexto }}</td><td>{{ $vencimientoPeriodo?->format('d/m/Y') ?? '—' }}</td><td>{{ $pago->metodoPago->nombre ?? '—' }}</td><td class="r">{{ number_format($asignacion->monto,0,',','.') }}</td></tr>
@endforeach
@else
<tr><td>Pago confirmado</td><td>{{ $pago->factura?->numero_factura ?? 'Pago general' }}{{ $pago->factura?->periodo ? ' / '.$pago->factura->periodo->nombre : '' }}</td><td>{{ $pago->factura?->fecha_vencimiento?->format('d/m/Y') ?? '—' }}</td><td>{{ $pago->metodoPago->nombre ?? '—' }}</td><td class="r">{{ number_format($pago->monto_pagado,0,',','.') }}</td></tr>
@endif
<tr class="total"><td colspan="4" class="r">TOTAL PAGADO:</td><td class="r">{{ number_format($pago->monto_pagado,0,',','.') }}</td></tr></tbody></table>
<div class="footer"><div><b>Saldo pendiente:</b> {{ number_format($saldo,0,',','.') }} Gs.<br><b>Referencia:</b> {{ $pago->referencia ?: '—' }}</div><div class="firma"><div class="linea"></div><b>FIRMA COBRADOR</b><br><small>Original: Cliente &nbsp; Duplicado: Empresa</small></div></div>
</section>@if($copia===0)<div class="corte">✂ &nbsp; Cortar aquí &nbsp; ✂</div>@endif @endfor
</div><script>window.onload=()=>window.print();</script></body></html>
