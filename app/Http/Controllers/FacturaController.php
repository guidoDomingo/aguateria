<?php

namespace App\Http\Controllers;

use App\Models\Factura;
use App\Models\ConfiguracionRecibo;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;

class FacturaController extends Controller
{
    private function cargarDatos($facturaId): array
    {
        $factura = Factura::with(['cliente', 'cliente.barrio', 'periodo', 'detalles', 'empresa', 'pagos.metodoPago'])
            ->findOrFail($facturaId);

        if ($factura->empresa_id !== auth()->user()->empresa_id) {
            abort(403);
        }

        $configuracion = ConfiguracionRecibo::getConfiguracionParaEmpresa($factura->empresa_id);

        // Otras facturas pendientes/vencidas del mismo cliente (deuda acumulada)
        $otrasFacturas = Factura::where('empresa_id', $factura->empresa_id)
            ->where('cliente_id', $factura->cliente_id)
            ->whereIn('estado', ['pendiente', 'vencido', 'parcial'])
            ->where('id', '!=', $factura->id)
            ->orderBy('fecha_vencimiento')
            ->get(['id', 'numero_factura', 'total', 'fecha_vencimiento', 'estado', 'periodo_id']);

        // Deuda total = otras pendientes + saldo pendiente de esta (0 si ya está pagada)
        $deudaTotal = $otrasFacturas->sum('total') + ($factura->saldo_pendiente ?? 0);
        $factura->periodosDesglosados = $this->desglosarPeriodos($factura, $factura->empresa_id, $factura->cliente_id);
        $periodosPagados = $this->periodosPagados($factura->empresa_id, $factura->cliente_id);

        return compact('factura', 'configuracion', 'otrasFacturas', 'deudaTotal', 'periodosPagados');
    }

    public function ver($facturaId)
    {
        $datos = $this->cargarDatos($facturaId);
        return view('facturas.ver', $datos);
    }

    public function generarPdf($facturaId)
    {
        $datos = $this->cargarDatos($facturaId);
        $html  = view('facturas.pdf', $datos)->render();

        return response($html)
            ->header('Content-Type', 'text/html')
            ->header('Content-Disposition', 'inline; filename="factura-' . $datos['factura']->numero_factura . '.html"');
    }

    public function imprimir($facturaId)
    {
        $datos = $this->cargarDatos($facturaId);
        return view('facturas.imprimir', $datos);
    }

    public function boletaImprimir($facturaId)
    {
        return $this->generarBoleta($facturaId, true);
    }

    public function boletaPdf($facturaId)
    {
        return $this->generarBoleta($facturaId, false);
    }

    public function boletasMasivas()
    {
        $empresaId = auth()->user()->empresa_id;
        $empresa   = auth()->user()->empresa;

        // Todos los clientes con facturas pendientes
        $clienteIds = Factura::where('empresa_id', $empresaId)
            ->whereIn('estado', ['pendiente', 'vencido', 'parcial'])
            ->distinct()
            ->pluck('cliente_id');

        if ($clienteIds->isEmpty()) {
            return back()->with('error', 'No hay clientes con facturas pendientes.');
        }

        // Para cada cliente, cargar sus facturas pendientes
        $clientes = \App\Models\Cliente::with(['barrio'])
            ->whereIn('id', $clienteIds)
            ->orderBy('apellido')
            ->orderBy('nombre')
            ->get();

        $datos = $clientes->map(function ($cliente) use ($empresaId) {
            $facturas = Factura::with(['periodo', 'detalles'])
                ->where('empresa_id', $empresaId)
                ->where('cliente_id', $cliente->id)
                ->whereIn('estado', ['pendiente', 'vencido', 'parcial'])
                ->orderBy('fecha_vencimiento')
                ->get(['id', 'numero_factura', 'total', 'saldo_pendiente', 'fecha_vencimiento', 'estado', 'periodo_id']);

            foreach ($facturas as $factura) {
                $factura->deudasAnteriores = Factura::with('periodo')
                    ->where('empresa_id', $empresaId)->where('cliente_id', $cliente->id)
                    ->where('estado', 'consolidado')->where('id', '!=', $factura->id)
                    ->orderBy('fecha_vencimiento')->get(['id','numero_factura','saldo_pendiente','periodo_id','fecha_vencimiento']);
                $factura->periodosDesglosados = $this->desglosarPeriodos($factura, $empresaId, $cliente->id);
            }

            return [
                'cliente'         => $cliente,
                'facturasCliente' => $facturas,
                'totalDeuda'      => $facturas->sum('saldo_pendiente'),
                'periodosPagados' => $this->periodosPagados($empresaId, $cliente->id),
            ];
        });

        return view('facturas.boletas-masivas', compact('empresa', 'datos'));
    }

