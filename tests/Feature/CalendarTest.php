<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Venue;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** /calendar: club sessions day by day or by month, filtered from the address. */
class CalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Tuesday 8 December 2026, 9am in Melbourne.
        $this->travelTo(CarbonImmutable::parse('2026-12-08 09:00', 'Australia/Melbourne'));

        $live = ['record_status' => 'checked', 'status' => 'published'];
        $thornbury = Venue::create(['name' => 'Narrandjeri Stadium', 'suburb' => 'Thornbury', 'city' => 'Melbourne', 'state' => 'VIC', 'postcode' => '3071', 'indoor_outdoor' => 'indoor', ...$live]);
        $darebin = Club::create(['name' => 'Darebin Pickleball Club', 'state' => 'VIC', 'casual_fee_cents' => 1300, 'beginners_welcome' => true, ...$live]);
        $darebin->sessions()->create(['venue_id' => $thornbury->id, 'weekday' => 2, 'starts_at' => '19:00', 'ends_at' => '21:00', 'name' => 'Social play', 'levels' => ['intermediate']]);
        $darebin->sessions()->create(['venue_id' => $thornbury->id, 'weekday' => 6, 'starts_at' => '10:00', 'ends_at' => '11:30', 'name' => 'Come and try', 'levels' => ['new'], 'casual_cents' => 0]);
        // Finished before 9am, so it's gone from today's list.
        $darebin->sessions()->create(['venue_id' => $thornbury->id, 'weekday' => 2, 'starts_at' => '06:00', 'ends_at' => '08:00', 'name' => 'Early birds']);

        $bondi = Venue::create(['name' => 'Bondi Courts', 'suburb' => 'Bondi', 'city' => 'Sydney', 'state' => 'NSW', 'postcode' => '2026', 'indoor_outdoor' => 'outdoor', ...$live]);
        $eastern = Club::create(['name' => 'Eastern Smashers', 'state' => 'NSW', 'casual_fee_cents' => 2500, ...$live]);
        $eastern->sessions()->create(['venue_id' => $bondi->id, 'weekday' => 3, 'starts_at' => '18:00', 'ends_at' => '20:00', 'name' => 'Advanced ladder', 'levels' => ['advanced']]);

        // Not published, so never shown.
        $draft = Club::create(['name' => 'Hidden Club', 'state' => 'VIC']);
        $draft->sessions()->create(['venue_id' => $thornbury->id, 'weekday' => 4, 'starts_at' => '19:00', 'ends_at' => '21:00', 'name' => 'Secret session']);
    }

    public function test_the_calendar_lists_the_next_seven_days(): void
    {
        $this->get('/calendar')->assertOk()
            ->assertSee('<h1 class="mt-5 font-display text-[40px] leading-[44px] font-bold sm:text-5xl sm:leading-[52px]">Pickleball calendar</h1>', false)
            ->assertSee('<link rel="canonical" href="'.url('/calendar').'">', false)
            ->assertSee('content="index, follow', false)
            ->assertSeeInOrder(['Today', 'Tuesday 8 December', '7pm', 'Social play', 'Tomorrow', 'Wednesday 9 December', 'Advanced ladder', 'Saturday', 'Come and try', 'Free'])
            ->assertSee('Tue 8 Dec to Mon 14 Dec')
            ->assertDontSee('Early birds')
            ->assertDontSee('Secret session')
            ->assertDontSee('Coming soon');

        // The home page links here now.
        $this->get('/')->assertSee('href="'.url('/calendar').'"', false);
    }

    public function test_filters_come_from_the_address_and_are_not_indexed(): void
    {
        $this->get('/calendar?level=advanced')->assertOk()
            ->assertSee('Advanced ladder')->assertDontSee('Social play')
            ->assertSee('content="noindex, follow', false)
            ->assertSee('<option value="advanced" selected>', false);

        $this->get('/calendar?beginners=1')
            ->assertSee('Social play')->assertSee('Come and try')->assertDontSee('Advanced ladder');

        $this->get('/calendar?price=0')
            ->assertSee('Come and try')->assertDontSee('Social play')->assertDontSee('Advanced ladder');

        $this->get('/calendar?setting=outdoor')
            ->assertSee('Advanced ladder')->assertDontSee('Social play');

        // Nonsense is ignored rather than an error.
        $this->get('/calendar?level=pro&price=7&setting=moon&from=2020-01-01&month=nope&view[]=x')->assertOk()
            ->assertSee('Social play')->assertSee('Advanced ladder');

        $this->get('/calendar?level=open&price=0')->assertOk()
            ->assertSee('No sessions match these filters yet.');
    }

    public function test_a_place_has_its_own_address(): void
    {
        $this->get('/calendar?state=VIC&city=Melbourne&level=new')->assertRedirect('/calendar/vic/melbourne?level=new');
        // A city left over from another state is dropped.
        $this->get('/calendar?state=NSW&city=Melbourne')->assertRedirect('/calendar/nsw');
        $this->get('/calendar?state=&level=')->assertRedirect('/calendar');

        $this->get('/calendar/vic/melbourne')->assertOk()
            ->assertSee('Pickleball calendar in Melbourne')
            ->assertSee('<option value="Melbourne" selected>', false)
            ->assertSee('Social play')->assertDontSee('Advanced ladder');
        $this->get('/calendar/nsw')->assertOk()
            ->assertSee('Pickleball calendar in New South Wales')
            ->assertSee('Advanced ladder')->assertDontSee('Social play');

        $this->get('/calendar/zz')->assertNotFound();
        $this->get('/calendar/vic/nowhere')->assertNotFound();
    }

    public function test_today_the_weekend_and_later_weeks(): void
    {
        $this->get('/calendar?when=today')
            ->assertSee('Social play')->assertDontSee('Advanced ladder')->assertDontSee('Come and try');

        $this->get('/calendar?when=weekend')
            ->assertSee('Sat 12 Dec to Sun 13 Dec')
            ->assertSee('Come and try')->assertDontSee('Social play');

        // Next Tuesday starts the list; it has an earlier-week link back.
        $this->get('/calendar?from=2026-12-15')
            ->assertSee('Tue 15 Dec to Mon 21 Dec')
            ->assertSee('Early birds')
            ->assertSee('aria-label="Earlier week"', false);
    }

    public function test_the_month_grid_counts_each_day(): void
    {
        $this->get('/calendar?view=month')->assertOk()
            ->assertSee('December 2026')
            // Tuesdays have two sessions, Wednesdays one; days gone by have no count.
            ->assertSee('aria-label="Tuesday 8 December: 2 sessions"', false)
            ->assertSee('aria-label="Wednesday 9 December: 1 session"', false)
            ->assertDontSee('aria-label="Tuesday 1 December', false)
            ->assertSee('href="'.url('/calendar?from=2026-12-12').'"', false);

        // Two months ahead at most.
        $this->get('/calendar?view=month&month=2027-02')->assertSee('February 2027');
        $this->get('/calendar?view=month&month=2027-03')->assertSee('December 2026');
    }
}
