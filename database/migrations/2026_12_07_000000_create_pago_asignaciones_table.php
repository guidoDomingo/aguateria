<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration { public function up(): void { Schema::create('pago_asignaciones', function(Blueprint $t){$t->id();$t->foreignId('pago_id')->constrained('pagos')->cascadeOnDelete();$t->foreignId('factura_id')->nullable()->constrained('facturas')->nullOnDelete();$t->string('periodo',100);$t->decimal('monto',14,2);$t->timestamps();}); } public function down(): void { Schema::dropIfExists('pago_asignaciones'); } };