    private function generarBoleta($facturaId, bool $esImpresion)
    {
        $factura = Factura::with(['cliente', 'cliente.barrio', 'periodo', 'empresa'])
            ->findOrFail($facturaId);

        if ($factura->empresa_id !== auth()->user()->empresa_id) {
            abort(403);
        }

        $empresa  = $factura->empresa;
        $cliente  = $factura->cliente;

        // Todas las facturas pendientes del cliente (incluye la actual)
        $facturasCliente = Factura::with(['periodo', 'detalles'])
            ->where('empresa_id', $factura->empresa_id)
            ->where('cliente_id', $factura->cliente_id)
            ->whereIn('estado', ['pendiente', 'vencido', 'parcial'])
            ->orderBy('fecha_vencimiento')
            ->get(['id', 'numero_factura', 'total', 'saldo_pendiente', 'fecha_vencimiento', 'estado', 'periodo_id']);

        foreach ($facturasCliente as $facturaPendiente) {
            $facturaPendiente->deudasAnteriores = Factura::with('periodo')
                ->where('empresa_id', $factura->empresa_id)->where('cliente_id', $factura->cliente_id)
                ->where('estado', 'consolidado')->where('id', '!=', $facturaPendiente->id)
                ->orderBy('fecha_vencimiento')->get(['id','numero_factura','saldo_pendiente','periodo_id','fecha_vencimiento']);
            $facturaPendiente->periodosDesglosados = $this->desglosarPeriodos($facturaPendiente, $factura->empresa_id, $factura->cliente_id);
        }

        $facturaActual = $facturasCliente->first();
        $incluyeAcumulados = $facturaActual?->detalles
            ->contains(fn ($detalle) => $detalle->tipo === 'saldo_pendiente'
                || stripos($detalle->concepto, 'Deuda acumulada') === 0);
        $saldoConsolidado = $incluyeAcumulados ? 0 : Factura::where('empresa_id', $factura->empresa_id)
            ->where('cliente_id', $cliente->id)
            ->where('estado', 'consolidado')
            ->where('saldo_pendiente', '>', 0)
            ->sum('saldo_pendiente');
        $totalDeuda = $facturasCliente->sum('saldo_pendiente') + $saldoConsolidado;
        $periodosPagados = $this->periodosPagados($factura->empresa_id, $cliente->id);

        $autoImprimir = $esImpresion;

        $html = view('facturas.boleta-cobro', compact(
            'empresa', 'cliente', 'facturasCliente', 'totalDeuda', 'periodosPagados', 'autoImprimir'
        ))->render();

        if ($esImpresion) {
            return response($html)->header('Content-Type', 'text/html');
        }

        return response($html)
            ->header('Content-Type', 'text/html')
            ->header('Content-Disposition', 'inline; filename="boleta-' . $cliente->id . '.html"');
    }

