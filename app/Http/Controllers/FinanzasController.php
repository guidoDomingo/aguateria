<?php
namespace App\Http\Controllers;
use App\Models\MovimientoFinanciero;
use Illuminate\Http\Request;

class FinanzasController extends Controller
{
    public function reporte(Request $request)
    {
        $empresaId = auth()->user()->empresa_id;
        $movimientos = MovimientoFinanciero::with(['usuario','metodoPago','pago.cliente','pago.factura.periodo'])
            ->where('empresa_id',$empresaId)->where('estado','confirmado')
            ->where(function($q){$q->whereNull('pago_id')->orWhereHas('pago',fn($p)=>$p->where('estado','confirmado'));})
            ->when($request->tipo,fn($q)=>$q->where('tipo',$request->tipo))
            ->when($request->desde,fn($q)=>$q->whereDate('fecha','>=',$request->desde))
            ->when($request->hasta,fn($q)=>$q->whereDate('fecha','<=',$request->hasta))
            ->orderBy('fecha')->orderBy('id')->get();
        $ingresos=$movimientos->where('tipo','ingreso')->sum('monto'); $egresos=$movimientos->where('tipo','egreso')->sum('monto');
        $view=view('finanzas.reporte',compact('movimientos','ingresos','egresos'))->with('empresa',auth()->user()->empresa);
        if ($request->boolean('descargar')) return response($view->render())->header('Content-Type','text/html')->header('Content-Disposition','attachment; filename="reporte-finanzas.html"');
        return $view;
    }
}
