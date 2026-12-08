<?php

namespace App\Livewire\Facturas;

use App\Models\Cliente;
use App\Services\FacturacionService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class GenerarFacturas extends Component
{
    public int $anio;
    public int $mes;
    public string $modo = 'todos';
    public array $clientesSeleccionados = [];
    public string $buscar = '';

    public function mount(): void { $this->anio = now()->year; $this->mes = now()->month; }
    public function generar(): void
    {
        $this->validate(['anio'=>'required|integer|min:2020|max:2100','mes'=>'required|integer|min:1|max:12','modo'=>'required|in:todos,seleccionados','clientesSeleccionados'=>'required_if:modo,seleccionados|array|min:1']);
        $ids = $this->modo === 'seleccionados' ? $this->clientesSeleccionados : null;
        $resultado = app(FacturacionService::class)->generarFacturasMensuales($this->anio, $this->mes, Auth::user()->empresa_id, $ids);
        session()->flash($resultado['success'] ? 'message' : 'error', $resultado['message']);
    }
    public function render()
    {
        $clientes = Cliente::where('empresa_id', Auth::user()->empresa_id)->where('estado','activo')->where(function($q){$q->where('nombre','like',"%{$this->buscar}%")->orWhere('apellido','like',"%{$this->buscar}%")->orWhere('codigo_cliente','like',"%{$this->buscar}%");})->orderBy('nombre')->get();
        return view('livewire.facturas.generar-facturas',['clientes'=>$clientes])->layout('layouts.app',['title'=>'Generar facturas']);
    }
}
