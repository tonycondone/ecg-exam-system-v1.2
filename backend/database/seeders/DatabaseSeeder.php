<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Directorate;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seeds a minimal dev environment: one it-admin account and a couple
     * of directorates so the rest of the taxonomy (job roles, training
     * programs, subjects...) can be created through the API/UI afterwards.
     */
    public function run(): void
    {
        $itAdmin = User::firstOrCreate(
            ['email' => 'it-admin@ecg-exam.local'],
            [
                'name' => 'IT Administrator',
                'password' => Hash::make('password'),
                'role' => UserRole::ItAdmin,
                'directorate_id' => null,
                'status' => 'active',
            ],
        );

        $this->command?->info("Seeded it-admin user: {$itAdmin->email} / password: password");

        $transmission = Directorate::firstOrCreate(
            ['name' => 'Transmission Directorate'],
            [
                'description' => 'Responsible for high-voltage transmission network operations.',
                'status' => 'active',
            ],
        );

        $distribution = Directorate::firstOrCreate(
            ['name' => 'Distribution Directorate'],
            [
                'description' => 'Responsible for medium/low-voltage distribution network operations.',
                'status' => 'active',
            ],
        );

        $this->command?->info("Seeded directorates: {$transmission->name}, {$distribution->name}");
    }
}
