<?php

namespace Tests\Feature;

use App\Models\Paddle;
use App\Models\PaddleBrand;
use App\Models\PaddleGuide;
use App\Models\PaddleReview;
use App\Models\PaddleShop;
use App\Models\Role;
use App\Models\User;
use App\Support\Gear\PaddleFinder;
use Database\Seeders\GearExamplesSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

/** /gear: the Paddle Finder, paddle reviews, best-paddles guides and the Gear admin. */
class GearTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The design's example paddles, published so the public pages show them.
        $this->seed(GearExamplesSeeder::class);
        Paddle::query()->update(['status' => 'published']);
        PaddleGuide::query()->update(['status' => 'published', 'published_at' => now()]);
    }

    public function test_the_finder_reads_how_someone_describes_their_game(): void
    {
        $finder = PaddleFinder::fromRequest(Request::create('/', 'GET', [
            'q' => 'New to pickleball, I want power from the back but quick hands at the kitchen. Mostly doubles, under $250, in VIC.',
        ]));

        $this->assertSame('new', $finder->answers['level']);
        $this->assertEqualsCanonicalizing(['power', 'hand_speed'], $finder->answers['more']);
        $this->assertSame('doubles', $finder->answers['format']);
        $this->assertSame(25000, $finder->answers['max']);
        $this->assertSame('VIC', $finder->answers['state']);
    }

    public function test_the_landing_page_and_live_count(): void
    {
        $this->get('/gear')->assertOk()
            ->assertSee('Which paddle should I buy?')
            ->assertSee('Is the Paddle Finder free?')
            ->assertSee('aria-current="page"', false)
            ->assertDontSee('Coming soon');

        $this->getJson('/gear/paddle-finder/count?budget=under-100')->assertOk()
            ->assertJson(['count' => 3]);
    }

    public function test_the_hero_numbers_show_even_at_zero(): void
    {
        Paddle::query()->update(['status' => 'draft']);

        $this->get('/gear')->assertOk()
            ->assertSeeInOrder(['Paddles reviewed', '0', 'Brands', '0', 'Retailers', '0', 'Players matched', '0']);
    }

    public function test_results_rank_the_paddles_and_stay_out_of_search(): void
    {
        $this->get('/gear/paddle-finder/results?more[]=spin&budget=up-to-250')->assertOk()
            ->assertSee('content="noindex', false)
            ->assertSee('Our pick for you')
            ->assertSeeInOrder(['Our pick for you', 'JOOLA Graf Edge 16mm', 'Our pick against the next two']);

        // Over budget: nothing under $50 is sold.
        $this->get('/gear/paddle-finder/results?max=50')->assertOk()->assertDontSee('Our pick for you');
    }

    public function test_a_paddle_review_shows_scores_prices_and_who_it_suits(): void
    {
        $this->get('/gear/paddles/six-zero-quartz')->assertOk()
            ->assertSee('Six Zero Quartz review')
            ->assertSeeInOrder(['TennisGear', '$79.99', 'Six Zero', 'Brand’s own store', '$99.99'])
            ->assertSee('Code DINK10: 10% off')
            ->assertSee('Great for you if')
            ->assertSee('"@type":"Product"', false);
    }

    public function test_drafts_are_only_for_the_gear_team(): void
    {
        Paddle::where('slug', 'six-zero-quartz')->update(['status' => 'draft']);

        $this->get('/gear/paddles/six-zero-quartz')->assertNotFound();
        $this->get('/gear/paddles')->assertOk()->assertDontSee('Six Zero Quartz');

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole(Role::SUPER_ADMIN))
            ->get('/gear/paddles/six-zero-quartz')->assertOk()->assertSee('Draft preview');
    }

    public function test_a_guide_lists_its_paddles_in_order(): void
    {
        $this->get('/gear/best/beginners-on-a-budget')->assertOk()
            ->assertSee('Quick picks')
            ->assertSeeInOrder(['1. Six Zero Quartz: best overall', '2. JOOLA Agassi Edge 16mm', '3. JOOLA Graf Edge 16mm'])
            ->assertSee('+ 1 more');

        $this->get('/gear/best')->assertOk()->assertSee('Best paddles for a beginner');
        $this->get('/sitemaps/gear.xml')->assertOk()->assertSee(url('/gear/best/beginners-on-a-budget'));
    }

    public function test_players_must_sign_in_to_ask_or_review_and_nothing_shows_until_checked(): void
    {
        $paddle = Paddle::where('slug', 'six-zero-quartz')->first();

        $this->post("/gear/paddles/{$paddle->slug}/questions", ['question' => 'Does it suit a two-handed backhand?'])->assertRedirect('/login');

        $player = User::factory()->create();
        $this->actingAs($player)->post("/gear/paddles/{$paddle->slug}/questions", ['question' => 'Does it suit a two-handed backhand?'])
            ->assertRedirect($paddle->url().'#questions');
        $this->actingAs($player)->post("/gear/paddles/{$paddle->slug}/reviews", [
            'level' => 'beginner', 'used_for' => 'months', 'state' => 'VIC', 'rating' => 4,
            'body' => 'Light and quick at the kitchen. Took a few weeks to get used to the drives.',
        ])->assertRedirect($paddle->url().'#reviews');

        $this->get($paddle->url())->assertDontSee('Does it suit a two-handed backhand?')->assertDontSee('Took a few weeks');

        PaddleReview::query()->update(['published' => true]);
        $this->get($paddle->url())->assertSee('Took a few weeks');
    }

    public function test_the_gear_admin_needs_permission(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->actingAs(User::factory()->create()->assignRole('Editor'))->get('/admin/gear/paddles')->assertForbidden();

        $admin = User::factory()->create()->assignRole(Role::SUPER_ADMIN);
        $this->actingAs($admin);
        foreach (['/admin/gear/paddles', '/admin/gear/paddles/create', '/admin/gear/paddles/six-zero-quartz/edit', '/admin/gear/guides',
            '/admin/gear/guides/beginners-on-a-budget/edit', '/admin/gear/brands', '/admin/gear/inbox'] as $page) {
            $this->get($page)->assertOk();
        }

        $brand = PaddleBrand::where('name', 'Six Zero')->first();
        $this->post('/admin/gear/paddles', [
            'brand_id' => $brand->id, 'name' => 'Citrine', 'status' => 'draft', 'weight_g' => 230, 'core_mm' => 14, 'face' => 'carbon', 'shape' => 'elongated',
            'levels' => ['intermediate'], 'pros' => "Big drives\nStable", 'faqs' => "Is it heavy?\nA little, at 230 g.",
        ])->assertRedirect('/admin/gear/paddles/six-zero-citrine/edit');

        $paddle = Paddle::where('slug', 'six-zero-citrine')->first();
        $this->assertSame(['Big drives', 'Stable'], $paddle->pros);
        $this->assertSame([['question' => 'Is it heavy?', 'answer' => 'A little, at 230 g.']], $paddle->faqs);
        // Blank scores come from the specs: heavier, thinner core and elongated all add power.
        $this->assertGreaterThan(6, $paddle->score_power);

        $shop = PaddleShop::where('name', 'TennisGear')->first();
        $this->post("/admin/gear/paddles/{$paddle->slug}/prices", ['shop_id' => $shop->id, 'price' => '129.95', 'url' => 'https://example.com/citrine', 'in_stock' => '1'])
            ->assertRedirect();
        $this->assertSame(12995, $paddle->prices()->first()->price_cents);
    }
}
