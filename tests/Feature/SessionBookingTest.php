<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\ClubSession;
use App\Models\SessionBooking;
use App\Models\User;
use App\Models\Venue;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Players book a place at a session date on our site, with a waitlist when it's full. */
class SessionBookingTest extends TestCase
{
    use RefreshDatabase;

    private Venue $venue;

    private Club $club;

    private ClubSession $session;

    /** The session's next Monday. */
    private const MONDAY = '2026-12-14';

    protected function setUp(): void
    {
        parent::setUp();
        // Wednesday morning in Melbourne.
        $this->travelTo(CarbonImmutable::parse('2026-12-09 10:00', 'Australia/Melbourne'));

        $live = ['record_status' => 'checked', 'status' => 'published'];
        $this->venue = Venue::create(['name' => 'Narrandjeri Stadium', 'suburb' => 'Thornbury', 'state' => 'VIC', 'phone' => '03 9000 0000', 'court_hire_cents' => 3000, 'booking_url' => 'https://courts.example/hire', ...$live]);
        $this->club = Club::create(['name' => 'Darebin Pickleball Club', 'state' => 'VIC', 'casual_fee_cents' => 1300, 'booking_url' => 'https://opensports.example/darebin', ...$live]);
        $this->club->venues()->attach($this->venue, ['is_primary' => true]);
        $this->session = $this->club->sessions()->create([
            'venue_id' => $this->venue->id, 'weekday' => 1, 'starts_at' => '19:00', 'ends_at' => '21:00', 'name' => 'Social play',
            'capacity' => 2, 'booking_url' => 'https://opensports.example/darebin/monday',
        ]);
    }

    private function page(string $date = self::MONDAY): string
    {
        return "/sessions/{$this->session->id}/{$date}";
    }

    public function test_players_book_here_and_the_first_person_waiting_gets_a_freed_place(): void
    {
        // Guests are asked to sign in, and come back to the session afterwards.
        $this->get($this->page())->assertOk()->assertSee('Monday 14 December')->assertSee('2 of 2 places left')->assertSee('Sign in to book')
            ->assertSee('You pay $13 at the session')->assertDontSee('opensports.example');
        $this->get($this->page().'/sign-in')->assertRedirect('/login');

        [$ann, $bob, $cat] = User::factory()->count(3)->create();
        $this->actingAs($ann)->post($this->page().'/booking')->assertRedirect($this->page())->assertSessionHas('status', 'You’re booked for Monday 14 December at 7pm.');
        $this->post($this->page().'/booking'); // twice changes nothing
        $this->actingAs($bob)->post($this->page().'/booking');
        $this->actingAs($cat)->post($this->page().'/booking')->assertSessionHas('status', fn (string $status) => str_contains($status, 'waitlist (number 1)'));

        $this->assertSame(3, SessionBooking::count());
        $this->get($this->page())->assertSee('All 2 places are taken. 1 player waiting.')->assertSee('You’re number 1 on the waitlist')->assertSee('Leave the waitlist');

        // Ann cancels: Cat moves up.
        $this->actingAs($ann)->from('/account')->delete($this->page().'/booking')->assertRedirect('/account');
        $status = SessionBooking::query()->pluck('status', 'user_id');
        $this->assertSame(['cancelled', 'booked', 'booked'], [$status[$ann->id], $status[$bob->id], $status[$cat->id]]);

        // Cat sees it on her account page, and can cancel there.
        $this->actingAs($cat)->get('/account')->assertSee('Monday 14 December, 7pm')->assertSee('Social play · Darebin Pickleball Club · Narrandjeri Stadium');

        // Booking again after cancelling reuses the row, so nobody is in twice.
        $this->actingAs($ann)->post($this->page().'/booking')->assertSessionHas('status', fn (string $status) => str_contains($status, 'waitlist'));
        $this->assertSame(3, SessionBooking::count());
    }

