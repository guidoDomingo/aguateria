<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\PeriodoFacturacionService;
use App\Services\FacturacionService;
use App\Models\Empresa;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class FacturacionAutomatica extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'aguateria:facturacion-automatica
                            {--empresa= : ID de empresa específica (opcional)}
                            {--mes= : Mes a facturar (formato: YYYY-MM)}
                            {--force : Forzar ejecución ignorando día y hora configurados}
                            {--dry-run : Simulación sin procesar}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Procesa la facturación automática mensual para todas las empresas o una específica';

    protected $periodoService;
    protected $facturacionService;

    /**
     * Create a new command instance.
     */
    public function __construct(PeriodoFacturacionService $periodoService, FacturacionService $facturacionService)
    {
        parent::__construct();
        $this->periodoService = $periodoService;
        $this->facturacionService = $facturacionService;
    }

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('=== FACTURACIÓN AUTOMÁTICA AGUATERÍA SaaS ===');
        $this->info('Iniciando proceso: ' . now()->format('Y-m-d H:i:s'));
        
        $empresaId = $this->option('empresa');
        $mes = $this->option('mes');
        $dryRun = $this->option('dry-run');
        $force = $this->option('force');

        if ($force) {
            $this->warn('MODO FORZADO - Se ignora la verificación de día y hora');
        }
        
        if ($dryRun) {
            $this->warn('MODO SIMULACIÓN - No se procesarán las transacciones');
        }
        
        // La facturación se ejecuta durante el mes de vencimiento, por lo que
        // sin un período explícito siempre debe generar el mes anterior.
        // Ejemplo: ejecución en diciembre => período noviembre, vence en diciembre.
        if ($mes) {
            $fechaProceso = Carbon::createFromFormat('Y-m', $mes);
        } else {
            $fechaProceso = now()->subMonth();
        }
        
        $año = $fechaProceso->year;
        $mesNumero = $fechaProceso->month;
        
        $this->info("Procesando período: {$fechaProceso->format('F Y')} ({$año}-{$mesNumero})");
        
        // Obtener empresas a procesar
        if ($empresaId) {
            $empresas = Empresa::where('id', $empresaId)->get();
            if ($empresas->isEmpty()) {
                $this->error("Empresa con ID {$empresaId} no encontrada");
                return 1;
            }
        } else {
            $empresas = Empresa::whereIn('estado', ['activa', 'trial'])->get();
        }
        
        $this->info("Empresas a procesar: {$empresas->count()}");
        $this->line('');
        
        $resumenGlobal = [
            'empresas_procesadas' => 0,
            'empresas_con_errores' => 0,
            'total_facturas' => 0,
            'monto_total' => 0,
            'errores' => []
        ];
        
        // Procesar cada empresa
        foreach ($empresas as $empresa) {
            // Verificar si hoy es el día Y hora de facturación configurados (solo si no se especificó --mes ni --force)
            if (!$mes && !$force) {
                $configuraciones = $empresa->configuraciones ?? [];
                $diaFacturacion  = (int) ($configuraciones['dia_facturacion'] ?? 1);
                $horaFacturacion = $configuraciones['hora_facturacion'] ?? '00:05';
                [$horaConfig, $minutoConfig] = explode(':', $horaFacturacion);

                $ahora = now();
                $hoy   = $ahora->day;

                if ($hoy !== $diaFacturacion) {
                    $this->line("⏭  {$empresa->nombre}: No es el día de facturación (día {$diaFacturacion}, hoy es {$hoy})");
                    continue;
                }

                $horaAhora   = $ahora->format('H');
                $minutoAhora = $ahora->format('i');

                if ($horaAhora !== str_pad($horaConfig, 2, '0', STR_PAD_LEFT) ||
                    $minutoAhora !== str_pad($minutoConfig, 2, '0', STR_PAD_LEFT)) {
                    $this->line("⏭  {$empresa->nombre}: No es la hora de facturación ({$horaFacturacion}, ahora es {$horaAhora}:{$minutoAhora})");
                    continue;
                }
            }

            $this->info("📊 Procesando: {$empresa->nombre}");

            try {
                $resultado = $this->procesarEmpresa($empresa, $año, $mesNumero, $dryRun);
                
                if ($resultado['success']) {
                    $resumenGlobal['empresas_procesadas']++;
                    $resumenGlobal['total_facturas'] += $resultado['facturas_generadas'];
                    $resumenGlobal['monto_total'] += $resultado['monto_total'];
                    
                    $this->info("   ✅ Facturas generadas: {$resultado['facturas_generadas']}");
                    $this->info("   💰 Monto total: " . number_format($resultado['monto_total'], 0, ',', '.') . ' Gs.');
                    
                    if (!empty($resultado['errores'])) {
                        $this->warn("   ⚠️  Errores individuales: " . count($resultado['errores']));
                    }
                } else {
                    $resumenGlobal['empresas_con_errores']++;
                    $resumenGlobal['errores'][] = "{$empresa->nombre}: {$resultado['message']}";
                    $this->error("   ❌ Error: {$resultado['message']}");
                }
                
            } catch (\Exception $e) {
                $resumenGlobal['empresas_con_errores']++;
                $resumenGlobal['errores'][] = "{$empresa->nombre}: {$e->getMessage()}";
                $this->error("   ❌ Excepción: {$e->getMessage()}");
                
                Log::error('Error en facturación automática', [
                    'empresa_id' => $empresa->id,
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString()
                ]);
            }
            
            $this->line('');
        }
        
        // Mostrar resumen final
        $this->info('=== RESUMEN FINAL ===');
        $this->table([
            'Métrica', 'Valor'
        ], [
            ['Empresas procesadas exitosamente', $resumenGlobal['empresas_procesadas']],
            ['Empresas con errores', $resumenGlobal['empresas_con_errores']],
            ['Total facturas generadas', number_format($resumenGlobal['total_facturas'])],
            ['Monto total facturado', number_format($resumenGlobal['monto_total'], 0, ',', '.') . ' Gs.'],
        ]);
        
        if (!empty($resumenGlobal['errores'])) {
            $this->warn('Errores encontrados:');
            foreach ($resumenGlobal['errores'] as $error) {
                $this->line("- {$error}");
            }
        }
        
        // Log del proceso
        Log::info('Facturación automática finalizada', [
            'periodo' => "{$año}-{$mesNumero}",
            'empresas_procesadas' => $resumenGlobal['empresas_procesadas'],
            'total_facturas' => $resumenGlobal['total_facturas'],
            'monto_total' => $resumenGlobal['monto_total'],
            'dry_run' => $dryRun
        ]);
        
        return 0;
    }
    
    /**
     * Procesar facturación para una empresa
     */
    private function procesarEmpresa(Empresa $empresa, int $año, int $mes, bool $dryRun): array
    {
        if ($dryRun) {
            // En modo simulación, solo mostrar lo que se haría
            return [
                'success' => true,
                'message' => 'Simulación exitosa',
                'facturas_generadas' => rand(50, 200), // Simulado
                'monto_total' => rand(5000000, 20000000), // Simulado
                'errores' => []
            ];
        }
        
        // Crear período si no existe
        $resultadoFacturacion = $this->facturacionService->generarFacturasMensuales($año, $mes, $empresa->id);
        
        /* if (!$resultadoPeriodo['success']) {
            // Si ya existe, buscar el período
            $periodo = \App\Models\PeriodoFacturacion::where('empresa_id', $empresa->id)
                ->where('año', $año)
                ->where('mes', $mes)
                ->first();
                
            if (!$periodo) {
                return [
                    'success' => false,
                    'message' => $resultadoPeriodo['message']
                ];
            }
        } else {
            $periodo = $resultadoPeriodo['periodo'];
        }
        
        // Procesar facturación masiva
        $resultadoFacturacion = $this->periodoService->procesarFacturacionMasiva($periodo->id); */
        
        return [
            'success' => $resultadoFacturacion['success'],
            'message' => $resultadoFacturacion['message'],
            'facturas_generadas' => $resultadoFacturacion['facturas_generadas'] ?? 0,
            'monto_total' => $resultadoFacturacion['monto_total'] ?? 0,
            'errores' => $resultadoFacturacion['errores'] ?? []
        ];
    }
}
