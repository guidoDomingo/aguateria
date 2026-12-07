<div class="max-w-3xl mx-auto space-y-6">
    <div>
        <h1 class="text-xl font-bold text-gray-900">Limpieza de datos</h1>
        <p class="text-sm text-gray-500 mt-1">Prepara una empresa para producción eliminando sus datos de prueba.</p>
    </div>

    <div class="bg-red-50 border border-red-200 rounded-xl p-5 text-sm text-red-800">
        <div class="flex gap-3">
            <i class="fas fa-triangle-exclamation mt-0.5"></i>
            <div>
                <p class="font-semibold">Acción irreversible</p>
                <p class="mt-1">Se eliminarán únicamente facturas, pagos, recibos, períodos, gastos/movimientos financieros, cortes y reconexiones. Se conservarán clientes, empresa, tarifas, barrios, zonas, cobradores, métodos de pago, usuarios, configuraciones y suscripción.</p>
            </div>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow-sm border p-6 space-y-5">
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Empresa</label>
            <select wire:model.live="empresaId" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">— Seleccionar empresa —</option>
                @foreach($empresas as $empresa)
                    <option value="{{ $empresa->id }}">{{ $empresa->nombre }}{{ $empresa->codigo ? ' ('.$empresa->codigo.')' : '' }}</option>
                @endforeach
            </select>
            @error('empresaId') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
        </div>

        @if($empresaId)
            @php($empresaSeleccionada = $empresas->firstWhere('id', $empresaId))
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Escribí exactamente: <strong>{{ $empresaSeleccionada?->nombre }}</strong></label>
                <input wire:model="confirmacion" type="text" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" autocomplete="off">
                @error('confirmacion') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
            </div>
            <button wire:click="limpiar" wire:confirm="Esta acción eliminará definitivamente todos los datos de la empresa. ¿Continuar?" wire:loading.attr="disabled" type="button" class="px-5 py-2 bg-red-600 text-white text-sm font-medium rounded-lg hover:bg-red-700 disabled:opacity-50">
                <span wire:loading.remove wire:target="limpiar"><i class="fas fa-trash mr-1.5"></i> Limpiar datos</span>
                <span wire:loading wire:target="limpiar"><i class="fas fa-spinner fa-spin mr-1.5"></i> Procesando...</span>
            </button>
        @endif

        @if($completado)
            <div class="p-3 bg-green-50 border border-green-200 rounded-lg text-sm text-green-700"><i class="fas fa-check-circle mr-1"></i>{{ $mensaje }}</div>
        @endif
        @error('limpieza') <div class="p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700">{{ $message }}</div> @enderror
    </div>
</div>