    private function desglosarPeriodos(Factura $actual, int $empresaId, int $clienteId)
    {
        // Los detalles de facturas consolidadas pertenecen a la última factura
        // pendiente del cliente. Si se agregan al desglose de cada factura
        // pendiente, una deuda retroactiva aparece con el período equivocado y
        // los períodos consolidados se repiten en la boleta.
        $ultimaPendiente = Factura::where('empresa_id', $empresaId)
            ->where('cliente_id', $clienteId)
            ->whereIn('estado', ['pendiente', 'vencido', 'parcial'])
            ->orderByDesc('fecha_emision')
            ->orderByDesc('id')
            ->first();

        $facturas = Factura::with('detalles')
            ->where('empresa_id', $empresaId)
            ->where('cliente_id', $clienteId)
            ->where(function ($q) use ($actual, $ultimaPendiente) {
                $q->whereKey($actual->id);
                if ($ultimaPendiente && $ultimaPendiente->id === $actual->id) {
                    $q->orWhere('estado', 'consolidado');
                }
            })->get();
        $resultado = collect();
        foreach ($facturas as $factura) {
            // Una factura consolidada sin saldo ya fue cancelada. Sus detalles
            // históricos no deben volver a mostrarse como deuda pendiente.
            if ($factura->estado === 'consolidado' && (float) $factura->saldo_pendiente <= 0) {
                continue;
            }
            foreach ($factura->detalles->whereIn('tipo', ['servicio', 'mora', 'mora_pendiente']) as $detalle) {
                // La factura actual puede conservar servicios de períodos
                // anteriores; esos detalles no representan deuda adicional.
                if ($factura->id === $actual->id
                    && stripos($detalle->concepto, 'Servicio de agua -') === 0
                    && $actual->periodo
                    && stripos($detalle->concepto, $actual->periodo->nombre) === false) {
                    continue;
                }
                // Un mismo período puede existir como detalle de la factura actual
                // y también dentro de una factura consolidada. Mostrarlo una sola vez.
                $clavePeriodo = strtolower(trim(preg_replace('/^(Servicio de agua|Deuda acumulada)\s*-\s*/i', '', $detalle->concepto)));
                if (!$resultado->has($clavePeriodo)) {
                    $detalle->vencimiento_periodo = $this->vencimientoDelConcepto($detalle->concepto, $actual->fecha_vencimiento);
                    $detalle->es_consolidado = $factura->estado === 'consolidado'
                        || stripos($detalle->concepto, 'Deuda acumulada') === 0
                        || stripos($detalle->concepto, 'Deuda período') === 0;
                    $resultado->put($clavePeriodo, $detalle);
                }
            }
            if ($factura->id !== $actual->id && (float) ($factura->saldo_pendiente ?? $factura->total) > 0) {
                $periodo = $factura->periodo;
                $nombre = $periodo
                    ? \Carbon\Carbon::createFromDate($periodo->aÃ±o, $periodo->mes, 1)->locale('es')->isoFormat('MMMM YYYY')
                    : 'período anterior';
                $concepto = "Deuda acumulada - {$nombre}";
                $clavePeriodo = strtolower($nombre);
                if (!$resultado->has($clavePeriodo)) {
                    $resultado->put($clavePeriodo, (object) [
                        'concepto' => $concepto,
                        'subtotal' => (float) ($factura->saldo_pendiente ?? $factura->total),
                        'tipo' => 'saldo_pendiente',
                        'es_consolidado' => true,
                        'vencimiento_periodo' => $factura->fecha_vencimiento,
                    ]);
                }
            }
        }
        $meses = ['enero'=>1, 'febrero'=>2, 'marzo'=>3, 'abril'=>4, 'mayo'=>5, 'junio'=>6,
            'julio'=>7, 'agosto'=>8, 'septiembre'=>9, 'setiembre'=>9, 'octubre'=>10,
            'noviembre'=>11, 'diciembre'=>12];
        $resultado = $resultado->values()->sortBy(function ($detalle) use ($meses) {
            preg_match('/(' . implode('|', array_keys($meses)) . ')\s+(\d{4})/i', $detalle->concepto, $match);
            return ((int) ($match[2] ?? 0) * 100) + ($meses[strtolower($match[1] ?? '')] ?? 0);
        })->values();

        // El pago puede estar asociado a una factura consolidada anterior.
        // Distribuir lo pagado sobre sus períodos, desde el más antiguo.
        $restantePagado = (float) $facturas
            ->where('estado', 'consolidado')
            ->sum(fn ($factura) => max(0, (float) $factura->total - (float) $factura->saldo_pendiente));
        return $resultado->map(function ($detalle) use (&$restantePagado) {
            $detalle->monto_original = (float) ($detalle->subtotal ?? 0);
            $detalle->monto_pagado_periodo = min($detalle->monto_original, $restantePagado);
            $restantePagado -= $detalle->monto_pagado_periodo;
            $detalle->monto_pendiente_periodo = max(0, $detalle->monto_original - $detalle->monto_pagado_periodo);
            return $detalle;
        })->filter(fn ($detalle) => $detalle->monto_pendiente_periodo > 0)->values();
    }

    private function vencimientoDelConcepto(string $concepto, $porDefecto)
    {
        $meses = ['enero'=>1, 'febrero'=>2, 'marzo'=>3, 'abril'=>4, 'mayo'=>5, 'junio'=>6,
            'julio'=>7, 'agosto'=>8, 'septiembre'=>9, 'setiembre'=>9, 'octubre'=>10,
            'noviembre'=>11, 'diciembre'=>12];
        preg_match('/(' . implode('|', array_keys($meses)) . ')\s+(\d{4})/i', $concepto, $match);
        $mes = $meses[strtolower($match[1] ?? '')] ?? null;
        return ($mes && !empty($match[2]))
            ? Carbon::create((int) $match[2], $mes, 1)->addMonth()->endOfMonth()
            : $porDefecto;
    }

    private function periodosPagados(int $empresaId, int $clienteId)
    {
        if (!Schema::hasTable('pago_asignaciones')) {
            return collect();
        }

        return \App\Models\PagoAsignacion::whereHas('pago', fn($q) => $q
            ->where('empresa_id', $empresaId)
            ->where('cliente_id', $clienteId)
            ->where('estado', 'confirmado'))
            ->latest()
            ->get();
    }
}
