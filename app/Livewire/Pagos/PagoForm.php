<?php

namespace App\Livewire\Pagos;

use Livewire\Component;
use App\Services\PagoService;
use App\Models\Cliente;
use App\Models\Factura;
use App\Models\MetodoPago;
use App\Models\PagoAsignacion;
use App\Models\Cobrador;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Carbon\Carbon;

class PagoForm extends Component
{
    // Datos del pago
    public $cliente_id = '';
    public $monto = '';
    public $montoAplicar = '';
    public $metodo_pago_id = '';
    public $cobrador_id = '';
    public $fecha_pago = '';
    public $observaciones = '';

    // Control de facturas
    public $facturasCliente = [];
    public $deudaTotal = 0;
    public $facturasSeleccionadas = [];
    public array $periodosSeleccionados = [];
    public string $modoPago = 'total';
    public $montoTotal = 0;
    public $montoRestante = 0;

    // Exoneración y descuento
    public $exonerar_mora = false;
    public $porcentaje_descuento = 0;
    public float $montoMoraTotal = 0;
    public float $montoDescuento = 0;
    public float $montoFinal = 0;

    // Control de UI
    public $cargando = false;
    public $buscarClientePorDocumento = '';

    protected $rules = [
        'cliente_id'          => 'required|exists:clientes,id',
        'monto'               => 'nullable|numeric|min:0',
        'montoAplicar'        => 'nullable|numeric|min:0',
        'metodo_pago_id'      => 'required|exists:metodos_pago,id',
        'cobrador_id'         => 'nullable|exists:cobradores,id',
        'fecha_pago'          => 'required|date|before_or_equal:today',
        'observaciones'       => 'nullable|string|max:500',
        'porcentaje_descuento'=> 'numeric|min:0|max:100',
    ];

    protected $messages = [
        'cliente_id.required'       => 'Debe seleccionar un cliente',
        'monto.numeric'             => 'El monto debe ser un número válido',
        'metodo_pago_id.required'   => 'Debe seleccionar un método de pago',
        'fecha_pago.required'       => 'La fecha de pago es obligatoria',
        'fecha_pago.before_or_equal'=> 'La fecha no puede ser futura',
        'porcentaje_descuento.min'  => 'El descuento no puede ser negativo',
        'porcentaje_descuento.max'  => 'El descuento no puede superar el 100%',
    ];

    public function mount()
    {
        $this->fecha_pago = now()->format('Y-m-d');

        $usuario = Auth::user();
        if ($usuario->tipo_usuario === 'cobrador' && $usuario->cobrador_id) {
            $this->cobrador_id = $usuario->cobrador_id;
        }
    }

    public function updated($propertyName)
    {
        $this->validateOnly($propertyName);
    }

    public function updatedExonerarMora()
    {
        $this->actualizarMontos();
    }

    public function updatedPorcentajeDescuento()
    {
        $this->actualizarMontos();
    }

    public function updatedMontoAplicar()
    {
        $this->actualizarMontos();
    }

    public function buscarClientePorDoc()
    {
        if (!$this->buscarClientePorDocumento) return;

        $cliente = Cliente::where('empresa_id', Auth::user()->empresa_id)
            ->where('cedula', $this->buscarClientePorDocumento)
            ->where('estado', '!=', 'retirado')
            ->first();

        if ($cliente) {
            $this->cliente_id = $cliente->id;
            $this->updatedClienteId();
            $this->buscarClientePorDocumento = '';
        } else {
            session()->flash('error', 'No se encontró cliente con la cédula: ' . $this->buscarClientePorDocumento);
        }
    }

    public function updatedClienteId()
    {
        if ($this->cliente_id) {
            $cliente = Cliente::with(['barrio', 'cobrador'])
                ->where('empresa_id', Auth::user()->empresa_id)
                ->find($this->cliente_id);

            if ($cliente) {
                $this->cargarFacturasCliente();
                if (!$this->cobrador_id && $cliente->cobrador_id) {
                    $this->cobrador_id = $cliente->cobrador_id;
                }
            }
        } else {
            $this->facturasCliente = [];
            $this->facturasSeleccionadas = [];
            $this->actualizarMontos();
        }
    }

    public function seleccionarCliente($clienteId): void
    {
        $this->cliente_id = $clienteId ?: '';
        $this->updatedClienteId();
    }

