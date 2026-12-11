<?php

namespace Database\Seeders;

use App\Support\Sessions\SessionSheet;
use Illuminate\Database\Seeder;

/**
 * Club sessions from the client's sheet "Sessions Ready to publish, 11 Dec 2026", kept at
 * database/seeders/data/club-sessions.csv. It goes through the same import as the Sessions page
 * in the admin, so its rules apply: clubs and venues are found by their IDs (C0011, V0062), a
 * session already here (same Session ID) is updated, and nothing is added twice.
 *
 * The clubs and venues must be imported first. Not part of DatabaseSeeder. Run it on purpose:
 *   php artisan db:seed --class=ClubSessionsSeeder
 * To try another file in the same columns:
 *   SESSIONS_CSV=/path/to/sessions.csv php artisan db:seed --class=ClubSessionsSeeder
 */
class ClubSessionsSeeder extends Seeder
{
    public function run(SessionSheet $sheet): void
    {
        $path = env('SESSIONS_CSV') ?: database_path('seeders/data/club-sessions.csv');
        $result = $sheet->import($path, strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'xlsx' ? 'xlsx' : 'csv');

        $this->command?->info("Sessions from {$path}: {$result['created']} added, {$result['updated']} updated.");
        foreach (['duplicates' => 'Skipped as duplicates', 'skipped' => 'Not ready to publish', 'errors' => 'Not imported', 'notes' => 'Notes'] as $list => $heading) {
            if ($result[$list]) {
                $this->command?->warn($heading.':');
                foreach ($result[$list] as $line) {
                    $this->command?->line('  '.$line);
                }
            }
        }
    }
}
