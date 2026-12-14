<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Crée le compte utilisateur par défaut (sans inscription publique).
     */
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => 'admin@resitfacturation.com'],
            [
                'name' => 'Administrateur ResitFacturation',
                'password' => Hash::make('password'),
            ]
        );
    }
}