    public function cargarFacturasCliente()
    {
        if (!$this->cliente_id) return;

        $facturas = Factura::with(['periodoFacturacion', 'detalles'])
            ->where('cliente_id', $this->cliente_id)
            ->whereIn('estado', ['pendiente', 'vencido', 'parcial'])
            ->orderBy('fecha_vencimiento', 'asc')
            ->get();

        $facturasConsolidadas = Factura::with(['periodoFacturacion', 'detalles'])
            ->where('empresa_id', Auth::user()->empresa_id)
            ->where('cliente_id', $this->cliente_id)
            ->where('estado', 'consolidado')->get();

        $pagadoPorPeriodo = collect();
        if (Schema::hasTable('pago_asignaciones')) {
            $pagadoPorPeriodo = PagoAsignacion::whereHas('pago', function ($q) {
                $q->where('cliente_id', $this->cliente_id)
                    ->where('empresa_id', Auth::user()->empresa_id)
                    ->where('estado', 'confirmado');
            })->get()->groupBy('periodo')->map(fn ($items) => (float) $items->sum('monto'));
        }

        $this->facturasCliente = $facturas->map(function ($factura) use ($facturasConsolidadas, $pagadoPorPeriodo) {
            $desglose = collect([$factura])->merge($facturasConsolidadas->filter(fn ($anterior) => (float) $anterior->saldo_pendiente > 0))
                ->flatMap(fn ($f) => $f->detalles->whereIn('tipo', ['servicio', 'mora', 'mora_pendiente']))
                ->unique(fn ($d) => strtolower(trim(preg_replace('/^(Servicio de agua|Deuda acumulada)\s*-\s*/i', '', $d->concepto))))->values()
                ->map(fn ($d) => ['concepto' => $d->concepto, 'monto' => (float)$d->subtotal]);

            // Las facturas consolidadas antiguas pueden no tener detalle guardado.
            // En ese caso se muestra explícitamente el saldo acumulado por período.
            foreach ($facturasConsolidadas as $anterior) {
                $periodo = $anterior->periodoFacturacion;
                $nombrePeriodo = $periodo
                    ? Carbon::createFromDate($periodo->aÃ±o, $periodo->mes, 1)->locale('es')->isoFormat('MMMM YYYY')
                    : 'período anterior';
                $saldo = (float) ($anterior->saldo_pendiente ?? $anterior->total);
                if ($saldo > 0 && !$desglose->contains(fn ($d) => str_contains($d['concepto'], $nombrePeriodo))) {
                    $desglose->push(['concepto' => "Deuda acumulada - {$nombrePeriodo}", 'monto' => $saldo]);
                }
            }
            $meses = ['enero'=>1, 'febrero'=>2, 'marzo'=>3, 'abril'=>4, 'mayo'=>5, 'junio'=>6,
                'julio'=>7, 'agosto'=>8, 'septiembre'=>9, 'setiembre'=>9, 'octubre'=>10,
                'noviembre'=>11, 'diciembre'=>12];
            $desglose = $desglose->sortBy(function ($detalle) use ($meses) {
                preg_match('/(' . implode('|', array_keys($meses)) . ')\s+(\d{4})/i', $detalle['concepto'], $match);
                return ((int) ($match[2] ?? 0) * 100) + ($meses[strtolower($match[1] ?? '')] ?? 0);
            })->values();

            // La fuente de verdad es el saldo de la factura. Distribuimos lo
            // efectivamente pagado desde el período más antiguo, aunque existan
            // asignaciones históricas incorrectas.
            // El pago puede pertenecer a una factura consolidada anterior.
            // Distribuir lo pagado desde el período más antiguo, igual que en
            // la boleta de cobro.
            $restantePagado = (float) $facturasConsolidadas
                ->sum(fn ($anterior) => max(0, (float) $anterior->total - (float) $anterior->saldo_pendiente));
            $desglose = $desglose->map(function ($detalle) use (&$restantePagado) {
                $pagado = min((float) $detalle['monto'], $restantePagado);
                $restantePagado -= $pagado;
                $detalle['pagado'] = $pagado;
                $detalle['monto_original'] = $detalle['monto'];
                $detalle['monto'] = max(0, $detalle['monto'] - $pagado);
                return $detalle;
            })->filter(fn ($detalle) => $detalle['monto'] > 0 || $detalle['pagado'] > 0)->values()->toArray();
            return [
                'id'           => $factura->id,
                'numero'       => $factura->numero_factura,
                'periodo'      => Carbon::createFromDate(
                                    $factura->periodoFacturacion->año,
                                    $factura->periodoFacturacion->mes, 1
                                  )->locale('es')->isoFormat('MMM YYYY'),
                'subtotal'     => $factura->subtotal,
                'mora'         => (float) $factura->mora,
                'total'        => $factura->total,
                'pagado'       => $factura->monto_pagado ?? 0,
                'pendiente'    => $factura->saldo_pendiente,
                'vencimiento'  => $factura->fecha_vencimiento,
                'esta_vencida' => $factura->fecha_vencimiento->isPast(),
                'aviso'        => $factura->aviso,
                'estado'       => $factura->estado,
                'seleccionada' => false,
                'monto_a_pagar'=> 0,
                'desglose'     => $desglose,
            ];
        })->toArray();

        $facturaActual = $facturas->first();
        $incluyeAcumulados = $facturaActual?->detalles
            ->contains(fn ($detalle) => $detalle->tipo === 'saldo_pendiente'
                || stripos($detalle->concepto, 'Deuda acumulada') === 0);
        $saldoConsolidado = $incluyeAcumulados ? 0 : (float) $facturasConsolidadas
            ->where('saldo_pendiente', '>', 0)
            ->sum('saldo_pendiente');
        $this->deudaTotal = (float) collect($this->facturasCliente)->sum('pendiente') + $saldoConsolidado;

        $this->actualizarMontos();
    }

