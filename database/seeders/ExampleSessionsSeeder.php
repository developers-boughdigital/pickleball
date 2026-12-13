<?php

namespace Database\Seeders;

use App\Models\Club;
use App\Models\ClubSession;
use App\Models\Venue;
use Illuminate\Database\Seeder;

/**
 * TEST DATA: a week of example sessions so a venue page shows its timetable, prices, levels and
 * "Join a club session" the way a real one will. They're the six added by hand on 27 Nov 2026 to
 * preview the design at /explore/venues/kariong-tennis-courts.
 *
 * - These are NOT Coasties' real times or prices. Each one says so in its notes, and has a ref
 *   starting EX- so it's easy to find in Sessions in the admin and delete before launch.
 * - The club and venue are found by their sheet IDs (C0029, V0108), then by slug. If either is
 *   missing the seeder says so and adds nothing. The club is linked to the venue if it isn't yet,
 *   as the venue page only shows sessions of its own clubs.
 * - Running it again updates the same six. Sessions already there from before (same club, venue,
 *   day and start time, no ref) are taken over rather than doubled.
 *
 * Not part of DatabaseSeeder. Run it on purpose, here or from Database in the admin:
 *   php artisan db:seed --class=ExampleSessionsSeeder
 */
class ExampleSessionsSeeder extends Seeder
{
    /** Staff only (admin session page). The public notes stay empty so players never see it. */
    private const STAFF_NOTE = 'Preview timetable, not Coasties’ real one: replace or delete';

    /** [club ID, club slug, venue ID, venue slug] */
    private const PLACE = ['C0029', 'coasties-pickleball-club', 'V0108', 'kariong-tennis-courts'];

    /** [ref, weekday (1 = Monday), starts, ends, name, levels, casual $, member $, places] */
    private const SESSIONS = [
        ['EX-0001', 1, '09:00', '11:00', 'Social play', null, 13, 8, 16],
        ['EX-0002', 2, '09:00', '11:00', 'Drills', ['intermediate', 'advanced'], 13, 8, 16],
        ['EX-0003', 3, '09:00', '11:00', 'Social play', null, 13, 8, 16],
        ['EX-0004', 3, '17:30', '19:30', 'Evening social', null, 13, 8, 16],
        ['EX-0005', 5, '09:00', '11:00', 'Social play', null, 13, 8, 16],
        ['EX-0006', 6, '08:00', '10:00', 'Come and try', ['new', 'beginner'], 10, null, 12],
    ];

    public function run(): void
    {
        [$clubRef, $clubSlug, $venueRef, $venueSlug] = self::PLACE;
        $club = Club::where('ref', $clubRef)->first() ?? Club::where('slug', $clubSlug)->first();
        $venue = Venue::where('ref', $venueRef)->first() ?? Venue::where('slug', $venueSlug)->first();

        if (! $club || ! $venue) {
            $this->command?->error('Preview sessions not added: '.(! $club ? "club {$clubRef} ({$clubSlug})" : "venue {$venueRef} ({$venueSlug})").' isn’t in the database. Import the clubs and venues first.');

            return;
        }

        $venue->clubs()->syncWithoutDetaching([$club->id]);

        foreach (self::SESSIONS as [$ref, $weekday, $starts, $ends, $name, $levels, $casual, $member, $places]) {
            $session = ClubSession::where('ref', $ref)->first()
                ?? ClubSession::whereNull('ref')->where('club_id', $club->id)->where('venue_id', $venue->id)
                    ->where('weekday', $weekday)->whereTime('starts_at', $starts.':00')->first()
                ?? new ClubSession;

            $session->fill([
                'ref' => $ref,
                'club_id' => $club->id,
                'venue_id' => $venue->id,
                'weekday' => $weekday,
                'starts_at' => $starts,
                'ends_at' => $ends,
                'name' => $name,
                'setting' => 'outdoor',
                'levels' => $levels,
                'casual_cents' => $casual * 100,
                'member_cents' => $member === null ? null : $member * 100,
                'capacity' => $places,
                'members_only' => false,
                'frequency' => 'weekly',
                'notes' => null,
                'checked_by' => self::STAFF_NOTE,
                'is_active' => true,
            ])->save();
        }

        $this->command?->info(count(self::SESSIONS)." preview sessions for {$club->name} are on /explore/venues/{$venue->slug}. Replace them with the club’s real times, or delete the EX- sessions, before launch.");
    }
}
