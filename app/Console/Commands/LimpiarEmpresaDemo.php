<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class LimpiarEmpresaDemo extends Command
{
    protected $signature = 'aguateria:limpiar-demo {--force}';
    protected $description = 'Limpia los datos de la empresa DEMO-FINANZAS conservando empresa y usuarios';

    public function handle(): int
    {
        if (!$this->option('force')) { $this->error('Usá --force para confirmar la limpieza.'); return self::FAILURE; }
        $empresa = DB::table('empresas')->where('codigo', 'DEMO-FINANZAS')->first();
        if (!$empresa) { $this->error('Empresa DEMO-FINANZAS no encontrada.'); return self::FAILURE; }
        DB::transaction(function () use ($empresa) {
            $id = $empresa->id;
            $clienteIds = DB::table('clientes')->where('empresa_id',$id)->pluck('id');
            $facturaIds = DB::table('facturas')->where('empresa_id',$id)->pluck('id');
            $pagoIds = DB::table('pagos')->where('empresa_id',$id)->pluck('id');
            if ($pagoIds->isNotEmpty()) DB::table('recibos')->whereIn('pago_id',$pagoIds)->delete();
            if ($facturaIds->isNotEmpty()) DB::table('factura_detalles')->whereIn('factura_id',$facturaIds)->delete();
            if ($clienteIds->isNotEmpty()) { DB::table('historial_clientes')->whereIn('cliente_id',$clienteIds)->delete(); DB::table('avisos_mora')->whereIn('cliente_id',$clienteIds)->delete(); }
            DB::table('movimientos_financieros')->where('empresa_id',$id)->delete();
            foreach (['notificaciones','reconexiones','cortes_servicio','metas_cobranza','pagos','facturas','periodos_facturacion','clientes','cobradores','zonas','barrios','tarifas','metodos_pago','configuraciones','configuracion_recibos','configuraciones_recibos','numeracion_comprobantes','suscripciones'] as $table) DB::table($table)->where('empresa_id',$id)->delete();
            DB::table('logs_sistema')->where('empresa_id',$id)->delete();
        });
        $this->info('Empresa Demo Finanzas limpiada correctamente. Empresa y usuarios conservados.');
        return self::SUCCESS;
    }
}
