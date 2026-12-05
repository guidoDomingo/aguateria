<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('SUPER_ADMIN_EMAIL');
        $password = env('SUPER_ADMIN_PASSWORD');

        if (!$email || !$password) {
            throw new RuntimeException('Definí SUPER_ADMIN_EMAIL y SUPER_ADMIN_PASSWORD antes de ejecutar el seeder.');
        }

        $user = User::firstOrNew(['email' => $email]);
        $user->name = env('SUPER_ADMIN_NAME', 'Super');
        $user->apellido = env('SUPER_ADMIN_LASTNAME', 'Administrador');
        $user->tipo_usuario = 'super_admin';
        $user->estado = 'activo';
        $user->empresa_id = null;
        $user->email_verified_at ??= now();

        if (!$user->exists) {
            $user->password = Hash::make($password);
        }

        $user->save();

        $this->command->info("Super administrador configurado: {$email}");
    }
}