    public function toggleFactura($facturaIndex, $seleccionada)
    {
        if (isset($this->facturasCliente[$facturaIndex])) {
            $this->modoPago = 'total';
            $this->periodosSeleccionados = [];
            $this->facturasCliente[$facturaIndex]['seleccionada'] = $seleccionada;
            $this->facturasCliente[$facturaIndex]['monto_a_pagar'] = $seleccionada
                ? $this->facturasCliente[$facturaIndex]['pendiente']
                : 0;
            $this->actualizarMontos();
        }
    }

    public function togglePeriodo(string $concepto, $seleccionado): void
    {
        if ($seleccionado) $this->periodosSeleccionados[] = $concepto;
        else $this->periodosSeleccionados = array_values(array_diff($this->periodosSeleccionados, [$concepto]));
        $this->modoPago = 'periodos'; $this->actualizarMontos();
    }

    public function actualizarMontos()
    {
        $subtotal = 0;
        $moraTotal = 0;
        $this->facturasSeleccionadas = [];

        if ($this->modoPago === 'periodos' && $this->periodosSeleccionados) {
            $desglose = collect($this->facturasCliente)->flatMap(fn($f) => $f['desglose'] ?? [])->whereIn('concepto', $this->periodosSeleccionados);
            $subtotal = $desglose->sum('monto');
            $factura = collect($this->facturasCliente)->first();
            if ($factura) $this->facturasSeleccionadas[] = ['factura_id'=>$factura['id'], 'monto'=>$subtotal, 'mora'=>0];
        }
        foreach ($this->facturasCliente as $factura) {
            if ($this->modoPago === 'periodos' && $this->periodosSeleccionados) continue;
            if ($factura['seleccionada'] && $factura['monto_a_pagar'] > 0) {
                $subtotal  += $factura['monto_a_pagar'];
                $moraTotal += $factura['mora'];
                $this->facturasSeleccionadas[] = [
                    'factura_id' => $factura['id'],
                    'monto'      => $factura['monto_a_pagar'],
                    'mora'       => $factura['mora'],
                ];
            }
        }

        $this->montoTotal     = $subtotal;
        $this->montoMoraTotal = $moraTotal;

        // Aplicar exoneración de mora
        $baseDescuento = $this->exonerar_mora ? ($subtotal - $moraTotal) : $subtotal;

        // Aplicar descuento porcentual
        $this->montoDescuento = round($baseDescuento * ((float)$this->porcentaje_descuento / 100), 0);
        $this->montoFinal     = $baseDescuento - $this->montoDescuento;

        // Permite registrar un pago menor al total seleccionado.
        if ($this->montoAplicar !== '' && (float) $this->montoAplicar > 0) {
            $this->montoFinal = min($this->montoFinal, (float) $this->montoAplicar);
            $restante = $this->montoFinal;
            foreach ($this->facturasSeleccionadas as &$seleccionada) {
                $aplicar = min((float) $seleccionada['monto'], $restante);
                $seleccionada['monto'] = $aplicar;
                $restante -= $aplicar;
            }
            unset($seleccionada);
            $this->facturasSeleccionadas = array_values(array_filter($this->facturasSeleccionadas, fn ($f) => $f['monto'] > 0));
        }

        $this->montoRestante = floatval($this->monto) - $this->montoFinal;
    }

    public function updatedMonto()
    {
        $this->montoRestante = floatval($this->monto) - $this->montoFinal;
    }

