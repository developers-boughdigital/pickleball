<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\ClubSession;
use App\Models\Role;
use App\Models\SessionBooking;
use App\Models\User;
use App\Models\Venue;
use App\Support\DirectorySpreadsheet;
use App\Support\Sessions\SessionSheet;
use Carbon\CarbonImmutable;
use Database\Seeders\ClubSessionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** The Sessions page in the admin: the timetable, imports from the client's sheet, and bookings. */
class SessionAdminTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Club $club;

    private Venue $venue;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-09 10:00', 'Australia/Sydney'));
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create()->assignRole(Role::SUPER_ADMIN);

        $live = ['record_status' => 'checked', 'status' => 'published'];
        $this->club = Club::create(['ref' => 'C0012', 'name' => 'Bomaderry Pickleball Club', 'state' => 'NSW', ...$live]);
        $this->venue = Venue::create(['ref' => 'V0037', 'name' => 'Shoalhaven Indoor Sports Centre', 'suburb' => 'Bomaderry', 'state' => 'NSW', ...$live]);
        $this->club->venues()->attach($this->venue);
    }

    /** A CSV in the client's columns, headers exactly as their sheet has them. */
    private function csv(array $rows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'sessions');
        $file = fopen($path, 'w');
        fputcsv($file, SessionSheet::COLUMNS);
        foreach ($rows as $row) {
            fputcsv($file, array_values(array_replace(array_fill(0, count(SessionSheet::COLUMNS), ''), $row)));
        }
        fclose($file);

        return new UploadedFile($path, 'Sessions_Ready_to_publish.csv', 'text/csv', null, true);
    }

    /** Session ID, club, venue, day, start, end and the rest by column number. */
    private function row(string $ref, string $day, string $start, string $end, array $more = []): array
    {
        // array_replace, not ...: spreading number keys would append them instead of replacing.
        return array_replace([0 => $ref, 1 => 'C0012', 2 => 'Bomaderry Pickleball Club', 3 => 'V0037', 5 => $day, 6 => $start, 7 => $end, 8 => 'Beginner', 9 => 'Advanced',
            10 => 'Indoor', 11 => 'Social play', 12 => 'No', 15 => 'https://bomaderry.example/#book', 16 => 'Open play.', 17 => 'https://bomaderry.example/',
            18 => '11/12/2026', 19 => 'Claude (live website check)', 20 => 'Checked', 21 => 'Weekly', 25 => 'Yes'], $more);
    }

    public function test_the_clients_sheet_imports_and_importing_again_updates(): void
    {
        $other = Club::create(['ref' => 'C0011', 'name' => 'Snowy Mountains Pickleball Club', 'state' => 'NSW', 'status' => 'draft']);
        Venue::create(['ref' => 'V0062', 'name' => 'Cooma Regional Sports Centre', 'state' => 'NSW', 'status' => 'published']);

        $file = $this->csv([
            $this->row('S0020', 'Mon', '09:30', '11:30'),
            $this->row('S0023', 'Saturday', '9:30am', '11:30am', [8 => 'Intermediate', 9 => 'Advanced', 11 => 'Ladder', 13 => '$13', 14 => '8.50']),
            // The box league's season: Spring, with a monthly and a fortnightly session.
            [0 => 'S0019', 1 => 'C0011', 3 => 'V0062', 5 => 'Tue', 6 => '17:30', 7 => '19:30', 8 => 'Not listed', 9 => 'Not listed', 11 => 'Box league', 21 => 'Weekly', 23 => '15/09/2026', 24 => '14/12/2026', 25 => 'Yes'],
            $this->row('S0024', 'Thu', '18:00', '20:00', [21 => 'Monthly', 22 => 'Last']),
            $this->row('S0025', 'Sun', '08:00', '10:00', [21 => 'Fortnightly', 23 => '06/12/2026', 27 => '12']),
            // Problems.
            $this->row('S0026', 'Fri', '17:30', '19:30', [25 => 'No', 26 => 'Times not confirmed']),
            $this->row('S0020', 'Mon', '09:30', '11:30'), // twice in the file
            $this->row('S0027', 'Mon', '09:30', '11:30'), // same session, another ID
            $this->row('S0028', 'Mon', '25:00', '11:30'),
            $this->row('S0029', 'Tue', '10:00', '12:00', [21 => 'Monthly']),
            [0 => 'S0030', 1 => 'C9999', 3 => 'V0037', 5 => 'Mon', 6 => '10:00', 7 => '11:00', 25 => 'Yes'],
        ]);

        $this->actingAs($this->admin)->post('/admin/sessions/import', ['file' => $file])->assertRedirect('/admin/sessions')
            ->assertSessionHas('status', 'Sessions imported: 5 added, 0 updated, 2 duplicates skipped, 1 not ready, 3 with problems.');

        $import = session('import');
        $this->assertStringContainsString('Row 7 (S0026): not ready to publish (Times not confirmed).', $import['skipped'][0]);
        $this->assertStringContainsString('the start time “25:00” isn’t a time', implode(' ', $import['errors']));
        $this->assertStringContainsString('a monthly session needs the week of the month', implode(' ', $import['errors']));
        $this->assertStringContainsString('no club has the ID “C9999”', implode(' ', $import['errors']));
        // The draft club is flagged, and linked to the venue the sheet says it plays at.
        $this->assertStringContainsString('Snowy Mountains Pickleball Club isn’t published yet', implode(' ', $import['notes']));
        $this->assertTrue($other->venues()->where('ref', 'V0062')->exists());

        $ladder = ClubSession::firstWhere('ref', 'S0023');
        $this->assertSame([6, '09:30', 'Ladder', ['intermediate', 'advanced'], 'indoor', 1300, 850, '2026-12-11', 'https://bomaderry.example/#book'],
            [$ladder->weekday, substr($ladder->starts_at, 0, 5), $ladder->name, $ladder->levels, $ladder->setting, $ladder->casual_cents, $ladder->member_cents, $ladder->checked_on->toDateString(), $ladder->booking_url]);
        $this->assertSame(['beginner', 'intermediate', 'advanced'], ClubSession::firstWhere('ref', 'S0020')->levels);
        $box = ClubSession::firstWhere('ref', 'S0019');
        $this->assertSame([null, '15 Sep to 14 Dec 2026'], [$box->levels, $box->seasonLabel()]);
        $this->assertSame(['monthly', 5], [ClubSession::firstWhere('ref', 'S0024')->frequency, ClubSession::firstWhere('ref', 'S0024')->week_of_month]);
        $this->assertSame(['fortnightly', 12], [ClubSession::firstWhere('ref', 'S0025')->frequency, ClubSession::firstWhere('ref', 'S0025')->capacity]);

        // The same sheet again, with a new time: updated, never added twice.
        $this->post('/admin/sessions/import', ['file' => $this->csv([$this->row('S0020', 'Mon', '10:00', '12:00')])])
            ->assertSessionHas('status', 'Sessions imported: 0 added, 1 updated.');
        $this->assertSame(['10:00', 5], [substr(ClubSession::firstWhere('ref', 'S0020')->starts_at, 0, 5), ClubSession::count()]);
    }

    public function test_an_excel_export_imports_back_unchanged_and_the_template_is_blank(): void
    {
        $this->club->sessions()->create(['ref' => 'S0020', 'venue_id' => $this->venue->id, 'weekday' => 1, 'starts_at' => '09:30', 'ends_at' => '11:30', 'name' => 'Social play',
            'levels' => ['beginner', 'intermediate'], 'casual_cents' => 1250, 'frequency' => 'monthly', 'week_of_month' => 3, 'capacity' => 16, 'valid_from' => '2026-12-01']);
        $before = ClubSession::sole()->only(['weekday', 'starts_at', 'levels', 'casual_cents', 'frequency', 'week_of_month', 'capacity']);

        $this->actingAs($this->admin);
        $xlsx = $this->get('/admin/sessions/export?format=xlsx')->assertOk()->streamedContent();
        $path = tempnam(sys_get_temp_dir(), 'export').'.xlsx';
        file_put_contents($path, $xlsx);

        $rows = iterator_to_array(DirectorySpreadsheet::rows($path, 'xlsx'), false);
        $this->assertSame(SessionSheet::COLUMNS, $rows[0]);
        $this->assertSame(['S0020', 'C0012', 'Bomaderry Pickleball Club', 'V0037'], array_slice($rows[1], 0, 4));

        $this->post('/admin/sessions/import', ['file' => new UploadedFile($path, 'sessions.xlsx', null, null, true)])
            ->assertSessionHas('status', 'Sessions imported: 0 added, 1 updated.');
        $this->assertEquals($before, ClubSession::sole()->only(array_keys($before)));

        // The CSV starts with a byte-order mark, so Excel reads it as UTF-8.
        $template = ltrim($this->get('/admin/sessions/template?format=csv')->assertOk()->streamedContent(), "\u{FEFF}");
        $this->assertSame(1, substr_count(trim($template), "\n") + 1);
        $this->assertStringStartsWith('"Session ID","Club ID"', $template);
    }

    public function test_admins_run_the_timetable_and_see_who_booked(): void
    {
        $this->actingAs($this->admin);

        $this->post('/admin/sessions', [
            'club_id' => $this->club->id, 'venue_id' => $this->venue->id, 'ref' => 's0020', 'weekday' => 1, 'starts_at' => '09:30', 'ends_at' => '11:30',
            'frequency' => 'weekly', 'name' => 'Social play', 'capacity' => 1, 'casual' => '13', 'is_active' => '1',
        ])->assertSessionHasNoErrors();
        $session = ClubSession::sole();
        $this->assertSame(['S0020', 1300], [$session->ref, $session->casual_cents]);

        // Two players: one booked, one waiting.
        [$ann, $bob] = User::factory()->count(2)->create(['name' => 'Ann Player']);
        $bob->update(['name' => 'Bob Waiting']);
        $page = "/sessions/{$session->id}/2026-12-14";
        $this->actingAs($ann)->post("{$page}/booking");
        $this->actingAs($bob)->post("{$page}/booking");

        $this->actingAs($this->admin)->get('/admin/sessions')->assertOk()->assertSee('S0020')->assertSee('1 / 1')->assertSee('1 waiting')->assertSee('On the site');
        $this->get("/admin/sessions/{$session->id}")->assertOk()->assertSee('Monday 14 December')->assertSee('Ann Player')->assertSee('Bob Waiting')->assertSee('Waiting 1');

        // More places: Bob moves up.
        $this->put("/admin/sessions/{$session->id}", [
            'club_id' => $this->club->id, 'venue_id' => $this->venue->id, 'weekday' => 1, 'starts_at' => '09:30', 'ends_at' => '11:30', 'frequency' => 'weekly', 'capacity' => 2,
        ])->assertRedirect("/admin/sessions/{$session->id}");
        $this->assertSame(['booked', 'booked'], SessionBooking::query()->pluck('status')->all());

        // An organiser cancels a booking for a player.
        $booking = SessionBooking::firstWhere('user_id', $ann->id);
        $this->delete("/admin/sessions/{$session->id}/bookings/{$booking->id}")->assertRedirect();
        $this->assertSame('cancelled', $booking->refresh()->status);

        // Pausing takes it off the site; deleting takes the bookings too.
        $this->patch("/admin/sessions/{$session->id}/toggle");
        $this->assertFalse($session->refresh()->is_active);
        $this->get($page)->assertNotFound();
        $this->delete("/admin/sessions/{$session->id}")->assertRedirect('/admin/sessions');
        $this->assertSame([0, 0], [ClubSession::count(), SessionBooking::count()]);
    }

    public function test_the_venue_must_be_the_clubs_and_monthly_needs_a_week(): void
    {
        $elsewhere = Venue::create(['name' => 'Somewhere Else', 'state' => 'NSW']);

        $this->actingAs($this->admin)->post('/admin/sessions', [
            'club_id' => $this->club->id, 'venue_id' => $elsewhere->id, 'weekday' => 1, 'starts_at' => '12:00', 'ends_at' => '10:00', 'frequency' => 'monthly',
        ])->assertSessionHasErrors(['venue_id', 'ends_at', 'week_of_month']);
        $this->assertSame(0, ClubSession::count());
    }

    public function test_viewers_can_look_but_not_change_and_writers_cannot_see_it(): void
    {
        $session = $this->club->sessions()->create(['venue_id' => $this->venue->id, 'weekday' => 1, 'starts_at' => '09:30', 'ends_at' => '11:30']);

        $this->actingAs(User::factory()->create()->assignRole('Viewer'));
        $this->get('/admin/sessions')->assertOk()->assertDontSee('Add session');
        $this->get("/admin/sessions/{$session->id}")->assertOk();
        $this->patch("/admin/sessions/{$session->id}/toggle")->assertForbidden();
        $this->post('/admin/sessions/import')->assertForbidden();
        $this->get('/admin/sessions/export')->assertForbidden();

        $this->actingAs(User::factory()->create()->assignRole('Writer'));
        $this->get('/admin/sessions')->assertForbidden();
    }

    public function test_the_seeder_imports_the_clients_sessions(): void
    {
        // The clubs and venues of the client's sheet.
        $club = Club::create(['ref' => 'C0011', 'name' => 'Snowy Mountains Pickleball Club', 'state' => 'NSW']);
        Venue::create(['ref' => 'V0062', 'name' => 'Cooma Regional Sports Centre', 'state' => 'NSW']);
        Venue::create(['ref' => 'V0033', 'name' => 'Berridale Community Hall', 'state' => 'NSW']);

        $this->seed(ClubSessionsSeeder::class);
        $this->seed(ClubSessionsSeeder::class);

        $this->assertSame(9, ClubSession::count());
        $this->assertSame(['S0019', 'S0390', 'S0391', 'S0392', 'S0393'], $club->sessions()->orderBy('ref')->pluck('ref')->all());
        $this->assertSame(['Box league', '2026-12-14'], [ClubSession::firstWhere('ref', 'S0019')->name, ClubSession::firstWhere('ref', 'S0019')->valid_to->toDateString()]);
    }
}
