<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\ClubSession;
use App\Models\Coach;
use App\Models\Role;
use App\Models\User;
use App\Models\Venue;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Changing many sessions, coaches and clubs at once: ticked, or every one matching the filters. */
class BulkStatusTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create(['name' => 'Jordan Lee'])->assignRole(Role::SUPER_ADMIN);
    }

    private function userWho(string ...$permissions): User
    {
        $role = Role::create(['name' => 'Staff '.uniqid(), 'guard_name' => 'web']);
        $role->givePermissionTo(['dashboard.view', ...$permissions]);

        return User::factory()->create()->assignRole($role);
    }

    /** A club playing at a venue, both in draft, with one paused session a day from Monday. */
    private function clubWithSessions(string $name, string $recordStatus, int $days = 1): Club
    {
        $club = Club::create(['name' => $name, 'state' => 'NSW', 'record_status' => $recordStatus, 'status' => 'draft']);
        $venue = Venue::create(['name' => "{$name} Courts", 'state' => 'NSW', 'record_status' => $recordStatus, 'status' => 'draft']);
        foreach (range(1, $days) as $day) {
            $club->sessions()->create(['venue_id' => $venue->id, 'weekday' => $day, 'starts_at' => '09:00', 'ends_at' => '11:00', 'is_active' => false]);
        }

        return $club;
    }

    public function test_sessions_go_on_the_site_with_their_club_and_venue(): void
    {
        $checked = $this->clubWithSessions('Kariong Pickleball', 'checked', 2);
        $unchecked = $this->clubWithSessions('Woy Woy Pickleball', 'to_check');

        $this->actingAs($this->admin)->get('/admin/sessions')->assertOk()->assertSee('Put on the site')->assertSee('Publish clubs and venues even if not checked');

        // Every session: the checked club goes live, the other one waits to be checked.
        $this->post('/admin/sessions/bulk', ['action' => 'on_site', 'all' => '1'])
            ->assertSessionHas('status', fn (string $message) => str_contains($message, '2 of 3 sessions are on the site now.')
                && str_contains($message, 'published 1 club and 1 venue')
                && str_contains($message, 'nobody has checked them yet: 1 club and 1 venue'));
        $this->assertSame('published', $checked->fresh()->status);
        $this->assertSame('draft', $unchecked->fresh()->status);
        $this->assertSame(3, ClubSession::where('is_active', true)->count());

        // "Not on the site" finds the one left, and a Platform admin can force it live.
        $this->get('/admin/sessions?status=offsite')->assertSee('Woy Woy Pickleball')->assertDontSee('Kariong Pickleball');
        $this->post('/admin/sessions/bulk?status=offsite', ['action' => 'on_site', 'all' => '1', 'force' => '1']);
        $unchecked->refresh();
        $this->assertSame(['published', 'checked', 'Jordan Lee'], [$unchecked->status, $unchecked->record_status, $unchecked->checked_by]);
        $this->assertSame(3, ClubSession::query()->bookable()->count());
    }

    public function test_only_a_platform_admin_can_force(): void
    {
        $club = $this->clubWithSessions('Woy Woy Pickleball', 'to_check');
        $staff = $this->userWho('sessions.view', 'sessions.update', 'clubs.publish', 'venues.publish');

        $this->actingAs($staff)->get('/admin/sessions')->assertOk()->assertSee('Put on the site')->assertDontSee('even if not checked');
        $this->post('/admin/sessions/bulk', ['action' => 'on_site', 'ids' => ClubSession::pluck('id')->all(), 'force' => '1'])
            ->assertSessionHas('status', fn (string $message) => str_contains($message, 'ask a Platform admin'));
        $this->assertSame('draft', $club->fresh()->status);

        // Without the right to publish clubs, sessions only start running.
        $runner = $this->userWho('sessions.view', 'sessions.update');
        $this->actingAs($runner)->post('/admin/sessions/bulk', ['action' => 'on_site', 'all' => '1'])
            ->assertSessionHas('status', fn (string $message) => str_contains($message, 'You can’t publish 1 club or 1 venue'));

        $this->actingAs($this->userWho('sessions.view'))->post('/admin/sessions/bulk', ['action' => 'pause', 'all' => '1'])->assertForbidden();
    }

    public function test_pausing_only_touches_the_filtered_sessions(): void
    {
        $this->clubWithSessions('Kariong Pickleball', 'checked', 3);
        ClubSession::query()->update(['is_active' => true]);

        // Mondays only.
        $this->actingAs($this->admin)->post('/admin/sessions/bulk?weekday=1', ['action' => 'pause', 'all' => '1'])
            ->assertSessionHas('status', 'Paused 1 session. They’re off the site until you put them back.');
        $this->assertSame([1], ClubSession::where('is_active', false)->pluck('weekday')->all());
    }

    public function test_staff_publish_coaches_in_bulk_only_with_consent(): void
    {
        $yes = collect(range(1, 3))->map(fn (int $i) => Coach::create(['first_name' => "Alex{$i}", 'last_name' => 'Nguyen', 'state' => 'QLD', 'consent' => 'yes']));
        $notAsked = Coach::create(['first_name' => 'Robin', 'last_name' => 'Hart', 'state' => 'QLD']);
        $elsewhere = Coach::create(['first_name' => 'Casey', 'last_name' => 'Ward', 'state' => 'VIC', 'consent' => 'yes']);
        $staff = $this->userWho('coaches.view', 'coaches.publish');
        $staff->update(['name' => 'Sam Reid']);

        $this->actingAs($staff)->get('/admin/coaches')->assertOk()->assertSee('Select every coach on this page');

        // Every Queensland coach.
        $this->post('/admin/coaches/status?state=QLD', ['status' => 'published', 'all' => '1'])
            ->assertSessionHas('status', 'Published 3 coaches. Skipped 1 coach who hasn’t said yes to being listed. Set their consent once they agree, or ask a Platform admin to publish them.');
        $yes->each(fn (Coach $coach) => $this->assertSame(['published', 'checked', 'Sam Reid'], [$coach->fresh()->status, $coach->fresh()->record_status, $coach->fresh()->checked_by]));
        $this->assertSame(['draft', 'not_asked'], [$notAsked->fresh()->status, $notAsked->fresh()->consent]);
        $this->assertSame('draft', $elsewhere->fresh()->status);

        // Ticked ones.
        $this->post('/admin/coaches/status', ['status' => 'hidden', 'ids' => [$yes[0]->id]])->assertSessionHas('status', 'Hid 1 coach.');
        $this->assertSame('hidden', $yes[0]->fresh()->status);

        // One at a time, the same rule.
        $this->post("/admin/coaches/{$notAsked->slug}/status", ['status' => 'published'])->assertSessionHas('error');
        $this->assertSame('draft', $notAsked->fresh()->status);

        $this->actingAs($this->userWho('coaches.view'))->post('/admin/coaches/status', ['status' => 'published', 'all' => '1'])->assertForbidden();
    }

    public function test_a_platform_admin_publishes_every_coach_who_hasnt_said_no(): void
    {
        $notAsked = collect(range(1, 4))->map(fn (int $i) => Coach::create(['first_name' => "Robin{$i}", 'last_name' => 'Hart', 'state' => 'QLD']));
        $saidNo = Coach::create(['first_name' => 'Casey', 'last_name' => 'Ward', 'state' => 'QLD', 'consent' => 'no']);
        $one = Coach::create(['first_name' => 'Jamie', 'last_name' => 'Fox', 'state' => 'NSW']);

        $this->actingAs($this->admin)->post('/admin/coaches/status?state=QLD', ['status' => 'published', 'all' => '1'])
            ->assertSessionHas('status', 'Published 4 coaches. Skipped 1 coach who said no to being listed. If that’s changed, set their consent on their profile first.');
        $notAsked->each(function (Coach $coach) {
            $coach = $coach->fresh();
            $this->assertSame(['published', 'yes', 'checked', 'Jordan Lee'], [$coach->status, $coach->consent, $coach->record_status, $coach->checked_by]);
            $this->assertTrue($coach->consent_at->isToday());
        });
        $this->assertSame('draft', $saidNo->fresh()->status);

        // Stays live when edited later: the yes is on record now.
        $notAsked[0]->fresh()->update(['bio' => 'Coaches beginners on Saturdays.']);
        $this->assertSame('published', $notAsked[0]->fresh()->status);

        // And from the coach's own page.
        $this->get("/admin/coaches/{$one->slug}")->assertOk()->assertSee('Their consent will be recorded as yes');
        $this->post("/admin/coaches/{$one->slug}/status", ['status' => 'published'])->assertSessionHas('status');
        $this->assertSame('published', $one->fresh()->status);
    }

    public function test_a_platform_admin_can_force_clubs_live(): void
    {
        $club = Club::create(['name' => 'Woy Woy Pickleball', 'state' => 'NSW', 'record_status' => 'to_check', 'status' => 'draft']);

        $staff = $this->userWho('clubs.view', 'clubs.publish');
        $this->actingAs($staff)->post('/admin/clubs/status', ['status' => 'published', 'ids' => [$club->id], 'force' => '1'])
            ->assertSessionHas('status', fn (string $message) => str_contains($message, 'Skipped 1 club'));
        $this->assertSame('draft', $club->fresh()->status);

        $this->actingAs($this->admin)->post('/admin/clubs/status', ['status' => 'published', 'ids' => [$club->id], 'force' => '1'])
            ->assertSessionHas('status', 'Published 1 club.');
        $this->assertSame(['published', 'checked'], [$club->fresh()->status, $club->fresh()->record_status]);
    }
}
