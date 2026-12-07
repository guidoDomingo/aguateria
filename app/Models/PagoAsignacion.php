<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PagoAsignacion extends Model { protected $table='pago_asignaciones'; protected $fillable=['pago_id','factura_id','periodo','monto']; protected $casts=['monto'=>'decimal:2']; public function pago(){return $this->belongsTo(Pago::class);} public function factura(){return $this->belongsTo(Factura::class);} }
