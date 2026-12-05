<?php

namespace Tests\Feature;

use App\Models\Faq;
use App\Models\MenuItem;
use App\Models\PageText;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteContentTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create()->assignRole(Role::SUPER_ADMIN);
    }

    /** Someone with only the given permissions. */
    private function userWho(string ...$permissions): User
    {
        $role = Role::create(['name' => 'Test '.uniqid(), 'guard_name' => 'web']);
        $role->givePermissionTo(['dashboard.view', ...$permissions]);

        return User::factory()->create()->assignRole($role);
    }

    // Pages

    public function test_page_text_can_be_changed_and_put_back(): void
    {
        $this->get('/')->assertSee('Your home for pickleball.');

        $this->actingAs($this->admin)->get('/admin/pages')->assertOk()->assertSee('Home')->assertSee('Footer');
        $this->get('/admin/pages/home')->assertOk()->assertSee('Line above the heading');

        $this->put('/admin/pages/home', ['texts' => ['title' => 'Play more pickleball.', 'intro' => 'Find a game this week.']])
            ->assertSessionHas('status', 'Saved. The page shows the new text now.');
        $this->get('/')->assertSee('Play more pickleball.')->assertSee('Find a game this week.')->assertDontSee('Your home for pickleball.</h1>', false);
        $this->assertSame(2, PageText::count());

        // Blank, or the same as the built-in wording, removes the change.
        $this->put('/admin/pages/home', ['texts' => ['title' => '', 'intro' => 'Find a club to play with, a court near you, or a coach to lift your game.']]);
        $this->assertSame(0, PageText::count());
        $this->get('/')->assertSee('Your home for pickleball.');

        $this->put('/admin/pages/footer', ['texts' => ['tagline' => 'Australia plays here.']]);
        $this->get('/explore/clubs')->assertSee('Australia plays here.');

        $this->put('/admin/pages/home', ['texts' => ['title' => str_repeat('x', 161)]])->assertSessionHasErrors('texts.title');
        $this->get('/admin/pages/nowhere')->assertNotFound();
    }

    public function test_page_text_needs_its_permission(): void
    {
        $this->actingAs($this->userWho('pages.view'));
        $this->get('/admin/pages/home')->assertOk()->assertSee('needs the “Change the text on site pages” permission', false);
        $this->put('/admin/pages/home', ['texts' => ['title' => 'Nope']])->assertForbidden();

        $this->actingAs($this->userWho('menus.view'))->get('/admin/pages')->assertForbidden();
    }

    // Menus

    public function test_the_header_and_footer_come_from_the_menus(): void
    {
        $this->get('/explore/clubs')->assertOk()
            ->assertSeeInOrder(['Find play', 'Clubs', 'Coaches', 'Calendar', 'Learn', 'Gear'])
            ->assertSee('aria-current="page" >Clubs</a>', false)
            ->assertSeeInOrder(['Play', 'Courts', 'Sessions', 'Help', 'Terms']);

        // "Find play" also lights up on the venue list.
        $this->get('/explore/venues')->assertSee('aria-current="page" >Find play</a>', false);
    }

    public function test_menu_links_can_be_added_edited_moved_hidden_and_reset(): void
    {
        $this->actingAs($this->admin)->get('/admin/menus')->assertOk()->assertSee('Find play');

        $this->post('/admin/menus', ['menu' => 'main', 'label' => 'Shop', 'url' => 'https://shop.example.com', 'new_tab' => '1', 'visible' => '1'])
            ->assertRedirect('/admin/menus?menu=main');
        $shop = MenuItem::where('label', 'Shop')->firstOrFail();
        $this->get('/')->assertSeeInOrder(['href="https://shop.example.com"', 'target="_blank" rel="noopener"', 'Shop</a>'], false);

        // Up one place, past Gear.
        $this->post("/admin/menus/{$shop->id}/move", ['direction' => 'up']);
        $this->get('/')->assertSeeInOrder(['Learn', 'Shop', 'Gear']);

        $this->put("/admin/menus/{$shop->id}", ['label' => 'Store', 'url' => '/store', 'new_tab' => '0', 'visible' => '0']);
        $this->get('/')->assertDontSee('Store</a>', false);
        $this->assertFalse($shop->fresh()->visible);

        // A footer link needs a column; a new column is just a heading.
        $help = MenuItem::where('menu', 'footer')->where('label', 'Help')->firstOrFail();
        $this->post('/admin/menus', ['menu' => 'footer', 'parent_id' => $help->id, 'label' => 'Accessibility', 'url' => '/accessibility']);
        $this->post('/admin/menus', ['menu' => 'footer', 'parent_id' => '', 'label' => 'Follow us']);
        $this->get('/')->assertSeeInOrder(['Help', 'Accessibility', 'Follow us']);

        $this->post('/admin/menus', ['menu' => 'main', 'label' => 'Bad', 'url' => 'javascript:alert(1)'])->assertSessionHasErrors('url');
        $this->post('/admin/menus', ['menu' => 'main', 'label' => 'No link'])->assertSessionHasErrors('url');

        $this->delete("/admin/menus/{$help->id}");
        $this->assertNull(MenuItem::where('label', 'Accessibility')->first());

        $this->post('/admin/menus/reset/main');
        $this->assertSame(['Find play', 'Clubs', 'Coaches', 'Calendar', 'Learn', 'Gear'], MenuItem::where('menu', 'main')->orderBy('position')->pluck('label')->all());
    }

    public function test_menus_need_their_permission(): void
    {
        $this->actingAs($this->userWho('menus.view'));
        $this->get('/admin/menus')->assertOk()->assertDontSee('Add a link');
        $this->post('/admin/menus', ['menu' => 'main', 'label' => 'Shop', 'url' => '/shop'])->assertForbidden();
    }

    // FAQs

    public function test_faqs_show_on_their_pages_with_structured_data(): void
    {
        $this->actingAs($this->admin)->post('/admin/faqs', [
            'question' => 'Can I bring a friend?',
            'answer' => "Yes. Most clubs welcome guests.\n\nBring water.",
            'pages' => "https://example.com/explore/clubs/\nplay/*",
            'published' => '1',
        ])->assertSessionHas('status');

        // The migrations already add two questions for the location pages.
        $faq = Faq::firstWhere('question', 'Can I bring a friend?');
        $this->assertSame(['explore/clubs', 'play/*'], $faq->pages);

        $this->get('/explore/clubs')->assertOk()
            ->assertSee('Common questions')->assertSee('Can I bring a friend?')
            ->assertSee('<p>Yes. Most clubs welcome guests.</p>', false)
            ->assertSee('"@type":"FAQPage"', false);
        $this->get('/explore/coaches')->assertDontSee('Can I bring a friend?');
        $this->get('/')->assertDontSee('Can I bring a friend?');

        // Hidden ones don't show.
        $this->put("/admin/faqs/{$faq->id}", ['question' => $faq->question, 'answer' => $faq->answer, 'pages' => 'explore/clubs', 'published' => '0']);
        $this->get('/explore/clubs')->assertDontSee('Can I bring a friend?');

        $this->post('/admin/faqs', ['question' => 'Q', 'answer' => 'A', 'pages' => 'admin/users'])->assertSessionHasErrors('pages');
        $this->post('/admin/faqs', ['question' => 'Q', 'answer' => 'A', 'pages' => ''])->assertSessionHasErrors('pages');
    }

    public function test_faq_patterns(): void
    {
        $this->assertTrue(Faq::matches(['/'], '/'));
        $this->assertFalse(Faq::matches(['/'], 'play'));
        $this->assertTrue(Faq::matches(['play/*'], 'play/vic/melbourne'));
        $this->assertFalse(Faq::matches(['play/*'], 'play'));
        $this->assertTrue(Faq::matches(['play', 'play/*'], 'play'));
        $this->assertTrue(Faq::matches(['*'], 'explore/coaches'));
        $this->assertFalse(Faq::matches(['explore/clubs'], 'explore/clubs/sunshine-club'));
    }

    public function test_auto_fills(): void
    {
        $fills = ['place' => 'Banyule', 'venues' => '3 venues', 'free' => null];

        $this->assertSame('Banyule has 3 venues.', Faq::fillIn('{place} has {venues}.', $fills));
        // A bracketed part drops out without data; outside brackets the question can't be answered.
        $this->assertSame('Yes, at 3 venues.', Faq::fillIn('Yes, at {venues}.[ {free} are free.]', $fills));
        $this->assertNull(Faq::fillIn('{free} are free.', $fills));
        $this->assertNull(Faq::fillIn('{place}', []));
        // Ordinary text, brackets and braces included, is left alone.
        $this->assertSame('Bring [optional] water {really}.', Faq::fillIn('Bring [optional] water {really}.', $fills));
    }

    public function test_auto_fills_are_checked_on_save(): void
    {
        $this->actingAs($this->admin);

        $this->post('/admin/faqs', ['question' => 'Q', 'answer' => 'There are {courts}.', 'pages' => 'play/*'])
            ->assertSessionHasErrors(['answer' => 'There’s no auto-fill called {courts}. You can use {place}, {venues}, {highlights}, {indoor}, {largest}, {price}, {outdoor} and {free}.']);
        $this->post('/admin/faqs', ['question' => 'Courts in {place}?', 'answer' => 'Yes.', 'pages' => "play/*\nexplore/clubs"])
            ->assertSessionHasErrors('pages');

        $this->post('/admin/faqs', ['question' => 'Courts in {place}?', 'answer' => '{place} has {venues}.', 'pages' => 'play/vic/*', 'published' => '1'])
            ->assertSessionHasNoErrors();
    }

    public function test_a_page_with_its_own_faq_gets_one_faq_block_in_its_data(): void
    {
        $schema = Faq::addToSchema([['@type' => 'FAQPage', 'mainEntity' => [['@type' => 'Question', 'name' => 'Theirs']]]], [['question' => 'Ours', 'answer' => 'Yes']]);

        $this->assertCount(1, $schema);
        $this->assertSame(['Theirs', 'Ours'], array_column($schema[0]['mainEntity'], 'name'));
    }

    public function test_faqs_are_ordered_and_need_their_permissions(): void
    {
        $first = Faq::create(['question' => 'First?', 'answer' => 'A', 'pages' => ['/'], 'position' => 0]);
        Faq::create(['question' => 'Second?', 'answer' => 'B', 'pages' => ['/'], 'position' => 1]);

        $this->actingAs($this->admin)->post("/admin/faqs/{$first->id}/move", ['direction' => 'down']);
        $this->get('/')->assertSeeInOrder(['Second?', 'First?']);

        $this->actingAs($this->userWho('faqs.view', 'faqs.update'));
        $this->get('/admin/faqs')->assertOk()->assertDontSee('Add an FAQ');
        $this->post('/admin/faqs', ['question' => 'Q', 'answer' => 'A', 'pages' => '/'])->assertForbidden();
        $this->delete("/admin/faqs/{$first->id}")->assertForbidden();
    }

    public function test_the_sidebar_shows_only_the_content_screens_you_can_use(): void
    {
        $this->actingAs($this->userWho('faqs.view'))->get('/admin/faqs')->assertOk()
            ->assertSee('href="'.route('admin.faqs').'"', false)
            ->assertDontSee('href="'.route('admin.menus').'"', false)
            ->assertDontSee('href="'.route('admin.pages').'"', false);

        $this->assertTrue(Permission::where('name', 'menus.update')->exists());
    }
}
