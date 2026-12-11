<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\ClubSession;
use App\Models\Venue;
use Database\Seeders\ExampleSessionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleSessionsSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_gives_the_venue_page_a_week_of_sessions_and_can_run_twice(): void
    {
        $live = ['record_status' => 'checked', 'status' => 'published'];
        $venue = Venue::create(['ref' => 'V0108', 'name' => 'Kariong Tennis Courts', 'slug' => 'kariong-tennis-courts', 'suburb' => 'Kariong', 'state' => 'NSW', 'indoor_outdoor' => 'outdoor', ...$live]);
        $club = Club::create(['ref' => 'C0029', 'name' => 'Coasties Pickleball Club', 'state' => 'NSW', ...$live]);
        // One added by hand before the seeder existed: taken over, not doubled.
        ClubSession::create(['club_id' => $club->id, 'venue_id' => $venue->id, 'weekday' => 1, 'starts_at' => '09:00', 'ends_at' => '11:00', 'is_active' => true]);

        $this->seed(ExampleSessionsSeeder::class);
        $this->seed(ExampleSessionsSeeder::class);

        $this->assertSame(6, ClubSession::count());
        $this->assertSame(6, ClubSession::where('ref', 'like', 'EX-%')->count());
        // The page only shows sessions of the venue's own clubs, so the seeder links them.
        $this->assertTrue($venue->clubs()->whereKey($club->id)->exists());

        $this->get('/explore/venues/kariong-tennis-courts')->assertOk()
            ->assertSee('6 sessions a week')->assertSee('$13 a session')->assertSee('Come and try')->assertSee('Evening social');
    }

    public function test_it_adds_nothing_without_the_club_and_venue(): void
    {
        $this->seed(ExampleSessionsSeeder::class);

        $this->assertSame(0, ClubSession::count());
    }
}
