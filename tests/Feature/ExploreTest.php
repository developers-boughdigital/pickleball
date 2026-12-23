<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Coach;
use App\Models\ListingReport;
use App\Models\Locality;
use App\Models\Role;
use App\Models\User;
use App\Models\Venue;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExploreTest extends TestCase
{
    use RefreshDatabase;

    private Venue $dome;

    private Venue $darwin;

    private Club $act;

    protected function setUp(): void
    {
        parent::setUp();

        $published = ['record_status' => 'checked', 'status' => 'published'];

        $this->dome = Venue::create(['name' => 'Pickledome', 'street_address' => '56 Coyne Street', 'suburb' => 'Fadden', 'state' => 'ACT', 'postcode' => '2904', 'latitude' => -35.410446, 'longitude' => 149.129444, 'court_count' => 11, 'indoor_outdoor' => 'indoor', 'lights' => true, 'toilets' => true, 'court_hire_cents' => 2500, 'notes' => 'Admin note: call Dane', ...$published]);
        $this->darwin = Venue::create(['name' => 'Darwin Waterfront', 'suburb' => 'Darwin City', 'state' => 'NT', 'latitude' => -12.469109, 'longitude' => 130.84438, 'indoor_outdoor' => 'outdoor', ...$published]);
        Venue::create(['name' => 'Secret Draft Venue', 'state' => 'VIC']);

        $this->act = Club::create(['name' => 'Pickleball ACT', 'suburb' => 'Belconnen', 'state' => 'ACT', 'levels' => ['beginner', 'advanced'], 'beginners_welcome' => true, 'casual_fee_cents' => 1400, 'session_times_text' => 'Tue 7–9pm all levels', 'email' => 'info@pickleballact.org', 'enrichment_evidence' => 'Quote from the website', ...$published]);
        $this->act->venues()->attach($this->dome, ['is_primary' => true]);
        Club::create(['name' => 'Top End Dinkers', 'suburb' => 'Darwin', 'state' => 'NT', 'levels' => ['new'], ...$published])->venues()->attach($this->darwin, ['is_primary' => true]);
        Club::create(['name' => 'Secret Draft Club', 'state' => 'VIC']);
    }

    public function test_anyone_can_explore_published_clubs(): void
    {
        $this->get('/explore/clubs')->assertOk()
            ->assertSee('Pickleball ACT')
            ->assertSee('Top End Dinkers')
            ->assertSee('Beginners welcome')
            ->assertSeeText('$14.00 a session')
            ->assertDontSee('Secret Draft Club')
            ->assertDontSee('Preview drafts');

        $this->get('/explore/clubs?state=NT')->assertSee('Top End Dinkers')->assertDontSee('Pickleball ACT');
        $this->get('/explore/clubs?level=advanced')->assertSee('Pickleball ACT')->assertDontSee('Top End Dinkers');
        $this->get('/explore/clubs?beginners=1')->assertSee('Pickleball ACT')->assertDontSee('Top End Dinkers');
        $this->get('/explore/clubs?q=belconnen')->assertSee('Pickleball ACT')->assertDontSee('Top End Dinkers');
        $this->get('/explore/clubs?q=nowhere')->assertSee('No clubs match that search.');
    }

    public function test_venues_tab(): void
    {
        $this->get('/explore/venues')->assertOk()
            ->assertSee('Pickledome')
            ->assertSee('11 courts')
            ->assertSeeText('$25.00 an hour')
            ->assertSee('1 club plays here')
            ->assertDontSee('Secret Draft Venue');

        $this->get('/explore/venues?setting=outdoor')->assertSee('Darwin Waterfront')->assertDontSee('Pickledome');
        $this->get('/explore/venues?lights=1')->assertSee('Pickledome')->assertDontSee('Darwin Waterfront');
    }

    public function test_near_me_sorts_by_distance(): void
    {
        // Standing in Darwin.
        $this->get('/explore/venues?lat=-12.46&lng=130.84')->assertOk()
            ->assertSeeInOrder(['Darwin Waterfront', 'Pickledome'])
            ->assertSee('1.1 km away')
            ->assertSee('nearest first');

        // Standing in Canberra; clubs go by their venues.
        $this->get('/explore/clubs?lat=-35.28&lng=149.13')->assertSeeInOrder(['Pickleball ACT', 'Top End Dinkers']);
        $this->get('/explore/clubs?lat=-12.46&lng=130.84')->assertSeeInOrder(['Top End Dinkers', 'Pickleball ACT']);

        // Nonsense coordinates are ignored.
        $this->get('/explore/clubs?lat=abc&lng=999')->assertOk()->assertDontSee('nearest first');
    }

    public function test_detail_pages_show_public_details_only(): void
    {
        $this->get('/explore/clubs/pickleball-act')->assertOk()
            ->assertSee('Pickleball ACT')
            ->assertSee('Tue 7–9pm all levels')
            ->assertSee('Pickledome')
            ->assertSee('Home venue')
            ->assertSee('info@pickleballact.org')
            ->assertDontSee('Quote from the website');

        $this->get('/explore/venues/pickledome')->assertOk()
            ->assertSee('56 Coyne Street, Fadden, ACT 2904')
            ->assertSee('aria-label="Map of Pickledome"', false)
            ->assertSee('Pickleball ACT')
            ->assertDontSee('Admin note');

        $this->get('/explore/clubs/secret-draft-club')->assertNotFound();
        $this->get('/explore/venues/secret-draft-venue')->assertNotFound();
    }

    /** Everything on the venue page comes from the venue and its clubs. */
    public function test_venue_page_follows_the_new_design(): void
    {
        Venue::create(['name' => 'Tuggeranong Courts', 'suburb' => 'Greenway', 'state' => 'ACT', 'latitude' => -35.42, 'longitude' => 149.13, 'record_status' => 'checked', 'status' => 'published']);

        $this->get('/explore/venues/pickledome')->assertOk()
            ->assertSee('Find play')
            ->assertSee('For clubs')
            ->assertSee('Sign in')
            // Prices in whole dollars.
            ->assertSeeText('$14 a session')
            ->assertSeeText('From $25 an hour')
            // Answers built from the data.
            ->assertSeeText('Yes. Pickleball ACT’s sessions are open to non-members for $14.')
            ->assertSeeText('Yes, from $25 an hour. Contact the venue to book.')
            ->assertSeeText('No. The courts here are indoors, so you can play in any weather.')
            // Unknown details are flagged, not guessed.
            ->assertSeeText('Surface: not confirmed')
            // Nearby lists the close venue, not the one in Darwin.
            ->assertSeeText('Other pickleball venues near Fadden')
            ->assertSeeText('Tuggeranong Courts')
            ->assertSeeText('1.1 km')
            ->assertDontSee('Darwin Waterfront')
            // "Report a mistake" files a report against this venue.
            ->assertSee('name="kind" value="incorrect_details"', false)
            ->assertSee('name="venue" value="pickledome"', false)
            ->assertSee('Claim your venue page');

        $this->post('/reports', ['kind' => 'incorrect_details', 'venue' => 'pickledome', 'details' => 'There are 12 courts now.'])
            ->assertRedirect()->assertSessionHas('report_sent');
        $this->assertSame($this->dome->id, ListingReport::sole()->reportable_id);
    }

    /** Menu links to pages that aren't built yet say "Coming soon". */
    public function test_menu_pages_not_built_yet_say_coming_soon(): void
    {
        $home = $this->get('/')->assertOk();
        foreach (['/sessions', '/find-my-level', '/guides', '/rules', '/privacy', '/terms'] as $path) {
            // The menus link to the articles home for guides now; /guides stays for old links.
            $path === '/guides' || $home->assertSee('href="'.url($path).'"', false);

            $this->get($path)->assertOk()
                ->assertSee('Coming soon')
                ->assertSee('<meta name="robots" content="noindex, follow, max-image-preview:large">', false);
        }

        $this->get('/rules')->assertSee('<h1 id="soon-h" class="mt-2 font-display text-4xl leading-[42px] font-bold sm:text-5xl sm:leading-[52px]">Rules</h1>', false);
        $this->get('/not-a-page')->assertNotFound();
    }

    public function test_drafts_are_hidden_from_visitors_and_their_venues_from_clubs(): void
    {
        $this->act->venues()->attach(Venue::firstWhere('name', 'Secret Draft Venue'));

        $this->get('/explore/clubs/pickleball-act')->assertDontSee('Secret Draft Venue');
        $this->get('/play?drafts=1')->assertDontSee('Secret Draft Club');
        $this->get('/explore/clubs/secret-draft-club?drafts=1')->assertNotFound();
    }

    public function test_admins_can_preview_drafts(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole(Role::SUPER_ADMIN));

        $this->get('/play')->assertSee('Preview drafts')->assertDontSee('Secret Draft Club');
        // The play hub has no club list, so drafts are checked on the clubs page instead.
        $this->get('/play?drafts=1')->assertSee('Previewing drafts')->assertSee('Show only published');
        $this->get('/explore/clubs?drafts=1')->assertSee('Secret Draft Club');
        $this->get('/explore/clubs/secret-draft-club?drafts=1')->assertOk();
        $this->get('/explore/venues/secret-draft-venue?drafts=1')->assertOk();
    }

    public function test_old_explore_links_go_to_the_lists(): void
    {
        $this->get('/explore?tab=venues&state=NT')->assertRedirect('/explore/venues?state=NT');
        $this->get('/explore?q=act')->assertRedirect('/explore/clubs?q=act');

        // The area page moved to /play, permanently.
        $this->get('/explore')->assertStatus(301)->assertRedirect('/play');
        $this->get('/explore?state=nt')->assertStatus(301)->assertRedirect('/play/nt');
        $this->get('/explore?state=XX')->assertRedirect('/play');
    }

    public function test_lists_filter_by_area_and_fees(): void
    {
        $this->get('/explore/clubs?state=ACT&suburb=belconnen')->assertSee('Pickleball ACT')->assertDontSee('Top End Dinkers');
        $this->get('/explore/clubs?max_fee=15')->assertSee('Pickleball ACT')->assertDontSee('Top End Dinkers');
        $this->get('/explore/clubs?max_fee=10')->assertDontSee('Pickleball ACT');
    }

    private function coach(array $data): Coach
    {
        // Published only sticks with the coach's yes and checked details.
        return Coach::create($data + ['consent' => 'yes', 'record_status' => 'checked', 'status' => 'published']);
    }

    public function test_the_coaches_page_lists_the_published_coaches_from_the_admin(): void
    {
        Locality::create(['postcode' => '3095', 'suburb' => 'ELTHAM', 'state' => 'VIC', 'latitude' => -37.714, 'longitude' => 145.148]);

        $this->coach(['first_name' => 'Sam', 'last_name' => 'Moss', 'suburb' => 'Eltham', 'state' => 'VIC', 'accreditation' => 'pa2', 'levels' => ['beginner', 'intermediate', 'advanced'],
            'lesson_types' => 'Private (1:1), small group', 'rate_cents' => 7000, 'coaches_juniors' => false]);
        $this->coach(['first_name' => 'Mei', 'last_name' => 'Wong', 'suburb' => 'Belconnen', 'state' => 'ACT', 'accreditation' => 'pa1', 'levels' => ['new', 'beginner'],
            'lesson_types' => 'Intro class, group clinic', 'group_rate_cents' => 2500, 'coaches_juniors' => true, 'wwcc_sighted' => true]);
        // Coaches at the Pickledome: placed by the venue. Hasn't told us lessons, accreditation or juniors.
        $this->coach(['first_name' => 'Dev', 'last_name' => 'Rao', 'state' => 'ACT', 'levels' => ['open'], 'rate_cents' => 9500])->venues()->attach($this->dome);
        // Not on the site: no yes from the coach yet, or hidden.
        Coach::create(['first_name' => 'Draft', 'last_name' => 'Coach', 'state' => 'VIC', 'record_status' => 'checked']);
        $this->coach(['first_name' => 'Hidden', 'last_name' => 'Coach'])->update(['status' => 'hidden']);

        $page = $this->get('/explore/coaches')->assertOk()
            ->assertSee('coaches in Australia')->assertSee('3 coaches')
            ->assertSee('Sam Moss')->assertSee('Mei Wong')->assertSee('Dev Rao')
            ->assertDontSee('Draft Coach')->assertDontSee('Hidden Coach')
            ->assertSee('Pickleball Australia Level 2 · Eltham')->assertSee('Beginner')->assertSee('Advanced')
            ->assertSee('Private, semi-private')->assertSee('from $70 an hour')->assertSee('from $25 a person')
            ->assertSee('Juniors · WWCC sighted')->assertSee('Send an enquiry')
            ->assertSee('Know a coach we’ve missed?')->assertSee(route('reports.create', ['kind' => 'new_coach']))
            ->assertDontSee('noindex', false);
        // The state tabs count every listed coach.
        $this->assertEquals(['VIC' => 1, 'ACT' => 2], $page->viewData('perState')->all());
        // Each option counts the coaches it would show.
        $this->assertSame(['private' => 1, 'semi' => 1, 'clinic' => 1, 'junior' => 0, 'school' => 0], $page->viewData('counts')['types']);

        // A state's tab.
        $this->get('/explore/coaches?state=ACT')->assertSee('coaches in Australian Capital Territory')->assertSee('Mei Wong')->assertDontSee('Sam Moss');

        // Filters. Dev hasn't said what lessons he runs, so he's listed after the sure matches unless they untick that.
        $this->get('/explore/coaches?levels[]=open')->assertSee('Dev Rao')->assertDontSee('Mei Wong')->assertSee('noindex', false);
        $this->get('/explore/coaches?types[]=private')->assertSeeInOrder(['Sam Moss', 'Haven’t told us yet', 'Dev Rao'])->assertDontSee('Mei Wong');
        $this->get('/explore/coaches?types[]=private&unknown=0')->assertSee('Sam Moss')->assertDontSee('Dev Rao');
        $this->get('/explore/coaches?types[]=clinic&unknown=0')->assertSee('Mei Wong')->assertDontSee('Sam Moss');
        $this->get('/explore/coaches?wwcc=1&unknown=0')->assertSee('Mei Wong')->assertDontSee('Sam Moss')->assertDontSee('Dev Rao');
        $this->get('/explore/coaches?accreditation[]=pa2&unknown=0')->assertSee('1 coach')->assertSee('Sam Moss');
        $this->get('/explore/coaches?sort=price')->assertSeeInOrder(['Mei Wong', 'Sam Moss', 'Dev Rao']);
        $this->get('/explore/coaches?levels[]=open&types[]=clinic&unknown=0')->assertSee('No coaches match those filters');
        // A suburb in a state nobody is listed in yet: say we're adding them there, not "no match".
        Locality::create(['postcode' => '5000', 'suburb' => 'ADELAIDE', 'state' => 'SA', 'latitude' => -34.928, 'longitude' => 138.6]);
        $this->get('/explore/coaches?near=Adelaide')->assertSee('We’re adding coaches in South Australia now')->assertDontSee('No coaches match those filters');
        // Words that aren't a suburb and match nobody are just no match.
        $this->get('/explore/coaches?near=nowhereville')->assertSee('No coaches match those filters')->assertDontSee('We’re adding coaches');

        // Near a suburb or postcode: picks its state and measures from it.
        $this->get('/explore/coaches?near=eltham')->assertSee('value="Eltham 3095"', false)->assertSee('coach in Victoria')
            ->assertSee('How far from Eltham')->assertSee('0.0')->assertSee('Sam Moss');
        $this->get('/explore/coaches?near=3095&distance=5')->assertSee('Sam Moss')->assertSee('within 5 km of Eltham');
        $this->get('/explore/coaches?near=Victoria')->assertSee('coach in Victoria');
        // Words that aren't a suburb: a venue they coach at. The old ?where= still works.
        $this->get('/explore/coaches?near=pickledome')->assertSee('Dev Rao')->assertDontSee('Sam Moss')->assertSee('We don’t know a suburb called');
        $this->get('/explore/coaches?where=eltham')->assertSee('Sam Moss');
        // Near me: by their suburb, or by a venue they coach at. Mei can't be placed, so she's "not sure".
        $this->get('/explore/coaches?lat=-35.4104&lng=149.1294&distance=5&unknown=0')->assertSee('Dev Rao')->assertDontSee('Sam Moss')->assertDontSee('Mei Wong');
    }

    public function test_tell_us_about_a_coach(): void
    {
        $this->get(route('reports.create', ['kind' => 'new_coach']))->assertOk()->assertSee('A coach we’ve missed');
        $this->post(route('reports.store'), ['kind' => 'new_coach', 'state' => 'VIC', 'area' => 'Thornbury', 'details' => 'Jo Lee coaches at Darebin, jo@lee.au'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('listing_reports', ['kind' => 'new_coach', 'state' => 'VIC', 'area' => 'Thornbury']);
    }

    public function test_the_home_page_shows_listed_coaches_only(): void
    {
        $this->get('/')->assertOk()->assertDontSee('Sam Moss')->assertSee('List yourself as a coach');

        $this->coach(['first_name' => 'Sam', 'last_name' => 'Moss', 'suburb' => 'Eltham', 'state' => 'VIC', 'levels' => ['beginner'], 'rate_cents' => 7000]);
        Coach::create(['first_name' => 'Draft', 'last_name' => 'Coach', 'state' => 'VIC']);

        $this->get('/')->assertSee('Sam Moss')->assertSee('Eltham, VIC')->assertSee('From $70 an hour')->assertDontSee('Draft Coach');
        $this->get('/explore/coaches')->assertDontSee('We’re adding coaches in Australia now');
        Coach::query()->update(['status' => 'hidden']);
        $this->get('/explore/coaches')->assertSee('0 coaches listed yet')->assertSee('We’re adding coaches in Australia now')->assertSee('How results will look');
    }

    public function test_empty_directory(): void
    {
        Club::query()->update(['status' => 'draft']);
        Venue::query()->update(['status' => 'draft']);

        $this->get('/play')->assertOk()->assertSee('No clubs listed yet.')->assertSee('Check back soon');
    }
}
