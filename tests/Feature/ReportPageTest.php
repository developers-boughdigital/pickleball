<?php

namespace Tests\Feature;

use App\Models\ListingReport;
use App\Models\MenuItem;
use App\Models\Venue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** /report: "Report a mistake" from the footer and the Contact page, with a page of its own. */
class ReportPageTest extends TestCase
{
    use RefreshDatabase;

    private Venue $venue;

    protected function setUp(): void
    {
        parent::setUp();

        $this->venue = Venue::create(['name' => 'Greensborough Leisure', 'suburb' => 'Greensborough', 'postcode' => '3088', 'state' => 'VIC', 'record_status' => 'checked', 'status' => 'published']);
    }

    public function test_the_page_explains_itself_and_lists_the_venues(): void
    {
        $this->get('/report')->assertOk()
            ->assertSee('Report a mistake or a missing court')
            ->assertSee('Something on a venue’s page is wrong')
            ->assertSee('A court is missing')
            ->assertSee('What happens next')
            ->assertSee('<option value="Greensborough Leisure, Greensborough VIC">', false);

        // A link can say which venue, or that a court is missing.
        $this->get('/report?venue='.$this->venue->slug)->assertOk()->assertSee('value="Greensborough Leisure, Greensborough VIC"', false);
        $this->get('/report?kind=new_court')->assertOk()->assertSee('value="new_court" x-model="kind" required checked', false);
    }

    public function test_a_wrong_detail_on_a_listed_venue_is_linked_to_it(): void
    {
        $this->from('/report')->post('/reports', [
            'kind' => 'incorrect_details', 'venue' => $this->venue->slug, 'venue_name' => 'Greensborough Leisure, Greensborough VIC',
            'details' => 'The Tuesday session now starts at 7pm.',
        ])->assertRedirect('/report#tell-us')->assertSessionHas('report_sent');

        $report = ListingReport::sole();
        $this->assertTrue($report->reportable->is($this->venue));
        $this->assertNull($report->area);
        // The thank-you shows once, on the page they come back to.
        $this->get('/report')->assertSee('Thanks, we’ve got it.')->assertSee('Tell us something else');
        $this->get('/report')->assertDontSee('Thanks, we’ve got it.');
    }

    public function test_a_venue_that_isnt_listed_is_kept_as_typed(): void
    {
        $this->from('/report')->post('/reports', ['kind' => 'incorrect_details', 'venue_name' => 'Kew Rec Centre', 'details' => 'It has 4 courts now, not 2.']);

        $report = ListingReport::sole();
        $this->assertNull($report->reportable_id);
        $this->assertSame('Kew Rec Centre', $report->area);
    }

    public function test_a_missing_court_keeps_where_it_is(): void
    {
        $this->from('/report')->post('/reports', ['kind' => 'new_court', 'state' => 'VIC', 'area' => 'Kangaroo Ground', 'details' => '2 courts at the oval'])
            ->assertSessionHas('report_sent');

        $this->assertDatabaseHas('listing_reports', ['kind' => 'new_court', 'state' => 'VIC', 'area' => 'Kangaroo Ground', 'reportable_id' => null]);

        // Nothing chosen, nothing sent.
        $this->from('/report')->post('/reports', ['details' => 'Something'])->assertSessionHasErrors('kind');
        $this->assertSame(1, ListingReport::count());
    }

    public function test_the_footer_and_contact_page_link_here(): void
    {
        MenuItem::restoreDefaults('footer');

        $this->get('/contact')->assertOk()->assertSee('href="'.route('reports.create').'"', false)->assertDontSee('#tell-us', false);
        $this->get('/report')->assertSee('href="'.url('/report').'"', false);
    }
}
