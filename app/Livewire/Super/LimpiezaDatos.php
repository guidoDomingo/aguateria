<?php

namespace App\Livewire\Super;

use App\Models\Empresa;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class LimpiezaDatos extends Component
{
    public $empresas;
    public ?int $empresaId = null;
    public string $confirmacion = '';
    public string $mensaje = '';
    public bool $completado = false;

    public function mount(): void
    {
        $this->cargarEmpresas();
    }

    public function updatedEmpresaId(): void
    {
        $this->confirmacion = '';
        $this->mensaje = '';
        $this->completado = false;
    }

    public function limpiar(): void
    {
        $empresa = Empresa::find($this->empresaId);

        if (!$empresa) {
            $this->addError('empresaId', 'Seleccioná una empresa válida.');
            return;
        }

        if ($this->confirmacion !== $empresa->nombre) {
            $this->addError('confirmacion', 'La confirmación no coincide exactamente con el nombre de la empresa.');
            return;
        }

        try {
            DB::transaction(function () use ($empresa) {
                // Se borran primero las tablas dependientes para respetar las FK.
                $tablas = [
                    'avisos_mora', 'metas_cobranza',
                    'reconexiones', 'cortes_servicio', 'notificaciones', 'pagos',
                    'facturas', 'periodos_facturacion',
                    'suscripciones', 'cobradores', 'clientes', 'zonas', 'barrios',
                    'tarifas', 'metodos_pago', 'configuraciones_recibos',
                    'configuracion_recibos', 'numeracion_comprobantes',
                    'configuraciones',
                ];

                foreach ($tablas as $tabla) {
                    if (DB::getSchemaBuilder()->hasTable($tabla)) {
                        DB::table($tabla)->where('empresa_id', $empresa->id)->delete();
                    }
                }

                // Los usuarios y la ficha de la empresa se conservan para poder
                // configurar nuevamente el sistema después de la limpieza.
                DB::table('logs_sistema')->where('empresa_id', $empresa->id)->delete();
            });

            $this->confirmacion = '';
            $this->completado = true;
            $this->mensaje = 'La información de la empresa fue eliminada correctamente.';
        } catch (\Throwable $e) {
            report($e);
            $this->addError('limpieza', 'No se pudo completar la limpieza. No se aplicaron cambios.');
        }
    }

    private function cargarEmpresas(): void
    {
        $this->empresas = Empresa::query()->orderBy('nombre')->get(['id', 'nombre', 'codigo']);
    }

    public function render()
    {
        return view('livewire.super.limpieza-datos')
            ->layout('layouts.app', ['title' => 'Limpieza de datos']);
    }
}
