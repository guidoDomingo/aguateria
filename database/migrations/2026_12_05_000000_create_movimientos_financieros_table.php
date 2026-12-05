<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('movimientos_financieros', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('metodo_pago_id')->nullable()->constrained('metodos_pago')->nullOnDelete();
            $table->foreignId('pago_id')->nullable()->unique()->constrained('pagos')->nullOnDelete();
            $table->enum('tipo', ['ingreso', 'egreso']);
            $table->string('categoria', 100);
            $table->decimal('monto', 14, 2);
            $table->date('fecha');
            $table->string('referencia', 150)->nullable();
            $table->string('beneficiario', 150)->nullable();
            $table->text('descripcion')->nullable();
            $table->string('comprobante')->nullable();
            $table->enum('estado', ['confirmado', 'anulado'])->default('confirmado');
            $table->timestamps();
            $table->index(['empresa_id', 'tipo', 'fecha']);
        });
    }

    public function down(): void { Schema::dropIfExists('movimientos_financieros'); }
};
