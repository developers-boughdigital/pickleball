<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Club;
use App\Models\ListingReport;
use App\Models\Locality;
use App\Models\Role;
use App\Models\User;
use App\Models\Venue;
use App\Support\Geography;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class LocationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $now = now();
        Locality::insert(collect([
            ['3088', 'Greensborough', 'VIC', 'Banyule', 'Melbourne', -37.7040, 145.1000],
            ['3088', 'Briar Hill', 'VIC', 'Banyule', 'Melbourne', -37.7080, 145.1150],
            ['3084', 'Heidelberg', 'VIC', 'Banyule', 'Melbourne', -37.7560, 145.0670],
            ['3070', 'Northcote', 'VIC', 'Darebin', 'Melbourne', -37.7690, 144.9990],
            ['3097', 'Kangaroo Ground', 'VIC', 'Nillumbik', 'Melbourne', -37.6900, 145.2200],
            ['3220', 'Geelong', 'VIC', 'Greater Geelong', 'Geelong', -38.1470, 144.3600],
        ])->map(fn ($row) => array_combine(['postcode', 'suburb', 'state', 'council', 'city', 'latitude', 'longitude'], $row) + ['created_at' => $now, 'updated_at' => $now])->all());

        $live = ['record_status' => 'checked', 'status' => 'published'];
        $leisure = Venue::create(['name' => 'Greensborough Leisure', 'suburb' => 'Greensborough', 'postcode' => '3088', 'state' => 'VIC', 'latitude' => -37.7030, 'longitude' => 145.1010, 'indoor_outdoor' => 'indoor', 'court_count' => 6, ...$live]);
        Venue::create(['name' => 'Briar Hill Courts', 'suburb' => 'Briar Hill', 'postcode' => '3088', 'state' => 'VIC', 'latitude' => -37.7090, 'longitude' => 145.1160, 'indoor_outdoor' => 'outdoor', ...$live]);
        Venue::create(['name' => 'Heidelberg Hall', 'suburb' => 'Heidelberg', 'postcode' => '3084', 'state' => 'VIC', 'latitude' => -37.7560, 'longitude' => 145.0670, ...$live]);
        Venue::create(['name' => 'Northcote Stadium', 'suburb' => 'Northcote', 'postcode' => '3070', 'state' => 'VIC', 'latitude' => -37.7690, 'longitude' => 144.9990, ...$live]);
        Venue::create(['name' => 'Geelong Arena', 'suburb' => 'Geelong', 'postcode' => '3220', 'state' => 'VIC', 'latitude' => -38.1470, 'longitude' => 144.3600, ...$live]);
        Venue::create(['name' => 'Balwyn Typo Courts', 'suburb' => 'Balwyn North', 'postcode' => '3014', 'state' => 'VIC', ...$live]);
        Venue::create(['name' => 'Secret Greensborough Draft', 'suburb' => 'Greensborough', 'postcode' => '3088', 'state' => 'VIC']);

        Club::create(['name' => 'Banyule Pickleball Club', 'suburb' => 'Greensborough', 'postcode' => '3088', 'state' => 'VIC', 'levels' => ['beginner'], 'session_times_text' => 'Mon to Wed 7pm and Sat mornings', ...$live])
            ->venues()->attach($leisure, ['is_primary' => true]);
        Club::create(['name' => 'Darebin Dinkers', 'suburb' => 'Northcote', 'postcode' => '3070', 'state' => 'VIC', ...$live]);
    }

    public function test_listings_get_city_and_council_from_their_postcode(): void
    {
        $venue = Venue::firstWhere('name', 'Greensborough Leisure');
        $this->assertSame(['Melbourne', 'Banyule'], [$venue->city, $venue->council]);

        // A typo'd postcode matches nothing; what someone typed is never replaced.
        $this->assertNull(Venue::firstWhere('name', 'Balwyn Typo Courts')->city);
        $typed = Venue::create(['name' => 'Typed', 'suburb' => 'Heidelberg', 'postcode' => '3084', 'state' => 'VIC', 'council' => 'City of Banyule']);
        $this->assertSame(['Melbourne', 'City of Banyule'], [$typed->city, $typed->council]);
    }

    /** The page's queries run once; a saved venue shows straight away. */
    public function test_location_pages_are_cached_until_the_directory_changes(): void
    {
        $this->get('/play/vic/melbourne/banyule')->assertOk()->assertSee('Greensborough Leisure');

        \Illuminate\Support\Facades\DB::enableQueryLog();
        $this->get('/play/vic/melbourne/banyule')->assertOk()->assertSee('Greensborough Leisure');
        $cachedQueries = count(\Illuminate\Support\Facades\DB::getQueryLog());
        \Illuminate\Support\Facades\DB::disableQueryLog();
        // At most the menus' "any articles?" check; not the ~30 directory queries.
        $this->assertLessThanOrEqual(1, $cachedQueries);

        Venue::firstWhere('name', 'Greensborough Leisure')->update(['name' => 'Greensborough Leisure Centre']);
        $this->get('/play/vic/melbourne/banyule')->assertSee('Greensborough Leisure Centre');
    }

    /** Every question is a Content > FAQs entry; {place}, {venues}... are filled in per page. */
    public function test_location_faq_comes_from_the_dashboard_with_the_page_data_filled_in(): void
    {
        $this->get('/play/vic/melbourne/banyule')->assertOk()
            ->assertSeeInOrder([
                'Questions about pickleball in Banyule',
                'Where can I play pickleball in Banyule?', 'Banyule has 3 venues, including Greensborough Leisure in Greensborough',
                'Where can I play pickleball indoors in Banyule?', 'Banyule has indoor courts at 1 venue. The largest venues include Greensborough Leisure in Greensborough.',
                'Are there outdoor courts?', 'Yes, at 1 venue.',
                'Do I need my own paddle?', 'How do I know which level to play?',
            ])
            // No session prices here, so that question is left out, and no free courts, so that part is.
            ->assertDontSee('How much does a session cost?')
            ->assertDontSee('free to use')
            ->assertDontSee('{place}')
            ->assertSee('"name":"Where can I play pickleball in Banyule?"', false)
            // In the page's own list, not a second block under it.
            ->assertDontSee('site-faqs-title', false);

        // The page is cached, but an edit in the dashboard shows straight away.
        \App\Models\Faq::firstWhere('question', 'Are there outdoor courts?')->update(['answer' => 'Yes: {outdoor} in and around {place}.']);
        $this->get('/play/vic/melbourne/banyule')->assertSee('Yes: 1 venue in and around Banyule.');

        // The form explains the auto-fills, with how they read on /play.
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole(Role::SUPER_ADMIN))->get('/admin/faqs')->assertOk()
            ->assertSee('Auto-filled')
            ->assertSeeInOrder(['Auto-fill on Find play pages', '{venues}', 'On /play: “6 venues”'], false);

        // Hidden one by one, like the dashboard does, so the FAQ cache is cleared.
        \App\Models\Faq::all()->each->update(['published' => false]);
        $this->get('/play/vic/melbourne/banyule')->assertDontSee('Do I need my own paddle?')->assertDontSee('Questions about pickleball in Banyule');
    }

    public function test_hub_and_state_pages(): void
    {
        $this->get('/play')->assertOk()
            ->assertSee('Where to play pickleball in Australia')
            ->assertSeeInOrder(['Choose a state or territory', 'Victoria'])
            ->assertSeeInOrder(['Australia at a glance', 'The Dink Circle lists 6 pickleball venues and 2 clubs across Australia.'])
            ->assertSee('href="'.url('/play/vic').'"', false)
            ->assertDontSee('Secret Greensborough Draft');

        $this->get('/play/vic')->assertOk()
            ->assertSee('Pickleball in Victoria')
            ->assertSee('Choose a city or region')
            ->assertSee('Melbourne has the most venues with 4, then Geelong with 1.')
            ->assertSee('href="'.url('/play/vic/melbourne').'"', false)
            ->assertSee('href="'.url('/play/vic/geelong').'"', false)
            ->assertSee('All of Australia');
    }

    public function test_city_and_council_pages(): void
    {
        $this->get('/play/vic/melbourne')->assertOk()
            ->assertSee('Pickleball in Melbourne')
            ->assertSee('Browse by council area')
            ->assertSee('href="'.url('/play/vic/melbourne/banyule').'"', false)
            ->assertSee('Northcote Stadium')
            ->assertDontSee('Geelong Arena');

        $this->get('/play/vic/melbourne/banyule')->assertOk()
            ->assertSeeInOrder(['Home', 'Play', 'Victoria', 'Melbourne', 'Banyule'])
            ->assertSeeInOrder(['Area path', 'Australia', 'Victoria', 'Melbourne', 'Banyule', 'Pick a suburb below'])
            ->assertSeeInOrder(['Suburbs in Banyule', 'Greensborough'])
            // Each venue counted once: 1 indoor, 1 outdoor, 1 not confirmed.
            ->assertSeeInOrder(['Courts by type', 'Indoor', '1 · 33.3%', 'Outdoor', '1 · 33.3%', 'Not confirmed yet', '1 · 33.3%'])
            ->assertSee('Heidelberg Hall')
            ->assertDontSee('Northcote Stadium')
            ->assertSee('Distance')
            ->assertSee('Nearby areas')
            ->assertSee('href="'.url('/play/vic/melbourne/darebin').'"', false)
            ->assertSee('All of Melbourne');
    }

    public function test_suburb_page_takes_in_venues_within_5_km(): void
    {
        $this->get('/play/vic/melbourne/banyule/greensborough')->assertOk()
            ->assertSee('Pickleball in Greensborough')
            ->assertSee('within 5 km of Greensborough')
            ->assertSee('Greensborough Leisure')
            ->assertSee('Briar Hill Courts') // about 1.8 km away, in the next suburb
            ->assertSeeInOrder(['Next nearest places to play', 'Heidelberg Hall']) // about 6 km, so only offered as nearby
            ->assertSee('The closest is Greensborough Leisure in Greensborough, 0.1 km away.')
            ->assertSee('Plays</span> Mon, Tue, Wed and Sat', false)
            ->assertSee('<link rel="canonical" href="'.url('/play/vic/melbourne/banyule/greensborough').'">', false)
            ->assertSee('"@type":"BreadcrumbList"', false)
            ->assertSee('"@type":"FAQPage"', false)
            ->assertSee('"@type":"ItemList"', false);
    }

    public function test_thin_area_shows_the_nearest_courts_and_the_form(): void
    {
        // Listed in the suburb lookup, but nothing plays there yet.
        $this->get('/play/vic/melbourne/nillumbik/kangaroo-ground')->assertOk()
            ->assertSee('Pickleball in Kangaroo Ground')
            ->assertSee('We don’t list a place to play in Kangaroo Ground yet.', false)
            ->assertSeeInOrder(['Next nearest places to play', 'Briar Hill Courts', 'Greensborough Leisure'])
            ->assertSee('Know a court we’re missing in Kangaroo Ground?', false)
            ->assertSee('<details class="rounded-xl border border-line bg-white p-4 sm:p-6"  open', false);
    }

    /** Sessions are worked out on each visit, so "Today" is right even when the rest comes from the cache. */
    public function test_location_pages_show_this_weeks_sessions(): void
    {
        // Monday 30 November 2026, 9am in Melbourne.
        Carbon::setTestNow(Carbon::create(2026, 11, 29, 22, 0, 0, 'UTC'));
        $club = Club::firstWhere('name', 'Banyule Pickleball Club');
        $leisure = Venue::firstWhere('name', 'Greensborough Leisure');
        $club->sessions()->create(['venue_id' => $leisure->id, 'weekday' => 1, 'starts_at' => '10:00', 'ends_at' => '12:00', 'setting' => 'indoor', 'levels' => ['intermediate', 'advanced'], 'casual_cents' => 1300, 'member_cents' => 800]);
        $club->sessions()->create(['venue_id' => $leisure->id, 'weekday' => 3, 'starts_at' => '19:00', 'ends_at' => '21:00', 'setting' => 'outdoor']);

        $this->get('/play/vic/melbourne/banyule')->assertOk()
            ->assertSeeInOrder(['Sessions this week in Banyule', 'Show sessions for', 'Next sessions', 'Week at a glance'])
            ->assertSeeInOrder(['Today', '10am to 12pm', 'Banyule Pickleball Club · Greensborough Leisure · Indoor courts', 'Intermediate', 'Advanced', '$13', 'members $8'])
            ->assertSeeInOrder(['Wed', '7pm to 9pm', 'Outdoor courts', 'Levels not listed yet'])
            ->assertSee('7pm · Outdoor');

        // From the home page search: today only, starting on the level picked.
        $this->get('/play/vic/melbourne/banyule?when=today&level=advanced')->assertOk()
            ->assertSeeInOrder(['Sessions today in Banyule', 'Show every day this week', '10am to 12pm'])
            ->assertDontSee('7pm to 9pm</b>', false)
            ->assertSee("level: 'advanced'", false);

        // Australia and state pages pick an area first; no sessions there.
        $this->get('/play/vic')->assertOk()->assertDontSee('Sessions this week');

        // A day later the cached page still says what's on today.
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 22, 0, 0, 'UTC'));
        $this->get('/play/vic/melbourne/banyule')->assertSeeInOrder(['Today', '7pm to 9pm']);
        Carbon::setTestNow();
    }

    public function test_unknown_places_are_not_found(): void
    {
        $this->get('/play/xx')->assertNotFound();
        $this->get('/play/vic/sydney')->assertNotFound();
        $this->get('/play/vic/melbourne/banyule/nowhere')->assertNotFound();
        $this->get('/play/nsw/melbourne')->assertNotFound();
    }

    public function test_visitors_can_tell_us_about_a_court(): void
    {
        $this->from('/play/vic/melbourne/nillumbik/kangaroo-ground')
            ->post('/reports', ['kind' => 'new_court', 'state' => 'VIC', 'area' => 'Kangaroo Ground', 'details' => '2 courts at the oval', 'email' => 'pat@example.test'])
            ->assertRedirect('/play/vic/melbourne/nillumbik/kangaroo-ground#tell-us')
            ->assertSessionHas('report_sent');
        $this->assertDatabaseHas('listing_reports', ['kind' => 'new_court', 'area' => 'Kangaroo Ground', 'status' => 'open', 'email' => 'pat@example.test']);

        $this->post('/reports', ['kind' => 'new_court', 'details' => ''])->assertSessionHasErrors('details');
        // The hidden field only bots fill in.
        $this->post('/reports', ['kind' => 'new_court', 'details' => 'Buy cheap paddles', 'website' => 'spam.example'])->assertSessionHas('report_sent');
        $this->assertSame(1, ListingReport::count());

        foreach (range(1, 3) as $i) {
            $this->post('/reports', ['kind' => 'new_court', 'details' => "Court number {$i}"]);
        }
        $this->post('/reports', ['kind' => 'new_court', 'details' => 'One too many'])->assertStatus(429);
    }

    public function test_lists_filter_by_location_level(): void
    {
        $this->get('/explore/venues?state=VIC&council=Banyule')
            ->assertSee('Heidelberg Hall')->assertDontSee('Northcote Stadium')
            ->assertSeeInOrder(['Play', 'Victoria', 'Banyule']);
        $this->get('/explore/clubs?state=VIC&city=Melbourne&council=Darebin')->assertSee('Darebin Dinkers')->assertDontSee('Banyule Pickleball Club');
    }

    public function test_home_shows_places_by_state(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('id="locations"', false)
            ->assertSeeInOrder(['Pickleball in Melbourne', 'Pickleball in Geelong'])
            ->assertSee('href="'.url('/play/vic/melbourne').'"', false);
    }

    public function test_admin_locations_page_and_fill(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create()->assignRole(Role::SUPER_ADMIN);

        // Left blank on purpose, the way old imports did.
        $blank = Venue::firstWhere('name', 'Northcote Stadium');
        $blank->forceFill(['city' => null, 'council' => null])->saveQuietly();

        $this->actingAs($admin)->get('/admin/locations')->assertOk()
            ->assertSee('Venues with all four levels')
            ->assertSee('Balwyn Typo Courts')
            ->assertSee('Northcote Stadium')
            ->assertSee('Postcodes not in the lookup')
            ->assertSee('3014');

        $this->post('/admin/locations/fill')->assertRedirect()->assertSessionHas('status', 'Filled city and council on 1 venues and 0 clubs from their postcodes.');
        $this->assertSame('Darebin', $blank->fresh()->council);
        $this->assertTrue(ActivityLog::where('action', 'directory.locations_filled')->exists());

        $this->get('/dashboard')->assertSee('Location pages ready')->assertSee('Reports to check');

        $viewer = User::factory()->create()->assignRole('Viewer');
        $this->actingAs($viewer)->get('/admin/locations')->assertOk();
        $this->post('/admin/locations/fill')->assertForbidden();
    }

    public function test_search_box_goes_to_the_place_typed(): void
    {
        foreach ([
            'vic' => '/play/vic',
            'Victoria' => '/play/vic',
            'melbourne' => '/play/vic/melbourne',
            'Banyule' => '/play/vic/melbourne/banyule',
            'greensborough vic' => '/play/vic/melbourne/banyule/greensborough',
            '3084' => '/play/vic/melbourne/banyule/heidelberg',
            '' => '/play',
        ] as $typed => $page) {
            $this->get('/play/find?q='.urlencode($typed))->assertRedirect(url($page));
        }

        // Not a place: search the clubs for it.
        $this->get('/play/find?q=Dinkers')->assertRedirect(route('explore.clubs', ['q' => 'Dinkers']));
        $this->get('/play/find?lat=-37.7&lng=145.1')->assertRedirect(route('explore.clubs', ['lat' => '-37.7', 'lng' => '145.1']));

        // The home page search adds a level and a day; made-up values are dropped.
        $this->get('/play/find?q=melbourne&level=beginner&when=weekend')->assertRedirect(url('/play/vic/melbourne?level=beginner&when=weekend'));
        $this->get('/play/find?q=melbourne&level=pro&when=someday')->assertRedirect(url('/play/vic/melbourne'));

        // The area path links each level up; the ranking links one level down, most venues first.
        $this->get('/play/vic/melbourne')
            ->assertSeeInOrder(['Area path', 'Australia', 'Victoria', 'Melbourne', 'Pick a council area below'])
            ->assertSee('href="'.url('/play/vic').'" data-prefetch', false)
            ->assertSee('aria-current="page">Melbourne</span>', false)
            ->assertSeeInOrder(['Browse by council area', 'Banyule', 'Darebin']);
    }

    public function test_listings_link_to_their_location_pages(): void
    {
        $leisure = Venue::firstWhere('name', 'Greensborough Leisure');
        $suburbPage = url('/play/vic/melbourne/banyule/greensborough');

        $this->get("/explore/venues/{$leisure->slug}")->assertOk()
            ->assertSeeInOrder(['More places to play in', 'Victoria', 'Melbourne', 'Banyule', 'Greensborough'])
            ->assertSee('href="'.$suburbPage.'"', false)
            ->assertSee('href="'.url('/play/vic/melbourne').'"', false);
        $this->get('/explore/clubs/banyule-pickleball-club')->assertSee('href="'.$suburbPage.'"', false);

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole(Role::SUPER_ADMIN));
        $this->get("/admin/venues/{$leisure->slug}")->assertSee('Location pages')->assertSee('/play/vic/melbourne/banyule/greensborough');

        // A level missing: say where it stops and how to fix it.
        $leisure->forceFill(['council' => null])->saveQuietly();
        $this->get("/admin/venues/{$leisure->slug}")->assertSee('Missing council, so it stops at the city page');
    }

    public function test_fill_loads_an_empty_lookup_from_the_shipped_file(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        Locality::query()->delete();

        $this->actingAs(User::factory()->create()->assignRole(Role::SUPER_ADMIN))
            ->post('/admin/locations/fill')->assertSessionHas('status', fn (string $status) => str_starts_with($status, 'Loaded '));
        $this->assertGreaterThan(10000, Locality::count());
    }

    public function test_dashboard_still_opens_when_the_database_is_behind_the_code(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create()->assignRole(Role::SUPER_ADMIN);

        // What a server looks like when the new code is deployed but not migrated.
        \Illuminate\Support\Facades\Schema::drop('listing_reports');
        \Illuminate\Support\Facades\DB::table('migrations')->where('migration', '2026_11_10_090000_create_localities_table')->delete();

        $this->actingAs($admin)->get('/dashboard')->assertOk()
            ->assertSee('1 update behind the code')
            ->assertSee(route('admin.database'))
            ->assertDontSee('Reports to check');
        $this->get('/admin/database')->assertOk();
    }

    public function test_admin_resolves_reports(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $report = ListingReport::create(['kind' => 'new_court', 'area' => 'Kangaroo Ground', 'state' => 'VIC', 'details' => '2 courts at the oval']);

        $this->actingAs(User::factory()->create()->assignRole(Role::SUPER_ADMIN));
        $this->get('/admin/reports')->assertOk()->assertSee('2 courts at the oval')->assertSee('Mark resolved');
        $this->patch("/admin/reports/{$report->id}", ['status' => 'resolved'])->assertRedirect();

        $this->assertSame('resolved', $report->fresh()->status);
        $this->get('/admin/reports')->assertDontSee('2 courts at the oval');
        $this->get('/admin/reports?status=resolved')->assertSee('2 courts at the oval')->assertSee('Reopen');
    }

    public function test_locality_import_maps_regions_and_councils(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'loc');
        file_put_contents($file, implode("\n", [
            'postcode,suburb,state,council,sa4,sa3,latitude,longitude',
            '3088,GREENSBOROUGH,VIC,Banyule,Melbourne - North East,Banyule,-37.70,145.10',
            '2617,BELCONNEN,ACT,Unincorporated ACT,Australian Capital Territory,Belconnen,-35.23,149.09',
            '5350,TANUNDA,SA,Barossa,Barossa - Yorke - Mid North,Barossa,-34.52,138.96',
            '4305,IPSWICH,QLD,Ipswich,Ipswich,Ipswich Inner,-27.61,152.76',
            '3204,MCKINNON,VIC,Glen Eira,Melbourne - Inner South,Glen Eira,0,0',
            '3195,MORDIALLOC,VIC,Kingston (Vic.),Melbourne - South East,Kingston,-38.0,145.08',
            '9999,NOWHERE,XX,,,,,',
        ]));

        $this->assertSame(6, Geography::importLocalities($file));
        $this->assertDatabaseHas('localities', ['suburb' => 'Mordialloc', 'council' => 'Kingston']);
        $this->assertDatabaseHas('localities', ['suburb' => 'Greensborough', 'council' => 'Banyule', 'city' => 'Melbourne']);
        $this->assertDatabaseHas('localities', ['suburb' => 'Belconnen', 'council' => 'Belconnen', 'city' => 'Canberra']);
        $this->assertDatabaseHas('localities', ['suburb' => 'Tanunda', 'city' => 'Barossa, Yorke and Mid North']);
        $this->assertDatabaseHas('localities', ['suburb' => 'Ipswich', 'city' => 'Brisbane']);
        $this->assertDatabaseHas('localities', ['suburb' => 'McKinnon', 'latitude' => null]);
        unlink($file);
    }

    public function test_session_days_come_from_the_session_text(): void
    {
        $days = fn (string $text) => (new Club(['session_times_text' => $text]))->sessionDays();

        $this->assertSame(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sun'], $days('Mon to Fri 9am, Sunday 2pm'));
        $this->assertSame(['Tue', 'Thu'], $days('Tuesdays and Thurs nights'));
        $this->assertSame(['Fri', 'Sat', 'Sun'], $days('Friday–Sunday'));
        $this->assertSame([], $days('Monthly social, see our sunshine calendar'));
    }
}