    public function test_only_real_coming_dates_of_a_live_session_open(): void
    {
        $this->get($this->page('2026-12-15'))->assertNotFound(); // a Tuesday
        $this->get($this->page('2026-12-07'))->assertNotFound(); // last Monday
        $this->get($this->page('2027-03-01'))->assertNotFound(); // past the booking window
        $this->get($this->page('2026-02-30'))->assertNotFound();

        $this->club->update(['status' => 'draft']);
        $this->get($this->page())->assertNotFound();
        $this->club->update(['status' => 'published']);
        $this->session->update(['is_active' => false]);
        $this->get($this->page())->assertNotFound();
        $this->session->update(['is_active' => true]);

        // Once it has started, it can't be booked.
        $this->travelTo(CarbonImmutable::parse(self::MONDAY.' 19:05', 'Australia/Melbourne'));
        $this->get($this->page())->assertOk()->assertSee('bookings are closed');
        $this->actingAs(User::factory()->create())->post($this->page().'/booking')->assertSessionHasErrors('booking');
        $this->assertSame(0, SessionBooking::count());
    }

    public function test_members_only_sessions_ask_players_to_say_they_are_members(): void
    {
        $this->session->update(['members_only' => true]);
        $this->actingAs(User::factory()->create());

        $this->get($this->page())->assertSee('I’m a member of Darebin Pickleball Club');
        $this->post($this->page().'/booking')->assertSessionHasErrors('member');
        $this->post($this->page().'/booking', ['member' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('booked', SessionBooking::sole()->status);
    }

    public function test_a_paused_session_can_still_be_cancelled(): void
    {
        $player = User::factory()->create();
        $this->actingAs($player)->post($this->page().'/booking');
        $this->session->update(['is_active' => false]);

        $this->from('/account')->delete($this->page().'/booking')->assertRedirect('/account');
        $this->assertSame('cancelled', SessionBooking::sole()->status);
    }

    public function test_fortnightly_monthly_and_seasonal_sessions_run_on_the_right_dates(): void
    {
        $dates = fn (array $data) => tap($this->session)->update($data)->nextDates(4)->map->toDateString()->all();

        $this->assertSame(['2026-12-14', '2026-12-28', '2027-01-11', '2027-01-25'], $dates(['frequency' => 'fortnightly', 'valid_from' => '2026-11-30']));
        // 8 Feb would be next, but it's past the 60-day booking window.
        $this->assertSame(['2026-12-14', '2027-01-11'], $dates(['frequency' => 'monthly', 'week_of_month' => 2, 'valid_from' => null]));
        $this->assertSame(['2026-12-28', '2027-01-25'], $dates(['frequency' => 'monthly', 'week_of_month' => 5]));
        // A season that ends before the next Monday.
        $this->assertSame([], $dates(['frequency' => 'weekly', 'valid_from' => '2026-09-15', 'valid_to' => '2026-12-13']));
        $this->assertSame(['2027-01-04', '2027-01-11'], array_slice($dates(['valid_from' => '2027-01-01', 'valid_to' => null]), 0, 2));
        $this->assertSame('2nd Monday of the month', tap($this->session)->update(['frequency' => 'monthly', 'week_of_month' => 2])->frequencyLabel());
    }

    public function test_public_pages_book_on_our_site_never_the_clubs(): void
    {
        $booking = url($this->page());

        $this->get(route('explore.venue', $this->venue))->assertOk()
            ->assertSee($booking, false)
            ->assertDontSee('opensports.example')
            ->assertDontSee('courts.example')
            ->assertSee('Call 03 9000 0000');
        $this->get(route('explore.club', $this->club))->assertOk()->assertSee($booking, false)->assertSee('Book a session · Mon 14 Dec, 7pm')->assertDontSee('opensports.example');
        $this->get(route('calendar'))->assertOk()->assertSee($booking, false)->assertDontSee('opensports.example');
        $this->get('/')->assertOk()->assertSee($booking, false);
    }
}
