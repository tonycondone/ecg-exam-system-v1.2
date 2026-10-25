<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Directorate;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seeds a minimal dev environment: one Superadmin (IT) account (its email
     * keeps the old it-admin name so existing local databases match) and a couple
     * of directorates so the rest of the taxonomy (job roles and
     * their subjects) can be created through the API/UI afterwards.
     */
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            $this->command?->warn('Skipping demo accounts and organisation data outside local/testing.');

            return;
        }

        $itAdmin = User::firstOrCreate(
            ['email' => 'it-admin@ecg-exam.local'],
            [
                'name' => 'IT Administrator',
                'password' => 'password',
                'role' => UserRole::Superadmin,
                'directorate_id' => null,
                'status' => 'active',
            ],
        );

        // The well-known seed password must be replaced on first login.
        if ($itAdmin->wasRecentlyCreated) {
            $itAdmin->forceFill(['must_change_password' => true])->save();
        }

        $this->command?->info("Seeded local Superadmin (IT): {$itAdmin->email} (must change password on first login)");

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
