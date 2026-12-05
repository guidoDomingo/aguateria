<?php

namespace App\Livewire\Super;

use App\Models\Empresa;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class AsignarEmpresa extends Component
{
    public $usuarios;
    public $empresas;
    public ?int $usuarioId = null;
    public ?int $empresaId = null;
    public string $mensaje = '';

    public function mount(): void
    {
        $this->usuarios = User::where('tipo_usuario', '!=', 'super_admin')
            ->when(!Auth::user()->isSuperAdmin(), fn ($q) => $q->where('empresa_id', Auth::user()->empresa_id))
            ->orderBy('name')->get();
        $this->empresas = Empresa::when(!Auth::user()->isSuperAdmin(), fn ($q) => $q->whereKey(Auth::user()->empresa_id))
            ->orderBy('nombre')->get(['id', 'nombre', 'codigo']);
    }

    public function cargarEmpresa(): void
    {
        $this->empresaId = User::find($this->usuarioId)?->empresa_id;
    }

    public function asignar(): void
    {
        $this->validate([
            'usuarioId' => 'required|exists:users,id',
            'empresaId' => 'required|exists:empresas,id',
        ]);

        $usuario = User::where('tipo_usuario', '!=', 'super_admin')
            ->when(!Auth::user()->isSuperAdmin(), fn ($q) => $q->where('empresa_id', Auth::user()->empresa_id))
            ->findOrFail($this->usuarioId);
        if (!Auth::user()->isSuperAdmin() && (int) $this->empresaId !== (int) Auth::user()->empresa_id) {
            abort(403);
        }
        $usuario->update(['empresa_id' => $this->empresaId, 'tipo_usuario' => 'admin_empresa']);
        $this->mensaje = 'Usuario asociado correctamente a la empresa.';
    }

    public function render()
    {
        return view('livewire.super.asignar-empresa')->layout('layouts.app', ['title' => 'Asignar empresa']);
    }
}
