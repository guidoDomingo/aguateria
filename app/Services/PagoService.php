<?php

namespace App\Services;

use App\Models\Pago;
use App\Models\Factura;
use App\Models\Cliente;
use App\Models\Recibo;
use App\Models\MovimientoFinanciero;
use App\Repositories\PagoRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

class PagoService
{
    protected $pagoRepository;

    public function __construct(PagoRepository $pagoRepository)
    {
        $this->pagoRepository = $pagoRepository;
    }

    /**
     * Registrar un pago
     */
    public function registrar(array $datos): Pago
    {
        return DB::transaction(function () use ($datos) {
            // Generar número de recibo si no se proporciona
            if (empty($datos['numero_recibo'])) {
                $datos['numero_recibo'] = $this->pagoRepository->siguienteNumeroRecibo();
            }

            // Establecer usuario actual
            $datos['user_id'] = Auth::id();

            // Crear el pago
            $pago = $this->pagoRepository->create($datos);
            $this->registrarIngresoFinanciero($pago);

            // Si hay factura asociada, aplicar el pago
            if (!empty($datos['factura_id'])) {
                $factura = Factura::findOrFail($datos['factura_id']);
                $this->aplicarPagoAFactura($pago, $factura);
            }

            // Generar recibo
            $this->generarRecibo($pago);

            return $pago->load(['cliente', 'factura', 'metodoPago', 'cobrador', 'recibo']);
        });
    }

