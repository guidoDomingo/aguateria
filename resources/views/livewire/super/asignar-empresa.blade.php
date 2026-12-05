<div class="max-w-2xl mx-auto space-y-6">
    <div>
        <h1 class="text-xl font-bold text-gray-900">Asignar usuario a empresa</h1>
        <p class="text-sm text-gray-500 mt-1">Disponible únicamente para superadministradores.</p>
    </div>
    <div class="bg-white rounded-xl shadow-sm border p-6 space-y-5">
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Usuario</label>
            <select wire:model.live="usuarioId" wire:change="cargarEmpresa" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">— Seleccionar usuario —</option>
                @foreach($usuarios as $usuario)
                    <option value="{{ $usuario->id }}">{{ $usuario->name }} {{ $usuario->apellido }} — {{ $usuario->email }}</option>
                @endforeach
            </select>
            @error('usuarioId')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Empresa</label>
            <select wire:model="empresaId" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                <option value="">— Seleccionar empresa —</option>
                @foreach($empresas as $empresa)
                    <option value="{{ $empresa->id }}">{{ $empresa->nombre }}{{ $empresa->codigo ? ' ('.$empresa->codigo.')' : '' }}</option>
                @endforeach
            </select>
            @error('empresaId')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        </div>
        <button wire:click="asignar" type="button" class="px-5 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700">Asignar empresa</button>
        @if($mensaje)<div class="p-3 bg-green-50 border border-green-200 rounded-lg text-sm text-green-700">{{ $mensaje }}</div>@endif
    </div>
</div>
