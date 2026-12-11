<?php

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Faq;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ForClubsTest extends TestCase
{
    use RefreshDatabase;

    public function test_clubs_find_the_page_and_the_way_to_claim(): void
    {
        // The header link and the home page section both lead to it.
        $this->get('/')->assertOk()
            ->assertSee('href="'.url('/for-clubs').'"', false)
            ->assertDontSee('href="'.url('/#for-clubs').'"', false);

        $this->get('/for-clubs')->assertOk()
            ->assertSee('Run a club or venue? Make your page your own.')
            ->assertSee('How claiming works')
            ->assertSee('What you can change')
            ->assertSee('Claim your club')
            ->assertSee('action="'.route('explore.clubs').'"', false)
            ->assertSee('href="'.route('login').'"', false);

        // The search on the page lands on the clubs list, filtered.
        Club::create(['name' => 'Banyule Pickleball Club', 'suburb' => 'Greensborough', 'state' => 'VIC', 'record_status' => 'checked', 'status' => 'published']);
        $this->get(route('explore.clubs', ['q' => 'Banyule']))->assertOk()->assertSee('Banyule Pickleball Club');
    }

    public function test_someone_who_runs_a_club_is_sent_to_their_listings(): void
    {
        $club = Club::create(['name' => 'Banyule Pickleball Club', 'state' => 'VIC', 'record_status' => 'checked', 'status' => 'published']);
        $sam = User::factory()->create();
        $club->listingRoles()->create(['user_id' => $sam->id, 'role' => 'admin']);

        $this->actingAs($sam)->get('/for-clubs')->assertOk()
            ->assertSee('Your listings')
            ->assertSee('You look after Banyule Pickleball Club')
            ->assertDontSee('Ready to look after your page?');

        // Signed in without a listing: the claim buttons, no sign in prompt.
        $this->actingAs(User::factory()->create())->get('/for-clubs')
            ->assertSee('Claim your club')->assertDontSee('Already look after a page?');
    }

    public function test_the_questions_on_both_pages_come_from_content_faqs(): void
    {
        // Added by the migration, each to its own page, and shown once (not again at the foot).
        $this->get('/for-clubs')->assertOk()
            ->assertSee('Questions clubs ask')
            ->assertSee('Claiming your page and keeping it up to date is free.')
            ->assertDontSee('Listing yourself as a coach is free.')
            ->assertDontSee('Common questions');
        $this->get('/for-coaches')->assertOk()
            ->assertSee('Questions coaches ask')
            ->assertSee('Listing yourself as a coach is free.')
            ->assertDontSee('Claiming your page and keeping it up to date is free.');

        // Staff edit them in the dashboard and the page follows.
        $faq = Faq::where('question', 'Does it cost anything?')->whereJsonContains('pages', 'for-clubs')->sole();
        $faq->update(['answer' => 'Nothing at all, now or later.']);
        $this->get('/for-clubs')->assertSee('Nothing at all, now or later.')->assertDontSee('keeping it up to date is free');

        // With none published, the heading goes too.
        Faq::whereJsonContains('pages', 'for-clubs')->get()->each->update(['published' => false]);
        $this->get('/for-clubs')->assertOk()->assertDontSee('Questions clubs ask');
    }
}
