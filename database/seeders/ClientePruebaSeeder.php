<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ClientePruebaSeeder extends Seeder
{
    public function run(): void
    {
        $empresa = DB::table('empresas')->where('codigo', 'DEMO-FINANZAS')->first();
        if (!$empresa) throw new \RuntimeException('Primero ejecutá DemoFinanzasSeeder.');

        $ciudad = DB::table('ciudades')->first();
        if (!$ciudad) {
            $ciudadId = DB::table('ciudades')->insertGetId(['nombre'=>'Asunción','departamento'=>'Central','pais'=>'Paraguay','activo'=>1,'created_at'=>now(),'updated_at'=>now()]);
        } else $ciudadId = $ciudad->id;
        $barrio = DB::table('barrios')->where(['empresa_id'=>$empresa->id,'nombre'=>'Barrio Demo'])->first();
        $barrioId = $barrio?->id ?? DB::table('barrios')->insertGetId(['empresa_id'=>$empresa->id,'ciudad_id'=>$ciudadId,'nombre'=>'Barrio Demo','activo'=>1,'created_at'=>now(),'updated_at'=>now()]);
        $tarifa = DB::table('tarifas')->where(['empresa_id'=>$empresa->id,'codigo'=>'DEMO'])->first();
        $tarifaId = $tarifa?->id ?? DB::table('tarifas')->insertGetId(['empresa_id'=>$empresa->id,'codigo'=>'DEMO','nombre'=>'Tarifa Demo','monto_mensual'=>100000,'estado'=>'activa','created_at'=>now(),'updated_at'=>now()]);

        $codigo = 'PRUEBA-DEUDA-01';
        $existente = DB::table('clientes')->where(['empresa_id' => $empresa->id, 'codigo_cliente' => $codigo])->first();
        $clienteId = $existente?->id ?? DB::table('clientes')->insertGetId([
            'empresa_id' => $empresa->id, 'codigo_cliente' => $codigo,
            'nombre' => 'Cliente Prueba', 'apellido' => 'Deuda Acumulada',
            'tipo_persona' => 'fisica', 'cedula' => '5555555',
            'telefono' => '0981000000', 'email' => 'cliente.prueba@aguateria.test',
            'direccion' => 'Av. de Prueba 123', 'barrio_id' => $barrioId,
            'tarifa_id' => $tarifaId, 'tipo_cliente' => 'residencial',
            'fecha_alta' => now()->toDateString(), 'estado' => 'activo',
            'observaciones' => 'Cliente creado para probar facturación y deuda acumulada.',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->command->info("Cliente de prueba listo: {$codigo} (ID {$clienteId})");
        $this->command->info('Usalo en Generar facturas para octubre y luego diciembre.');
    }
}
