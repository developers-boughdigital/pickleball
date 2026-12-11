<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\ClubSession;
use App\Models\Role;
use App\Models\User;
use App\Models\Venue;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** A club's weekly sessions: added in admin, shown on the venue page. */
class ClubSessionTest extends TestCase
{
    use RefreshDatabase;

    private Venue $venue;

    private Club $club;

    protected function setUp(): void
    {
        parent::setUp();

        $live = ['record_status' => 'checked', 'status' => 'published'];
        $this->venue = Venue::create(['name' => 'Narrandjeri Stadium', 'street_address' => '281 Darebin Road', 'suburb' => 'Thornbury', 'state' => 'VIC', 'postcode' => '3071', 'indoor_outdoor' => 'both', ...$live]);
        $this->club = Club::create(['name' => 'Darebin Pickleball Club', 'state' => 'VIC', 'casual_fee_cents' => 1300, 'booking_url' => 'https://opensports.example/darebin', ...$live]);
        $this->club->venues()->attach($this->venue, ['is_primary' => true]);
    }

    private function admin(): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        return User::factory()->create()->assignRole(Role::SUPER_ADMIN);
    }

    private function weekly(array $data = []): ClubSession
    {
        return $this->club->sessions()->create(['venue_id' => $this->venue->id, 'weekday' => 1, 'starts_at' => '10:00', 'ends_at' => '12:00', 'setting' => 'indoor', ...$data]);
    }

    public function test_admins_add_change_and_delete_sessions(): void
    {
        $this->actingAs($this->admin());
        $club = "/admin/clubs/{$this->club->slug}";

        $this->post("{$club}/sessions", [
            'venue_id' => $this->venue->id, 'weekday' => 3, 'starts_at' => '19:00', 'ends_at' => '21:00', 'name' => 'Social play',
            'setting' => 'outdoor', 'levels' => ['intermediate', 'advanced'], 'casual' => '13', 'member' => '8.50', 'capacity' => 16, 'is_active' => '1',
        ])->assertRedirect(route('admin.clubs.show', $this->club).'#sessions');

        $session = ClubSession::sole();
        $this->assertSame([3, 1300, 850, ['intermediate', 'advanced'], 'Intermediate and Advanced'], [$session->weekday, $session->casual_cents, $session->member_cents, $session->levels, $session->levelLabel()]);
        $this->get($club)->assertSee('Wednesday, 7pm to 9pm')->assertSee('Social play');

        // All five levels ticked is stored as "all levels".
        $this->put("{$club}/sessions/{$session->id}", [
            'venue_id' => $this->venue->id, 'weekday' => 3, 'starts_at' => '18:30', 'ends_at' => '21:00', 'levels' => array_keys(Club::LEVELS), 'is_active' => '0',
        ])->assertRedirect();
        $session->refresh();
        $this->assertSame([null, 'All levels', '6:30pm to 9pm', false], [$session->levels, $session->levelLabel(), $session->timeRange(), $session->is_active]);

        $this->delete("{$club}/sessions/{$session->id}")->assertRedirect();
        $this->assertSame(0, ClubSession::count());
    }

    public function test_a_session_must_be_at_one_of_the_clubs_venues_and_end_after_it_starts(): void
    {
        $this->actingAs($this->admin());
        $elsewhere = Venue::create(['name' => 'Somewhere Else', 'state' => 'VIC']);

        $this->post("/admin/clubs/{$this->club->slug}/sessions", ['venue_id' => $elsewhere->id, 'weekday' => 1, 'starts_at' => '12:00', 'ends_at' => '10:00'])
            ->assertSessionHasErrors(['venue_id', 'ends_at']);
        $this->assertSame(0, ClubSession::count());

        $this->actingAs(User::factory()->create());
        $this->post("/admin/clubs/{$this->club->slug}/sessions", ['venue_id' => $this->venue->id, 'weekday' => 1, 'starts_at' => '10:00', 'ends_at' => '12:00'])->assertForbidden();
    }

    public function test_the_next_two_weeks_come_from_the_weekly_sessions_in_the_venues_time(): void
    {
        $monday = $this->weekly(['weekday' => 1, 'starts_at' => '10:00', 'ends_at' => '12:00']);
        $this->weekly(['weekday' => 3, 'starts_at' => '19:00', 'ends_at' => '21:00']);

        // Monday 30 November 2026, 1pm in Melbourne: today's 10am has finished.
        $now = CarbonImmutable::create(2026, 11, 30, 13, 0, 0, 'Australia/Melbourne');
        $rows = ClubSession::occurrences($this->club->sessions()->get(), $now);

        $this->assertCount(4, $rows);
        $this->assertTrue($rows[0]->past);
        $this->assertSame(['2026-11-30 past', '2026-12-02', '2026-12-07', '2026-12-09'], $rows->map(fn ($row) => $row->date->toDateString().($row->past ? ' past' : ''))->all());
        $this->assertTrue($rows[2]->session->is($monday));
    }

    public function test_the_venue_page_shows_the_next_session_and_the_week(): void
    {
        // Sunday 29 November 2026, 9pm in Melbourne (10am UTC).
        Carbon::setTestNow(Carbon::create(2026, 11, 29, 10, 0, 0, 'UTC'));
        $this->weekly(['weekday' => 1, 'name' => 'Social play', 'casual_cents' => 1300, 'member_cents' => 800, 'dupr_min' => 2.0, 'dupr_max' => 4.24, 'capacity' => 8]);
        $this->weekly(['weekday' => 2, 'levels' => ['intermediate', 'advanced']]);
        $this->weekly(['weekday' => 3, 'starts_at' => '19:00', 'ends_at' => '21:00', 'setting' => 'outdoor']);
        $this->weekly(['weekday' => 5, 'is_active' => false]); // on a break

        $this->get("/explore/venues/{$this->venue->slug}")->assertOk()
            ->assertSeeText('Next session here')
            ->assertSeeText('Tomorrow, Monday 30 November')
            ->assertSeeText('Social play, run by Darebin Pickleball Club.')
            ->assertSeeText('DUPR 2.0 to 4.24')
            ->assertSeeText('Up to 8 players')
            ->assertSeeText('$8 for members')
            // Booking is on our site: the next date's booking page, never the club's own booking link.
            ->assertSee('href="'.route('sessions.show', [$this->club->sessions()->firstWhere('weekday', 1), '2026-11-30']).'"', false)
            ->assertDontSee('opensports.example')
            ->assertSeeText('See all 3 sessions here')
            ->assertSeeText('Darebin Pickleball Club runs 3 sessions here a week, on Mon, Tue and Wed.')
            ->assertSeeText('Sessions here this week')
            ->assertSeeText('Week at a glance')
            ->assertSeeInOrder(['10am to 12pm', 'Intermediate and Advanced', '7pm to 9pm', 'Outdoor courts'])
            ->assertDontSeeText('When people play here');

        Carbon::setTestNow();
    }

    public function test_a_venue_without_sessions_keeps_the_clubs_own_times(): void
    {
        $this->club->update(['session_times_text' => 'Mon and Wed mornings']);

        $this->get("/explore/venues/{$this->venue->slug}")->assertOk()
            ->assertSeeText('When people play here')
            ->assertSeeText('Mon and Wed mornings')
            ->assertDontSeeText('Next session here');
    }
}
