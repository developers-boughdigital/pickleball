<?php

namespace Tests\Feature;

use App\Models\Coach;
use App\Models\CoachBooking;
use App\Models\Role;
use App\Models\User;
use App\Models\Venue;
use App\Notifications\LessonBooked;
use App\Notifications\LessonCancelled;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Coach cards open the coach's profile, where players book a lesson in the coach's calendar. */
class CoachBookingTest extends TestCase
{
    use RefreshDatabase;

    private Coach $coach;

    private Venue $venue;

    /** The coach's next Saturday. */
    private const SATURDAY = '2026-12-12';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();
        // Wednesday morning in Sydney.
        $this->travelTo(CarbonImmutable::parse('2026-12-09 10:00', 'Australia/Sydney'));

        $this->venue = Venue::create(['name' => 'Kariong Tennis Courts', 'suburb' => 'Kariong', 'state' => 'NSW', 'record_status' => 'checked', 'status' => 'published']);
        $this->coach = Coach::create([
            'first_name' => 'Sam', 'last_name' => 'Moss', 'suburb' => 'Kariong', 'state' => 'NSW', 'email' => 'sam@coach.example',
            'rate_cents' => 7000, 'group_rate_cents' => 3000, 'lesson_minutes' => 60, 'bio' => 'Dinks and drops.',
            'consent' => 'yes', 'record_status' => 'checked', 'status' => 'published',
        ]);
        $this->coach->venues()->attach($this->venue);
        // Saturdays 8am to 11am at Kariong: three one-hour lessons.
        $this->coach->availabilities()->create(['weekday' => 6, 'starts_at' => '08:00', 'ends_at' => '11:00', 'venue_id' => $this->venue->id]);
    }

    private function book(User $player, array $data = []): TestResponse
    {
        return $this->actingAs($player)->post("/explore/coaches/{$this->coach->slug}/book", $data + [
            'date' => self::SATURDAY, 'time' => '09:00', 'lesson' => 'private',
        ]);
    }

    public function test_coach_cards_link_to_the_profile(): void
    {
        $this->get('/explore/coaches')->assertOk()
            ->assertSee(route('explore.coach', $this->coach), false)
            ->assertSee('Send an enquiry');
    }

    public function test_the_profile_shows_the_coach_and_the_free_times(): void
    {
        $page = $this->get("/explore/coaches/{$this->coach->slug}")->assertOk()
            ->assertSee('Sam Moss')->assertSee('Dinks and drops.')
            ->assertSee('Saturday 8am to 11am')->assertSee('Kariong Tennis Courts')
            ->assertSee('Sign in to book');

        $days = $page->viewData('calendar');
        $this->assertSame(['08:00', '09:00', '10:00'], array_column($days[self::SATURDAY], 'time'));
        // Every Saturday in the booking window, and no other day.
        $this->assertCount(9, $days);
        $this->assertTrue(collect($days)->keys()->every(fn ($date) => CarbonImmutable::parse($date)->isSaturday()));
    }

    public function test_drafts_are_not_public_but_the_coach_can_see_their_own(): void
    {
        $user = User::factory()->create();
        $draft = Coach::create(['first_name' => 'New', 'last_name' => 'Coach', 'state' => 'NSW', 'user_id' => $user->id]);

        $this->get("/explore/coaches/{$draft->slug}")->assertNotFound();
        $this->actingAs($user)->get("/explore/coaches/{$draft->slug}")->assertOk()->assertSee('once it’s approved');
    }

    public function test_a_player_books_a_free_time_and_the_coach_is_told(): void
    {
        $player = User::factory()->create(['name' => 'Pat Player']);

        $this->book($player, ['message' => 'New to the game'])
            ->assertRedirect(route('explore.coach', $this->coach).'#book')
            ->assertSessionHas('status', fn ($status) => str_contains($status, 'Saturday 12 December, 9am to 10am'));

        $booking = CoachBooking::sole();
        $this->assertSame($player->id, $booking->user_id);
        $this->assertSame('09:00', substr($booking->starts_at, 0, 5));
        $this->assertSame('10:00', substr($booking->ends_at, 0, 5));
        $this->assertSame($this->venue->id, $booking->venue_id);
        $this->assertSame('New to the game', $booking->message);

        Notification::assertSentTo(new AnonymousNotifiable, LessonBooked::class, fn ($notice, $channels, $notifiable) => $notifiable->routes['mail'] === 'sam@coach.example');

        // The time is gone from the calendar, and the lesson is on their account page.
        $days = $this->get("/explore/coaches/{$this->coach->slug}")->viewData('calendar');
        $this->assertSame(['08:00', '10:00'], array_column($days[self::SATURDAY], 'time'));
        $this->get('/account')->assertSee('Your lessons')->assertSee('Saturday 12 December, 9am to 10am')->assertSee('Sam Moss');
    }

    public function test_a_time_cannot_be_booked_twice(): void
    {
        $this->book(User::factory()->create());

        $this->book(User::factory()->create())->assertSessionHasErrors(['time' => 'Sorry, that time has just been taken. Please pick another.']);
        $this->assertSame(1, CoachBooking::count());
    }

    public function test_only_real_free_times_can_be_booked(): void
    {
        $player = User::factory()->create();

        // Not a teaching day, between lessons, past the window, and too soon.
        $this->book($player, ['date' => '2026-12-13'])->assertSessionHasErrors('time');
        $this->book($player, ['time' => '09:30'])->assertSessionHasErrors('time');
        $this->book($player, ['date' => '2027-02-13'])->assertSessionHasErrors('time');
        $this->travelTo(CarbonImmutable::parse('2026-12-12 07:30', 'Australia/Sydney'));
        $this->book($player, ['time' => '09:00'])->assertSessionHasErrors('time');
        $this->book($player, ['time' => '10:00'])->assertSessionHasNoErrors();
    }

    public function test_guests_sign_in_first_and_come_back_to_their_time(): void
    {
        $this->post("/explore/coaches/{$this->coach->slug}/book", ['date' => self::SATURDAY, 'time' => '09:00', 'lesson' => 'private'])->assertRedirect('/login');

        $this->get("/explore/coaches/{$this->coach->slug}/book?date=".self::SATURDAY.'&time=09:00')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())
            ->get("/explore/coaches/{$this->coach->slug}/book?date=".self::SATURDAY.'&time=09:00')
            ->assertRedirect(route('explore.coach', [$this->coach, 'date' => self::SATURDAY, 'time' => '09:00']).'#book');
    }

    public function test_group_lessons_need_a_coach_who_runs_them(): void
    {
        $player = User::factory()->create();
        $this->book($player, ['lesson' => 'group', 'players' => 3])->assertSessionHasNoErrors();
        $this->assertSame('Small group, 3 players', CoachBooking::sole()->lessonLabel());

        $this->coach->update(['group_rate_cents' => null]);
        $this->book($player, ['time' => '10:00', 'lesson' => 'group', 'players' => 3])->assertSessionHasErrors('lesson');
    }

    public function test_a_coach_cannot_book_their_own_calendar(): void
    {
        $user = User::factory()->create();
        $this->coach->update(['user_id' => $user->id]);

        $this->book($user)->assertSessionHasErrors('time');
        $this->assertSame(0, CoachBooking::count());
    }

    public function test_the_player_or_the_coach_can_cancel_and_the_time_frees_up(): void
    {
        $player = User::factory()->create();
        $coachUser = User::factory()->create();
        $this->coach->update(['user_id' => $coachUser->id]);

        $this->book($player);
        $booking = CoachBooking::sole();

        // Someone else can't.
        $this->actingAs(User::factory()->create())->delete("/lessons/{$booking->id}")->assertForbidden();

        $this->actingAs($player)->delete("/lessons/{$booking->id}")->assertSessionHas('status');
        $this->assertSame('cancelled', $booking->fresh()->status);
        $this->assertSame('player', $booking->fresh()->cancelled_by);
        Notification::assertSentTo(new AnonymousNotifiable, LessonCancelled::class);
        $this->assertContains('09:00', array_column($this->get("/explore/coaches/{$this->coach->slug}")->viewData('calendar')[self::SATURDAY], 'time'));

        // The coach cancels from their dashboard: the player hears about it.
        $this->book($player);
        $again = CoachBooking::where('status', 'booked')->sole();
        $this->actingAs($coachUser)->get('/coach')->assertSee('Booked lessons')->assertSee($player->email);
        $this->actingAs($coachUser)->delete("/lessons/{$again->id}");
        $this->assertSame('coach', $again->fresh()->cancelled_by);
        Notification::assertSentTo($player, LessonCancelled::class);
    }

    public function test_a_coach_sets_their_lesson_times_on_the_dashboard(): void
    {
        $user = User::factory()->create();
        $this->coach->update(['user_id' => $user->id]);

        $this->actingAs($user)->put('/coach/availability', [
            'lesson_minutes' => 45,
            'times' => [
                ['weekday' => 2, 'starts_at' => '17:00', 'ends_at' => '18:30', 'venue_id' => $this->venue->id],
                ['weekday' => 0, 'starts_at' => '09:00', 'ends_at' => '10:00', 'venue_id' => ''],
            ],
        ])->assertRedirect(route('coach.dashboard').'#lesson-times');

        $this->coach->refresh();
        $this->assertSame(45, $this->coach->lesson_minutes);
        $this->assertSame(['Tuesday 5pm to 6:30pm', 'Sunday 9am to 10am'], $this->coach->availabilities->map->label()->all());

        // Tuesdays: two 45 minute lessons. Sundays: one, the last 15 minutes don't fit another.
        $days = $this->get("/explore/coaches/{$this->coach->slug}")->viewData('calendar');
        $this->assertSame(['17:00', '17:45'], array_column($days['2026-12-15'], 'time'));
        $this->assertSame(['09:00'], array_column($days['2026-12-13'], 'time'));
    }

    public function test_lesson_times_are_checked(): void
    {
        $user = User::factory()->create();
        $this->coach->update(['user_id' => $user->id]);
        $other = Venue::create(['name' => 'Somewhere else', 'state' => 'NSW']);

        $this->actingAs($user)->from('/coach')->put('/coach/availability', [
            'lesson_minutes' => 60,
            'times' => [
                ['weekday' => 6, 'starts_at' => '10:00', 'ends_at' => '10:30'],
                ['weekday' => 6, 'starts_at' => '08:00', 'ends_at' => '12:00'],
                ['weekday' => 6, 'starts_at' => '09:00', 'ends_at' => '11:00'],
                ['weekday' => 1, 'starts_at' => '09:00', 'ends_at' => '11:00', 'venue_id' => $other->id],
            ],
        ])->assertRedirect('/coach#lesson-times')->assertSessionHasErrors(['times.0.ends_at', 'times.2.starts_at', 'times.3.venue_id']);

        // Nothing changed.
        $this->assertSame(['Saturday 8am to 11am'], $this->coach->availabilities()->get()->map->label()->all());
    }

    public function test_staff_set_lesson_times_and_cancel_lessons_in_the_admin(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create()->assignRole(Role::SUPER_ADMIN);
        $player = User::factory()->create();
        $this->book($player);

        $this->actingAs($admin)->get("/admin/coaches/{$this->coach->slug}")->assertOk()
            ->assertSee('Booked lessons')->assertSee($player->email)->assertSee('Lesson times');

        $this->actingAs($admin)->put("/admin/coaches/{$this->coach->slug}/availability", [
            'lesson_minutes' => 90, 'times' => [['weekday' => 3, 'starts_at' => '18:00', 'ends_at' => '21:00']],
        ])->assertRedirect();
        $this->assertSame(['Wednesday 6pm to 9pm'], $this->coach->availabilities()->get()->map->label()->all());

        $booking = CoachBooking::sole();
        $this->actingAs($admin)->delete("/admin/coaches/{$this->coach->slug}/bookings/{$booking->id}")->assertSessionHas('status');
        $this->assertSame('staff', $booking->fresh()->cancelled_by);
        Notification::assertSentTo($player, LessonCancelled::class);
    }
}