    public function registrarPago()
    {
        $this->cargando = true;

        try {
            $this->validate();

            if (empty($this->facturasSeleccionadas)) {
                $this->addError('facturas', 'Debe seleccionar al menos una factura para procesar el pago');
                return;
            }

            $pagoService = app(PagoService::class);

            $datos = [
                'cliente_id'           => $this->cliente_id,
                'monto'                => $this->montoFinal,
                'metodo_pago_id'       => $this->metodo_pago_id,
                'cobrador_id'          => $this->cobrador_id,
                'fecha_pago'           => $this->fecha_pago,
                'observaciones'        => $this->observaciones ?: null,
                'empresa_id'           => Auth::user()->empresa_id,
                'facturas'             => $this->facturasSeleccionadas,
                'periodos_detalle'     => $this->modoPago === 'periodos'
                    ? collect($this->facturasCliente)->flatMap(fn ($f) => $f['desglose'] ?? [])
                        ->whereIn('concepto', $this->periodosSeleccionados)->values()->all()
                    : [],
                'exonerar_mora'        => $this->exonerar_mora,
                'mora_exonerada_total' => $this->exonerar_mora ? $this->montoMoraTotal : 0,
                'porcentaje_descuento' => $this->porcentaje_descuento,
                'descuento_total'      => $this->montoDescuento,
            ];

            $resultado = $pagoService->registrarPago($datos, Auth::id());

            if ($resultado['success']) {
                $pagoPrincipal = $resultado['pagos_creados'][0] ?? null;
                if ($pagoPrincipal) {
                }
                $cliente = Cliente::find($this->cliente_id);
                $montoFmt = number_format($this->montoFinal, 0, ',', '.');
                $vuelto = floatval($this->monto) - $this->montoFinal;

                $mensaje = "¡Pago de {$montoFmt} Gs. registrado para {$cliente->nombre} {$cliente->apellido}!";
                if ($this->exonerar_mora && $this->montoMoraTotal > 0) {
                    $moraFmt = number_format($this->montoMoraTotal, 0, ',', '.');
                    $mensaje .= " Mora exonerada: {$moraFmt} Gs.";
                }
                if ($this->montoDescuento > 0) {
                    $descFmt = number_format($this->montoDescuento, 0, ',', '.');
                    $mensaje .= " Descuento: {$descFmt} Gs.";
                }

                session()->flash('pago_exitoso', [
                    'mensaje'  => $mensaje,
                    'cliente'  => $cliente->nombre . ' ' . $cliente->apellido,
                    'monto'    => $montoFmt,
                    'vuelto'   => $vuelto > 0 ? number_format($vuelto, 0, ',', '.') : null,
                    'fecha'    => Carbon::parse($this->fecha_pago)->format('d/m/Y'),
                    'facturas' => count($this->facturasSeleccionadas),
                ]);

                $this->dispatch('pagoActualizado');
                return redirect('/pagos');
            } else {
                session()->flash('error', $resultado['message']);
                $this->addError('general', $resultado['message']);
            }
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            \Log::error('Payment registration failed: ' . $e->getMessage());
            session()->flash('error', $e->getMessage());
            $this->addError('general', $e->getMessage());
        } finally {
            $this->cargando = false;
        }
    }

    public function cancelar()
    {
        return redirect('/pagos');
    }

    public function render()
    {
        $empresaId = Auth::user()->empresa_id;
        $this->crearMetodosPredeterminadosSiFaltan($empresaId);

        $clientes = Cliente::where('empresa_id', $empresaId)
            ->where('estado', '!=', 'retirado')
            ->orderBy('nombre')->orderBy('apellido')
            ->get()
            ->map(fn($c) => [
                'id'             => $c->id,
                'nombre_completo'=> $c->nombre . ' ' . $c->apellido . ' (' . $c->cedula . ')',
                'direccion'      => $c->direccion,
            ]);

        $metodosPago = MetodoPago::where('empresa_id', $empresaId)->activos()->orderBy('nombre')->get();
        $cobradores  = Cobrador::where('empresa_id', $empresaId)->where('estado', 'activo')->orderBy('nombre')->get();

        $clienteSeleccionado = $this->cliente_id
            ? Cliente::with(['barrio', 'cobrador'])->where('empresa_id', $empresaId)->find($this->cliente_id)
            : null;

        return view('livewire.pagos.pago-form', [
            'clientes'           => $clientes,
            'metodosPago'        => $metodosPago,
            'cobradores'         => $cobradores,
            'cliente'            => $clienteSeleccionado,
        ]);
    }

    private function crearMetodosPredeterminadosSiFaltan(?int $empresaId): void
    {
        if (!$empresaId || MetodoPago::where('empresa_id', $empresaId)->exists()) return;

        foreach ([['EFE', 'Efectivo'], ['TRA', 'Transferencia'], ['QR', 'QR'], ['TAR', 'Tarjeta']] as $orden => [$codigo, $nombre]) {
            MetodoPago::create(['empresa_id' => $empresaId, 'codigo' => $codigo, 'nombre' => $nombre, 'estado' => 'activo', 'orden' => $orden]);
        }
    }
}
