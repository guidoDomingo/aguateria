<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Hash;
use Carbon\Carbon;

class DemoFinanzasSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $empresa = DB::table('empresas')->where('codigo', 'DEMO-FINANZAS')->first();
        if (!$empresa) {
            $empresaId = DB::table('empresas')->insertGetId(['codigo'=>'DEMO-FINANZAS','nombre'=>'Empresa Demo Finanzas','razon_social'=>'Empresa Demo Finanzas S.A.','ruc'=>'80000000-0','direccion'=>'Av. Demo 123, Asunción','telefono'=>'021-000000','email'=>'demo.finanzas@aguateria.test','estado'=>'activa','pais'=>'Paraguay','created_at'=>$now,'updated_at'=>$now]);
        } else $empresaId = $empresa->id;

        $usuario = DB::table('users')->where('empresa_id', $empresaId)->whereIn('tipo_usuario', ['admin_empresa','super_admin'])->first();
        if (!$usuario) {
            $demoEmail = 'demo.admin@aguateria.test';
            $usuarioId = DB::table('users')->where('email', $demoEmail)->value('id');
            if (!$usuarioId) $usuarioId = DB::table('users')->insertGetId(['empresa_id'=>$empresaId,'name'=>'Admin Demo','apellido'=>'Finanzas','email'=>$demoEmail,'password'=>Hash::make('Demo12345!'),'tipo_usuario'=>'admin_empresa','estado'=>'activo','email_verified_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);
            $usuario = DB::table('users')->where('id',$usuarioId)->first();
        }
        if (!$usuario) throw new \RuntimeException('Primero debe existir al menos un usuario.');

        $ciudad = DB::table('ciudades')->first() ?? (object)['id' => DB::table('ciudades')->insertGetId(['nombre'=>'Asunción','departamento'=>'Central','pais'=>'Paraguay','activo'=>1,'created_at'=>$now,'updated_at'=>$now])];
        $barrio = DB::table('barrios')->where(['empresa_id'=>$empresaId,'nombre'=>'Barrio Demo'])->first();
        $barrioId = $barrio?->id ?? DB::table('barrios')->insertGetId(['empresa_id'=>$empresaId,'ciudad_id'=>$ciudad->id,'nombre'=>'Barrio Demo','activo'=>1,'created_at'=>$now,'updated_at'=>$now]);
        $tarifa = DB::table('tarifas')->where(['empresa_id'=>$empresaId,'codigo'=>'DEMO'])->first();
        $tarifaId = $tarifa?->id ?? DB::table('tarifas')->insertGetId(['empresa_id'=>$empresaId,'codigo'=>'DEMO','nombre'=>'Tarifa Demo','monto_mensual'=>100000,'estado'=>'activa','created_at'=>$now,'updated_at'=>$now]);
        $metodo = DB::table('metodos_pago')->where(['empresa_id'=>$empresaId,'codigo'=>'EFE'])->first();
        $metodoId = $metodo?->id ?? DB::table('metodos_pago')->insertGetId(['empresa_id'=>$empresaId,'codigo'=>'EFE','nombre'=>'Efectivo','estado'=>'activo','created_at'=>$now,'updated_at'=>$now]);
        $periodoId = DB::table('periodos_facturacion')->where(['empresa_id'=>$empresaId,'año'=>$now->year,'mes'=>$now->month])->value('id');
        $periodoId ??= DB::table('periodos_facturacion')->insertGetId(['empresa_id'=>$empresaId,'año'=>$now->year,'mes'=>$now->month,'nombre'=>$now->translatedFormat('F Y'),'fecha_inicio'=>$now->copy()->startOfMonth()->toDateString(),'fecha_fin'=>$now->copy()->endOfMonth()->toDateString(),'fecha_vencimiento'=>$now->copy()->addDays(15)->toDateString(),'estado'=>'facturado','created_at'=>$now,'updated_at'=>$now]);

        $clientes = [];
        foreach ([['Ana','Gómez'],['Bruno','López'],['Comercial Demo','S.A.']] as $i => $nombre) {
            $codigo = 'DEMO-'.($i+1); $cliente = DB::table('clientes')->where(['empresa_id'=>$empresaId,'codigo_cliente'=>$codigo])->first();
            $clientes[] = $cliente?->id ?? DB::table('clientes')->insertGetId(['empresa_id'=>$empresaId,'codigo_cliente'=>$codigo,'nombre'=>$nombre[0],'apellido'=>$nombre[1],'tipo_persona'=>$i===2?'juridica':'fisica','direccion'=>'Dirección de prueba '.$codigo,'barrio_id'=>$barrioId,'tarifa_id'=>$tarifaId,'tipo_cliente'=>$i===2?'comercial':'residencial','fecha_alta'=>$now->toDateString(),'estado'=>'activo','created_at'=>$now,'updated_at'=>$now]);
        }

        foreach ($clientes as $i => $clienteId) {
            $numero = 'DEMO-FAC-'.($i+1); $factura = DB::table('facturas')->where('numero_factura',$numero)->first();
            if (!$factura) {
                $pagada = $i === 0; $total = 100000 + ($i * 25000); $facturaId = DB::table('facturas')->insertGetId(['empresa_id'=>$empresaId,'cliente_id'=>$clienteId,'periodo_id'=>$periodoId,'numero_factura'=>$numero,'serie'=>'D','numero'=>$i+1,'subtotal'=>$total,'total'=>$total,'saldo_pendiente'=>$pagada?0:$total,'fecha_emision'=>$now->copy()->subDays(10)->toDateString(),'fecha_vencimiento'=>$now->copy()->addDays(10)->toDateString(),'fecha_pago'=>$pagada?$now->toDateString():null,'estado'=>$pagada?'pagado':'pendiente','tipo_factura'=>'mensual','created_at'=>$now,'updated_at'=>$now]);
                if ($pagada) {
                    $pagoId = DB::table('pagos')->insertGetId(['empresa_id'=>$empresaId,'cliente_id'=>$clienteId,'factura_id'=>$facturaId,'metodo_pago_id'=>$metodoId,'user_id'=>$usuario->id,'numero_recibo'=>'DEMO-REC-'.$i,'monto_pagado'=>$total,'fecha_pago'=>$now->toDateString(),'estado'=>'confirmado','observaciones'=>'Pago creado por DemoFinanzas','created_at'=>$now,'updated_at'=>$now]);
                    if (DB::getSchemaBuilder()->hasTable('movimientos_financieros')) DB::table('movimientos_financieros')->insert(['empresa_id'=>$empresaId,'user_id'=>$usuario->id,'metodo_pago_id'=>$metodoId,'pago_id'=>$pagoId,'tipo'=>'ingreso','categoria'=>'Pago de cliente','monto'=>$total,'fecha'=>$now->toDateString(),'referencia'=>'DEMO-REC-'.$i,'descripcion'=>'Ingreso automático de prueba','estado'=>'confirmado','created_at'=>$now,'updated_at'=>$now]);
                }
            }
        }
        if (DB::getSchemaBuilder()->hasTable('movimientos_financieros')) foreach ([['egreso','Combustible',20000],['egreso','Mantenimiento',75000],['ingreso','Venta adicional',50000]] as $i => [$tipo,$categoria,$monto]) DB::table('movimientos_financieros')->updateOrInsert(['empresa_id'=>$empresaId,'referencia'=>'DEMO-MOV-'.$i],['user_id'=>$usuario->id,'tipo'=>$tipo,'categoria'=>$categoria,'monto'=>$monto,'fecha'=>$now->copy()->subDays($i)->toDateString(),'descripcion'=>'Movimiento de prueba DemoFinanzas','estado'=>'confirmado','created_at'=>$now,'updated_at'=>$now]);
        $this->command->info("Demo creada. Empresa ID: {$empresaId}. Usuario: {$usuario->email}");
    }
}
