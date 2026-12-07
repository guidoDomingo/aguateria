<?php

namespace App\Livewire\Finanzas;

use App\Models\MetodoPago;
use App\Models\MovimientoFinanciero;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

class MovimientoIndex extends Component
{
    use WithPagination;
    public string $tipo = 'egreso', $categoria = '', $monto = '', $fecha = '', $referencia = '', $beneficiario = '', $descripcion = '', $filtroTipo = '', $desde = '', $hasta = '';
    public ?int $metodo_pago_id = null;
    public bool $mostrarFormulario = false;
    public ?int $editandoId = null;

    public function mount(): void { $this->fecha = now()->format('Y-m-d'); }
    public function guardar(): void
    {
        $data = $this->validate([
            'tipo' => 'required|in:ingreso,egreso', 'categoria' => 'required|string|max:100',
            'monto' => 'required|numeric|min:0.01', 'fecha' => 'required|date',
            'metodo_pago_id' => 'nullable|exists:metodos_pago,id', 'referencia' => 'nullable|string|max:150',
            'beneficiario' => 'nullable|string|max:150', 'descripcion' => 'nullable|string|max:500',
        ]);
        $data['empresa_id'] = Auth::user()->empresa_id; $data['user_id'] = Auth::id();
        if ($this->editandoId) {
            $movimiento = MovimientoFinanciero::where('empresa_id', Auth::user()->empresa_id)->whereNull('pago_id')->findOrFail($this->editandoId);
            $movimiento->update($data);
            session()->flash('message', 'Movimiento actualizado correctamente.');
        } else {
            MovimientoFinanciero::create($data);
            session()->flash('message', 'Movimiento registrado correctamente.');
        }
        $this->reset(['categoria', 'monto', 'referencia', 'beneficiario', 'descripcion', 'metodo_pago_id']);
        $this->editandoId = null; $this->fecha = now()->format('Y-m-d'); $this->mostrarFormulario = false;
    }

    public function editar(int $id): void
    {
        $m = MovimientoFinanciero::where('empresa_id', Auth::user()->empresa_id)->whereNull('pago_id')->findOrFail($id);
        $this->editandoId = $m->id; $this->tipo = $m->tipo; $this->categoria = $m->categoria;
        $this->monto = (string) $m->monto; $this->fecha = $m->fecha->format('Y-m-d'); $this->metodo_pago_id = $m->metodo_pago_id;
        $this->referencia = $m->referencia ?? ''; $this->beneficiario = $m->beneficiario ?? ''; $this->descripcion = $m->descripcion ?? '';
        $this->mostrarFormulario = true;
    }

    public function eliminar(int $id): void
    {
        MovimientoFinanciero::where('empresa_id', Auth::user()->empresa_id)->whereNull('pago_id')->findOrFail($id)->delete();
        session()->flash('message', 'Movimiento eliminado correctamente.');
    }
    public function render()
    {
        $empresaId = Auth::user()->empresa_id;
        $query = MovimientoFinanciero::with(['usuario', 'metodoPago', 'pago.cliente', 'pago.factura.periodo'])->where('empresa_id', $empresaId)->where('estado', 'confirmado')->where(function ($q) { $q->whereNull('pago_id')->orWhereHas('pago', fn ($p) => $p->where('estado', 'confirmado')); })
            ->when($this->filtroTipo, fn ($q) => $q->where('tipo', $this->filtroTipo))
            ->when($this->desde, fn ($q) => $q->whereDate('fecha', '>=', $this->desde))
            ->when($this->hasta, fn ($q) => $q->whereDate('fecha', '<=', $this->hasta));
        $movimientos = $query->latest('fecha')->latest('id')->paginate(15);
        $base = MovimientoFinanciero::where('empresa_id', $empresaId)->where('estado', 'confirmado')->where(function ($q) { $q->whereNull('pago_id')->orWhereHas('pago', fn ($p) => $p->where('estado', 'confirmado')); });
        $resumen = ['ingresos' => (clone $base)->where('tipo', 'ingreso')->sum('monto'), 'egresos' => (clone $base)->where('tipo', 'egreso')->sum('monto')];
        $grafico = collect(range(6, 0))->map(function ($dias) use ($base) {
            $fecha = now()->subDays($dias);
            return ['fecha' => $fecha->format('d/m'), 'ingresos' => (clone $base)->whereDate('fecha', $fecha)->where('tipo', 'ingreso')->sum('monto'), 'egresos' => (clone $base)->whereDate('fecha', $fecha)->where('tipo', 'egreso')->sum('monto')];
        });
        return view('livewire.finanzas.movimiento-index', ['movimientos' => $movimientos, 'metodos' => MetodoPago::where('empresa_id', $empresaId)->where('estado', 'activo')->get(), 'resumen' => $resumen, 'grafico' => $grafico]);
    }
}
