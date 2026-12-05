<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MovimientoFinanciero extends Model
{
    protected $table = 'movimientos_financieros';
    protected $fillable = ['empresa_id', 'user_id', 'metodo_pago_id', 'pago_id', 'tipo', 'categoria', 'monto', 'fecha', 'referencia', 'beneficiario', 'descripcion', 'comprobante', 'estado'];
    protected $casts = ['monto' => 'decimal:2', 'fecha' => 'date'];
    public function empresa() { return $this->belongsTo(Empresa::class); }
    public function usuario() { return $this->belongsTo(User::class, 'user_id'); }
    public function metodoPago() { return $this->belongsTo(MetodoPago::class); }
    public function pago() { return $this->belongsTo(Pago::class); }
}
