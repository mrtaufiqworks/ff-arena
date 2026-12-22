<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Production-safe seed: roles, permissions and tournament configuration only. No personal data. */
    public function run(): void
    {
        $this->call([RolesAndPermissionsSeeder::class, TournamentSeeder::class]);
    }
}
