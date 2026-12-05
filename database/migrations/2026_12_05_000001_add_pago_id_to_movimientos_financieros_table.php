<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('movimientos_financieros') && !Schema::hasColumn('movimientos_financieros', 'pago_id')) {
            Schema::table('movimientos_financieros', function (Blueprint $table) {
                $table->foreignId('pago_id')->nullable()->unique()->after('metodo_pago_id')->constrained('pagos')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('movimientos_financieros') && Schema::hasColumn('movimientos_financieros', 'pago_id')) {
            Schema::table('movimientos_financieros', function (Blueprint $table) {
                $table->dropForeign(['pago_id']);
                $table->dropUnique(['pago_id']);
                $table->dropColumn('pago_id');
            });
        }
    }
};
