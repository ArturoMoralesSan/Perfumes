<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $matriz = Branch::query()->where('slug', 'matriz')->first();

        // SuperAdmin: ve todas las sucursales y aprueba cancelaciones / traspasos.
        User::updateOrCreate(
            ['email' => 'ramon.morales41@gmail.com'],
            [
                'name' => 'Super Administrador',
                'username' => 'ramon.morales',
                'password' => Hash::make('12345678'),
                'branch_id' => null,
                'is_active' => true,
            ]
        )->syncRoles(['SuperAdmin']);

        // Usuarios de ejemplo para la Matriz (cambiar contraseñas en producción).
        User::updateOrCreate(
            ['username' => 'encargado'],
            [
                'name' => 'Encargado Matriz',
                'email' => 'encargado@perfumes.test',
                'password' => Hash::make('Encargado123'),
                'branch_id' => $matriz?->id,
                'is_active' => true,
            ]
        )->syncRoles(['encargado']);

        User::updateOrCreate(
            ['username' => 'vendedor'],
            [
                'name' => 'Vendedor Matriz',
                'email' => 'vendedor@perfumes.test',
                'password' => Hash::make('Vendedor123'),
                'branch_id' => $matriz?->id,
                'is_active' => true,
            ]
        )->syncRoles(['vendedor']);
    }
}