    /**
     * Registrar un pago con múltiples facturas (desde formulario)
     */
    public function registrarPago(array $datos, int $userId): array
    {
        try {
            return DB::transaction(function () use ($datos, $userId) {
                // Validar datos básicos
                if (empty($datos['facturas']) || !is_array($datos['facturas'])) {
                    throw new \Exception('Debe seleccionar al menos una factura para aplicar el pago');
                }

                $cliente = Cliente::findOrFail($datos['cliente_id']);
                $montoTotal = floatval($datos['monto']);
                $montoAsignado = 0;
                $pagosCreados = [];
                $facturasAfectadas = [];
                $pagoPrincipal = null;

                // Generar número base para los recibos
                $baseRecibo = $this->pagoRepository->siguienteNumeroRecibo();

                $exonerarMora        = (bool) ($datos['exonerar_mora'] ?? false);
                $porcentajeDescuento = floatval($datos['porcentaje_descuento'] ?? 0);
                $totalFacturas       = count($datos['facturas']);

                foreach ($datos['facturas'] as $index => $facturaData) {
                    $factura       = Factura::findOrFail($facturaData['factura_id']);
                    $moraFactura   = floatval($facturaData['mora'] ?? 0);

                    // 1. Exonerar mora si corresponde
                    $moraExoneradaFactura = 0;
                    if ($exonerarMora && $moraFactura > 0) {
                        $moraExoneradaFactura = $moraFactura;
                        $factura->mora            = 0;
                        $factura->total          -= $moraFactura;
                        $factura->saldo_pendiente -= $moraFactura;
                        $factura->save();
                    }

                    // 2. Aplicar descuento porcentual sobre lo que resta
                    $baseDesc = floatval($facturaData['monto']) - $moraExoneradaFactura;
                    $descuentoFactura = round($baseDesc * ($porcentajeDescuento / 100), 0);
                    if ($descuentoFactura > 0) {
                        $factura->refresh();
                        $factura->descuento       += $descuentoFactura;
                        $factura->total           -= $descuentoFactura;
                        $factura->saldo_pendiente -= $descuentoFactura;
                        $factura->save();
                    }

                    // 3. Calcular monto real a aplicar
                    $factura->refresh();
                    $montoAAplicar = min($factura->saldo_pendiente, floatval($facturaData['monto']) - $moraExoneradaFactura - $descuentoFactura);

                    if ($montoAAplicar <= 0) continue;

                    // Número de recibo correlativo
                    if (!$pagoPrincipal) {
                    $pagoPrincipal = Pago::create([
                        'empresa_id'          => $datos['empresa_id'],
                        'cliente_id'          => $datos['cliente_id'],
                        'factura_id'          => $factura->id,
                        'metodo_pago_id'      => $datos['metodo_pago_id'],
                        'cobrador_id'         => $datos['cobrador_id'] ?: null,
                        'monto_pagado'        => $montoTotal,
                        'mora_exonerada'      => $moraExoneradaFactura,
                        'descuento'           => $descuentoFactura,
                        'porcentaje_descuento'=> $porcentajeDescuento,
                        'fecha_pago'          => $datos['fecha_pago'],
                        'hora_pago'           => now()->format('H:i:s'),
                        'numero_recibo'       => $baseRecibo,
                        'observaciones'       => $datos['observaciones'],
                        'estado'              => 'confirmado',
                        'user_id'             => $userId,
                    ]);
                    $this->registrarIngresoFinanciero($pagoPrincipal);
                    $this->generarRecibo($pagoPrincipal);
                    $pagosCreados[] = $pagoPrincipal;
                    }

                    $factura->saldo_pendiente = max(0, $factura->saldo_pendiente - $montoAAplicar);
                    if ($factura->saldo_pendiente <= 0) {
                        $factura->estado = 'pagado';
                        $factura->fecha_pago = $datos['fecha_pago'];
                    } elseif ($factura->saldo_pendiente < $factura->total) {
                        $factura->estado = 'parcial';
                    }
                    $factura->save();
                    if (class_exists(\App\Models\PagoAsignacion::class)) {
                        $detallesPago = $datos['periodos_detalle'] ?? [];
                        if (!empty($detallesPago)) {
                            foreach ($detallesPago as $detallePago) {
                                \App\Models\PagoAsignacion::create([
                                    'pago_id' => $pagoPrincipal->id,
                                    'factura_id' => $factura->id,
                                    'periodo' => $detallePago['concepto'],
                                    'monto' => $detallePago['monto'],
                                ]);
                            }
                        } else {
                            \App\Models\PagoAsignacion::create([
                                'pago_id' => $pagoPrincipal->id,
                                'factura_id' => $factura->id,
                                'periodo' => $factura->periodo?->nombre ?? $factura->numero_factura,
                                'monto' => $montoAAplicar,
                            ]);
                        }
                    }
                    $facturasAfectadas[] = [
                        'factura_id'      => $factura->id,
                        'numero_factura'  => $factura->numero_factura,
                        'monto_aplicado'  => $montoAAplicar,
                        'mora_exonerada'  => $moraExoneradaFactura,
                        'descuento'       => $descuentoFactura,
                        'nuevo_estado'    => $factura->fresh()->estado,
                    ];

                    $montoAsignado += $montoAAplicar;
                }

                return [
                    'success' => true,
                    'message' => count($pagosCreados) === 1 ? 
                        'Pago registrado exitosamente' : 
                        'Se registraron ' . count($pagosCreados) . ' pagos exitosamente',
                    'pagos_creados' => $pagosCreados,
                    'facturas_afectadas' => $facturasAfectadas,
                    'monto_total' => $montoTotal,
                    'cliente' => $cliente->nombre_completo
                ];
            });
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => 'Error al registrar el pago: ' . $e->getMessage(),
                'error' => $e->getMessage()
            ];
        }
    }

    private function registrarIngresoFinanciero(Pago $pago): void
    {
        $pago->loadMissing(['cliente', 'factura.periodo']);
        $cliente = $pago->cliente?->nombre_completo ?? 'Cliente no disponible';
        $factura = $pago->factura?->numero_factura ?? 'Sin factura';
        $periodo = $pago->factura?->periodo?->nombre ?? 'Período no disponible';
        MovimientoFinanciero::firstOrCreate(
            ['pago_id' => $pago->id],
            [
                'empresa_id' => $pago->empresa_id,
                'user_id' => $pago->user_id,
                'metodo_pago_id' => $pago->metodo_pago_id,
                'tipo' => 'ingreso',
                'categoria' => 'Pago de cliente',
                'monto' => $pago->monto_pagado,
                'fecha' => $pago->fecha_pago,
                'referencia' => $pago->numero_recibo,
                'beneficiario' => $cliente,
                'descripcion' => "Cobro a {$cliente} | Factura {$factura} | Período {$periodo}" . ($pago->observaciones ? " | {$pago->observaciones}" : ''),
                'estado' => $pago->estado === 'confirmado' ? 'confirmado' : 'anulado',
            ]
        );
    }

    /**
     * Aplicar pago a factura específica
     */
    public function aplicarPagoAFactura(Pago $pago, Factura $factura): void
    {
        $montoAplicar = min($pago->monto_pagado, $factura->saldo_pendiente);
        
        $factura->saldo_pendiente -= $montoAplicar;
        
        if ($factura->saldo_pendiente <= 0) {
            $factura->estado = 'pagado';
            $factura->fecha_pago = $pago->fecha_pago;
            $factura->saldo_pendiente = 0;
        } elseif ($factura->saldo_pendiente < $factura->total) {
            $factura->estado = 'parcial';
        }
        
        $factura->save();
    }

    /**
     * Procesar pago múltiple (para varias facturas)
     */
    public function procesarPagoMultiple(Cliente $cliente, array $facturas, array $datosPago): array
    {
        return DB::transaction(function () use ($cliente, $facturas, $datosPago) {
            $montoTotal = $datosPago['monto_pagado'];
            $montoRestante = $montoTotal;
            $facturasAfectadas = [];
            $pagos = [];

            // Ordenar facturas por fecha de vencimiento (primero las más antiguas)
            usort($facturas, function($a, $b) {
                return strtotime($a['fecha_vencimiento']) - strtotime($b['fecha_vencimiento']);
            });

            foreach ($facturas as $facturaData) {
                if ($montoRestante <= 0) break;

                $factura = Factura::findOrFail($facturaData['id']);
                $montoAAplicar = min($montoRestante, $factura->saldo_pendiente);

                if ($montoAAplicar > 0) {
                    // Crear pago específico para esta factura
                    $datosPagoEspecifico = array_merge($datosPago, [
                        'cliente_id' => $cliente->id,
                        'factura_id' => $factura->id,
                        'monto_pagado' => $montoAAplicar,
                        'numero_recibo' => $this->pagoRepository->siguienteNumeroRecibo()
                    ]);

                    $pago = $this->registrar($datosPagoEspecifico);
                    $pagos[] = $pago;

                    $facturasAfectadas[] = [
                        'factura_id' => $factura->id,
                        'monto_aplicado' => $montoAAplicar,
                        'nuevo_estado' => $factura->fresh()->estado
                    ];

                    $montoRestante -= $montoAAplicar;
                }
            }

            return [
                'pagos_creados' => $pagos,
                'facturas_afectadas' => $facturasAfectadas,
                'monto_aplicado' => $montoTotal - $montoRestante,
                'monto_sobrante' => $montoRestante
            ];
        });
    }

    /**
     * Anular un pago
     */
    public function anular(Pago $pago, string $motivo): Pago
    {
        return DB::transaction(function () use ($pago, $motivo) {
            // Verificar que el pago se pueda anular
            if ($pago->estado === 'anulado') {
                throw new \Exception('El pago ya está anulado');
            }

            // Revertir todas las facturas asociadas al pago consolidado.
            $asignaciones = $pago->asignaciones()->get();
            if ($asignaciones->isNotEmpty()) {
                foreach ($asignaciones as $asignacion) {
                    $factura = $asignacion->factura;
                    if (!$factura) continue;
                    $factura->saldo_pendiente = min($factura->total, $factura->saldo_pendiente + $asignacion->monto);
                    if ($factura->saldo_pendiente >= $factura->total) {
                        $factura->estado = $factura->estaVencida() ? 'vencido' : 'pendiente';
                        $factura->fecha_pago = null;
                    } else {
                        $factura->estado = 'parcial';
                    }
                    $factura->save();
                }
            } elseif ($pago->factura) {
                $pago->factura->saldo_pendiente += $pago->monto_pagado;
                
                if ($pago->factura->saldo_pendiente >= $pago->factura->total) {
                    $pago->factura->estado = $pago->factura->estaVencida() ? 'vencido' : 'pendiente';
                    $pago->factura->fecha_pago = null;
                } elseif ($pago->factura->saldo_pendiente > 0) {
                    $pago->factura->estado = 'parcial';
                }
                
                $pago->factura->save();
            }

            // Anular el pago
            $pago->estado = 'anulado';
            $pago->observaciones = $motivo;
            $pago->save();
            $pago->movimientoFinanciero?->update(['estado' => 'anulado']);

            return $pago;
        });
    }

    /**
     * Generar recibo para el pago
     */
    public function generarRecibo(Pago $pago): Recibo
    {
        $cliente = $pago->cliente;
        $empresa = $cliente->empresa;

        return Recibo::create([
            'pago_id'          => $pago->id,
            'numero_recibo'    => $pago->numero_recibo,
            'cliente_nombre'   => $cliente->nombre_completo,
            'cliente_cedula'   => $cliente->cedula,
            'cliente_direccion'=> $cliente->direccion,
            'monto_pagado'     => $pago->monto_pagado,
            'fecha_pago'       => $pago->fecha_pago,
            'periodo_pagado'   => $pago->factura ? ($pago->factura->periodo->nombre ?? 'Pago general') : 'Pago general',
            'metodo_pago'      => $pago->metodoPago->nombre,
            'referencia'       => $pago->referencia,
            'observaciones'    => $pago->observaciones,
            'datos_empresa'    => [
                'nombre'    => $empresa->nombre,
                'direccion' => $empresa->direccion,
                'telefono'  => $empresa->telefono,
                'email'     => $empresa->email,
                'logo'      => $empresa->logo,
                'ciudad'    => $empresa->ciudad,
                'pais'      => $empresa->pais ?? 'Paraguay',
            ],
            'datos_descuento'  => [
                'mora_exonerada'      => $pago->mora_exonerada ?? 0,
                'descuento'           => $pago->descuento ?? 0,
                'porcentaje_descuento'=> $pago->porcentaje_descuento ?? 0,
                'subtotal_original'   => $pago->monto_pagado + ($pago->mora_exonerada ?? 0) + ($pago->descuento ?? 0),
            ],
        ]);
    }

    /**
     * Obtener estadísticas de cobranza
     */
    public function estadisticasCobranza(): array
    {
        return $this->pagoRepository->estadisticasCobranza();
    }

    /**
     * Resumen de cobranza por período
     */
    public function resumenCobranza(\DateTime $fechaInicio, \DateTime $fechaFin): array
    {
        $fechaInicio = \Carbon\Carbon::instance($fechaInicio);
        $fechaFin = \Carbon\Carbon::instance($fechaFin);
        
        $pagos = $this->pagoRepository->porRangoFechas($fechaInicio, $fechaFin);
        $resumenPorMetodo = $this->pagoRepository->resumenPorMetodo($fechaInicio, $fechaFin);

        return [
            'periodo' => [
                'fecha_inicio' => $fechaInicio->format('Y-m-d'),
                'fecha_fin' => $fechaFin->format('Y-m-d')
            ],
            'resumen_general' => [
                'cantidad_pagos' => $pagos->count(),
                'monto_total' => $pagos->sum('monto_pagado'),
                'clientes_unicos' => $pagos->unique('cliente_id')->count(),
                'promedio_pago' => $pagos->count() > 0 ? $pagos->avg('monto_pagado') : 0
            ],
            'por_metodo_pago' => $resumenPorMetodo,
            'por_dia' => $this->agruparPagosPorDia($pagos),
        ];
    }

    /**
     * Cobranza por cobrador en un período
     */
    public function cobranzaPorCobrador(int $cobradorId, \DateTime $fechaInicio, \DateTime $fechaFin): array
    {
        $fechaInicio = \Carbon\Carbon::instance($fechaInicio);
        $fechaFin = \Carbon\Carbon::instance($fechaFin);
        
        return $this->pagoRepository->porCobradorEnPeriodo($cobradorId, $fechaInicio, $fechaFin);
    }

    /**
     * Agrupar pagos por día
     */
    private function agruparPagosPorDia($pagos): array
    {
        return $pagos->groupBy(function ($pago) {
            return $pago->fecha_pago;
        })->map(function ($pagosPorDia) {
            return [
                'cantidad' => $pagosPorDia->count(),
                'monto_total' => $pagosPorDia->sum('monto_pagado')
            ];
        })->toArray();
    }
}
