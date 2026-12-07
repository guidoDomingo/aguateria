<?php

namespace App\Livewire\Pagos;

use App\Models\Cliente;
use App\Models\Cobrador;
use App\Models\MetodoPago;
use App\Models\Factura;
use App\Services\PagoService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class PagoMasivo extends Component
{
    public string $buscar = '';
    public array $clientesSeleccionados = [];
    public $metodo_pago_id = '';
    public $cobrador_id = '';
    public string $fecha_pago = '';
    public string $observaciones = '';

    public function mount(): void { $this->fecha_pago = now()->format('Y-m-d'); }
    public function updatedBuscar(): void { $this->clientesSeleccionados = []; }

    public function registrar(): void
    {
        $this->validate([
            'clientesSeleccionados' => 'required|array|min:1',
            'clientesSeleccionados.*' => 'integer|exists:clientes,id',
            'metodo_pago_id' => 'required|exists:metodos_pago,id',
            'cobrador_id' => 'nullable|exists:cobradores,id',
            'fecha_pago' => 'required|date|before_or_equal:today',
            'observaciones' => 'nullable|string|max:500',
        ]);

        $empresaId = Auth::user()->empresa_id;
        $clientes = Cliente::where('empresa_id', $empresaId)->whereIn('id', $this->clientesSeleccionados)->get();
        $resultado = ['clientes' => 0, 'pagos' => 0, 'monto' => 0, 'sin_deuda' => []];

        DB::transaction(function () use ($clientes, $empresaId, &$resultado) {
            $servicio = app(PagoService::class);
            foreach ($clientes as $cliente) {
                $facturas = Factura::where('empresa_id', $empresaId)->where('cliente_id', $cliente->id)
                    ->whereIn('estado', ['pendiente', 'vencido', 'parcial'])->where('saldo_pendiente', '>', 0)
                    ->orderBy('fecha_vencimiento')->orderBy('id')->get();
                if ($facturas->isEmpty()) { $resultado['sin_deuda'][] = $cliente->nombre.' '.$cliente->apellido; continue; }
                foreach ($facturas as $factura) {
                    $pago = $servicio->registrar([
                        'empresa_id' => $empresaId, 'cliente_id' => $cliente->id, 'factura_id' => $factura->id,
                        'metodo_pago_id' => $this->metodo_pago_id, 'cobrador_id' => $this->cobrador_id ?: null,
                        'monto_pagado' => $factura->saldo_pendiente, 'fecha_pago' => $this->fecha_pago,
                        'estado' => 'confirmado', 'observaciones' => $this->observaciones ?: 'Pago masivo',
                    ]);
                    $resultado['pagos']++; $resultado['monto'] += (float) $pago->monto_pagado;
                }
                $resultado['clientes']++;
            }
        });
        session()->flash('message', "Pago masivo completado: {$resultado['pagos']} pagos por ".number_format($resultado['monto'], 0, ',', '.').' Gs.');
        if ($resultado['sin_deuda']) session()->flash('warning', 'Sin deuda: '.implode(', ', $resultado['sin_deuda']));
        $this->clientesSeleccionados = [];
    }

    public function render()
    {
        $empresaId = Auth::user()->empresa_id;
        $clientes = Cliente::where('empresa_id', $empresaId)->where('estado', '!=', 'retirado')
            ->where(function ($q) { $q->where('nombre', 'like', "%{$this->buscar}%")->orWhere('apellido', 'like', "%{$this->buscar}%")->orWhere('cedula', 'like', "%{$this->buscar}%")->orWhere('codigo_cliente', 'like', "%{$this->buscar}%"); })
            ->withSum(['facturas as deuda_total' => fn ($q) => $q->whereIn('estado', ['pendiente','vencido','parcial'])->where('saldo_pendiente','>',0)], 'saldo_pendiente')->orderBy('nombre')->get();
        return view('livewire.pagos.pago-masivo', ['clientes' => $clientes, 'metodos' => MetodoPago::where('empresa_id',$empresaId)->activos()->orderBy('nombre')->get(), 'cobradores' => Cobrador::where('empresa_id',$empresaId)->where('estado','activo')->orderBy('nombre')->get()])->layout('layouts.app', ['title' => 'Pagos masivos']);
    }
}
