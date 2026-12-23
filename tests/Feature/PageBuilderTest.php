<?php

namespace Tests\Feature;

use App\Models\PageLayout;
use App\Models\Role;
use App\Models\User;
use App\Support\PageBuilder\Sanitizer;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PageBuilderTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create()->assignRole(Role::SUPER_ADMIN);
    }

    private function saveLayout(string $page, string $html, bool $publish = false, string $css = '')
    {
        return $this->actingAs($this->admin)->putJson("/admin/pages/{$page}/build", [
            'project' => ['pages' => [['component' => 'saved by the test']]],
            'html' => $html,
            'css' => $css,
            'publish' => $publish,
        ]);
    }

    public function test_visitors_see_the_built_in_page_until_a_layout_is_published(): void
    {
        $layout = '<section class="site-wrap"><h2>Hello from the builder</h2></section><div data-live-block="levels"></div><div data-live-block="promise"></div>';

        $this->saveLayout('home', $layout)->assertOk()->assertJson(['message' => 'Draft saved. Visitors still see the published page.']);
        auth()->logout();
        $this->get('/')->assertOk()->assertSee('This week on court')->assertDontSee('Hello from the builder');

        // Whoever can open the builder can look at the draft on the real page.
        $this->actingAs($this->admin)->get('/?layout=draft')->assertOk()
            ->assertSeeInOrder(['Previewing the draft layout', 'Hello from the builder', 'Every game is sorted by level', 'You can turn up knowing nobody'])
            ->assertDontSee('This week on court');

        $this->saveLayout('home', $layout, publish: true)->assertOk()->assertJson(['message' => 'Published. Visitors see the new layout now.']);
        auth()->logout();
        $this->get('/')->assertOk()
            ->assertSeeInOrder(['Hello from the builder', 'Every game is sorted by level', 'You can turn up knowing nobody'])
            ->assertDontSee('This week on court')
            ->assertDontSee('Previewing the draft layout')
            ->assertDontSee('<!--block:', false);
        // Visitors can't ask for the draft.
        $this->get('/?layout=draft')->assertDontSee('Previewing the draft layout');
    }

    public function test_the_builder_reads_each_block_from_the_real_page(): void
    {
        $this->actingAs($this->admin)->get('/?builder=blocks')->assertOk()
            ->assertSeeInOrder(['<!--block:hero|Hero and search|', '<!--block:week|This week on court|this week’s sessions-->', '<!--/block:promise-->'], false);

        // A page that isn't split up is one block.
        $this->get('/explore/coaches?builder=blocks')->assertOk()->assertSee('<!--block:content|Page content|', false);

        auth()->logout();
        $this->get('/?builder=blocks')->assertOk()->assertDontSee('<!--block:', false);
    }

    public function test_a_page_without_parts_keeps_its_content_in_one_live_block(): void
    {
        $this->saveLayout('coaches', '<p>Above the coaches</p><div data-live-block="content"></div><p>Below the coaches</p>', publish: true);

        auth()->logout();
        $this->get('/explore/coaches')->assertOk()->assertSeeInOrder(['Above the coaches', 'Know a coach we’ve missed?', 'Below the coaches']);
    }

    public function test_layouts_are_cleaned_when_saved(): void
    {
        $this->saveLayout('home', implode('', [
            '<script>alert(1)</script>',
            '<p onclick="steal()" style="color:red;background:url(javascript:alert(1))">Hi</p>',
            '<a href="javascript:alert(1)" target="_blank">Bad link</a><a href="/play">Good link</a>',
            '<a href="java&#9;script:alert(1)">Tab trick</a>',
            '<iframe src="https://evil.example/x"></iframe><iframe src="https://www.youtube-nocookie.com/embed/abc"></iframe>',
            '<img src="data:image/svg+xml;base64,PHN2Zz4=" alt="x"><img src="/images/ok.webp" alt="ok">',
            '<div data-live-block="week"><p>whatever was inside</p></div>',
            '<div data-live-block="../../etc"></div>',
            // Only search forms that stay on the site.
            '<form method="POST" action="/login"><input name="password"></form>',
            '<form action="https://evil.example/collect"><input name="email"></form>',
            '<form action="/play/find" method="get"><input name="q"><button>Search</button></form>',
            // Alpine runs on public pages, so its attributes are code.
            '<div x-data="{ a: fetch(1) }" @click="steal()" :class="x" x-init="go()" class="keep">Alpine</div>',
            // Icons stay; anything in an <svg> that can load or run something goes.
            '<svg viewBox="0 0 24 24"><path d="M1 1h2"/><use href="https://evil.example/s.svg#a"/><foreignObject><p>x</p></foreignObject></svg>',
        ]), css: '@import url(evil.css); #a { color: red; background: url("javascript:alert(1)") } </style><script>');

        $layout = PageLayout::firstWhere('key', 'home');
        $html = $layout->draft_html;

        $this->assertStringNotContainsString('script', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringNotContainsString('evil.example', $html);
        $this->assertStringNotContainsString('password', $html);
        $this->assertStringNotContainsString('data:image', $html);
        $this->assertStringNotContainsString('etc', $html);
        $this->assertStringContainsString('<form action="/play/find" method="get"><input name="q"><button>Search</button></form>', $html);
        $this->assertStringContainsString('<div class="keep">Alpine</div>', $html);
        // libxml writes viewbox in lower case; browsers put SVG attribute names back as they parse.
        $this->assertStringContainsString('<svg viewbox="0 0 24 24"><path d="M1 1h2"></path></svg>', $html);
        $this->assertStringContainsString('style="color:red;background:none"', $html);
        $this->assertStringContainsString('<a href="/play">Good link</a>', $html);
        $this->assertStringContainsString('<a target="_blank" rel="noopener">Bad link</a>', $html);
        $this->assertStringContainsString('youtube-nocookie.com/embed/abc', $html);
        $this->assertStringContainsString('<img src="/images/ok.webp" alt="ok">', $html);
        $this->assertStringContainsString('<div data-live-block="week"></div>', $html);

        // Without "<" nothing can close the <style> tag the CSS goes in.
        $this->assertSame('#a { color: red; background: none } /style>script>', $layout->draft_css);
        $this->assertSame('', Sanitizer::html('<script>only</script>'));
    }

    public function test_a_built_in_page_can_go_back_to_its_design(): void
    {
        $this->saveLayout('home', '<p>Short lived</p>', publish: true);
        $this->get('/')->assertSee('Short lived');

        $this->delete('/admin/pages/home/build')->assertRedirect('/admin/pages')->assertSessionHas('status', 'Home is back to its built-in design.');
        $this->assertSame(0, PageLayout::count());
        $this->get('/')->assertDontSee('Short lived')->assertSee('This week on court');
    }

    public function test_new_pages_are_made_in_the_builder(): void
    {
        $this->actingAs($this->admin)->get('/admin/pages')->assertOk()->assertSee('Page layouts')->assertSee('Club page')->assertSee('Built-in design');

        $this->post('/admin/pages', ['title' => 'About us', 'path' => '/About-Us/', 'description' => 'Who runs the site.'])
            ->assertRedirect('/admin/pages/page-about-us/build');
        $this->get('/admin/pages/page-about-us/build')->assertOk()->assertSee('Build: About us', false)->assertSee('builder-config', false);

        // Not published: only the builder's people can see it, as a draft.
        auth()->logout();
        $this->get('/about-us')->assertNotFound();
        $this->saveLayout('page-about-us', '<h1>We play every week</h1>');
        $this->get('/about-us?layout=draft')->assertOk()->assertSee('We play every week')->assertSee('<title>About us', false);

        $this->saveLayout('page-about-us', '<h1>We play every week</h1>', publish: true);
        auth()->logout();
        $this->get('/about-us')->assertOk()->assertSee('We play every week')->assertSee('Who runs the site.');
        $this->get('/sitemaps/pages.xml')->assertOk()->assertSee(url('/about-us'));

        // Addresses other pages already use, or that aren't an address.
        $this->actingAs($this->admin);
        foreach (['play', 'explore', 'calendar', 'build', 'admin', 'about-us', 'about us'] as $taken) {
            $this->post('/admin/pages', ['title' => 'Clash', 'path' => $taken])->assertSessionHasErrors('path');
        }

        $this->delete('/admin/pages/page-about-us')->assertRedirect('/admin/pages');
        $this->get('/about-us')->assertNotFound();
        $this->get('/no-such-page')->assertNotFound();
    }

    public function test_viewers_can_look_but_not_change(): void
    {
        $role = Role::create(['name' => 'Page viewer', 'guard_name' => 'web']);
        $role->givePermissionTo(['dashboard.view', 'pages.view']);
        $viewer = User::factory()->create()->assignRole($role);

        $this->actingAs($viewer)->get('/admin/pages/home/build')->assertOk()->assertDontSee('data-publish', false);
        $this->putJson('/admin/pages/home/build', ['project' => ['x' => 1], 'html' => '<p>x</p>'])->assertForbidden();
        $this->post('/admin/pages', ['title' => 'Nope', 'path' => 'nope'])->assertForbidden();
        $this->get('/admin/pages/nowhere/build')->assertNotFound();
    }

    public function test_site_features_are_blocks_with_settings_and_show_for_real(): void
    {
        // The builder is told which features it can offer, with their settings.
        $features = $this->actingAs($this->admin)->get('/admin/pages/home/build')->assertOk()->viewData('features');
        $contact = collect($features)->firstWhere('name', 'contact-form');
        $this->assertSame(['contact' => 'Contact us'], $contact['settings'][0]['options']);

        // Its canvas shows the real thing.
        $this->get('/admin/pages/preview?code='.urlencode('[contact-form id="contact"]'))->assertOk()->assertSee('id="form-contact"', false);
        $this->get('/admin/pages/preview?code=not-a-code')->assertSessionHasErrors('code');

        // Saved as a marked shortcode; visitors get the form.
        $this->saveLayout('home', '<section><h2>Talk to us</h2><div data-feature="contact-form">[contact-form id="contact"]</div></section>', publish: true)->assertOk();
        $this->assertStringContainsString('<div data-feature="contact-form">[contact-form id="contact"]</div>', PageLayout::firstWhere('key', 'home')->html);
        auth()->logout();
        $this->get('/')->assertOk()->assertSee('Talk to us')->assertSee('id="form-contact"', false)->assertDontSee('[contact-form');
        $this->get('/admin/pages/preview?code='.urlencode('[contact-form]'))->assertRedirect('/login');
    }
}
