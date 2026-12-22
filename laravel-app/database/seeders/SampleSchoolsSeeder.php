<?php

namespace Database\Seeders;

use App\Models\School;
use Illuminate\Database\Seeder;

/**
 * SYNTHETIC sample schools for development/testing only.
 * This is NOT an official list. Populate the real master list via
 * Admin Portal → Schools → Import CSV (see database/samples/schools_sample.csv).
 */
class SampleSchoolsSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([['SAMPLE SCHOOL ALPHA', 'SBP'], ['SAMPLE SCHOOL BRAVO', 'MRSM'], ['SAMPLE SCHOOL CHARLIE', 'SMK'], ['SAMPLE SCHOOL DELTA', 'OTHER']] as [$n, $c]) {
            School::firstOrCreate(['name_normalized' => School::normalizeName($n)], ['name' => $n, 'category' => $c, 'is_active' => true]);
        }
    }
}
