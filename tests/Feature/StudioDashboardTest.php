<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\Faq;
use App\Models\MenuItem;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\RouteCollection;
use Tests\TestCase;

/** The Platform admin puts the article studio in the main dashboard or in a dashboard of its own. */
class StudioDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create()->assignRole(Role::SUPER_ADMIN);
    }

    private function user(string $role): User
    {
        return User::factory()->create()->assignRole($role);
    }

    /** Routes are read once per request in real life; a test reloads them after changing the setting. */
    private function reloadRoutes(): void
    {
        Setting::applyToConfig();
        $router = $this->app['router'];
        $router->setRoutes(new RouteCollection);
        $router->middleware('web')->group(base_path('routes/web.php'));
        $router->getRoutes()->refreshNameLookups();
        $router->getRoutes()->refreshActionLookups();
        $this->app['url']->setRoutes($router->getRoutes());
    }

    public function test_by_default_articles_are_part_of_the_main_dashboard(): void
    {
        $this->actingAs($this->admin)->get('/admin/articles')->assertOk()->assertSee('data-layout="admin"', false);
        $this->get('/dashboard')->assertOk()->assertSee('All articles')->assertDontSee('Article studio</span>', false);
        $this->get('/admin/settings')->assertSee('Article studio dashboard')->assertSee('Part of the main dashboard');

        // An editor works in the main dashboard, by permission.
        $this->actingAs($this->user('Editor'))->get('/admin/articles')->assertOk();
    }

    public function test_only_the_platform_admin_decides_where_the_studio_lives(): void
    {
        $settingsManager = Role::create(['name' => 'Settings manager']);
        $settingsManager->givePermissionTo(['settings.view', 'settings.update']);

        $this->actingAs($this->user('Settings manager'))->get('/admin/settings')->assertOk()->assertDontSee('Article studio dashboard');
        $this->put('/admin/settings/studio', ['studio_mode' => 'separate', 'studio_path' => 'newsroom'])->assertForbidden();
        $this->assertNull(Setting::find('studio_mode'));
    }

    public function test_the_address_cant_be_one_the_site_already_uses(): void
    {
        $this->actingAs($this->admin);
        foreach (['explore', 'calendar', 'admin', 'News Room', ''] as $path) {
            $this->put('/admin/settings/studio', ['studio_mode' => 'separate', 'studio_path' => $path])->assertSessionHasErrors('studio_path');
        }
        $this->assertNull(Setting::find('studio_mode'));
    }

    public function test_the_public_pages_start_at_the_briefs_address(): void
    {
        $this->assertSame(url('university'), route('learn'));
        $this->assertSame(url('university/articles'), route('university'));
        $this->assertSame(url('university/articles/court-sizes'), route('university.article', 'court-sizes'));
        $this->assertSame('/university/articles/court-sizes', (new Article(['slug' => 'court-sizes']))->path());
    }

    public function test_the_public_address_can_change_and_old_links_still_land(): void
    {
        $live = ['status' => 'published', 'published_at' => now()->subDay(), 'author_id' => $this->admin->id];
        Article::create(['title' => 'Court sizes', 'slug' => 'court-sizes', 'body' => '<p>See <a href="/university/articles/serving">serving</a> and <a href="/university/articles/not-yet">this</a>.</p>', ...$live]);
        Article::create(['title' => 'Serving', 'slug' => 'serving', ...$live]);
        Article::create(['title' => 'Not yet', 'slug' => 'not-yet', 'status' => 'draft', 'author_id' => $this->admin->id]);

        $this->actingAs($this->admin)->put('/admin/settings/studio', ['studio_mode' => 'inside', 'articles_section' => 'Resources', 'articles_folder' => 'guides'])
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'Saved. Articles are now at '.url('resources/guides').'/…, and the old addresses redirect there.');
        $this->reloadRoutes();

        $this->assertSame(url('resources/guides/court-sizes'), route('university.article', 'court-sizes'));
        $this->get('/resources')->assertOk();
        auth()->logout();
        // Links saved with the old address still resolve; one to a draft becomes plain text.
        $this->get('/resources/guides/court-sizes')->assertOk()
            ->assertSee('href="/resources/guides/serving"', false)
            ->assertDontSee('href="/university/articles/not-yet"', false)
            ->assertDontSee('not-yet"', false);

        // The old addresses forward for good.
        $this->get('/university/articles/court-sizes')->assertStatus(301)->assertRedirect(url('resources/guides/court-sizes'));
        $this->get('/university')->assertStatus(301)->assertRedirect(url('resources'));
        $this->get('/university/rules-and-scoring')->assertStatus(301)->assertRedirect(url('resources/rules-and-scoring'));
        $this->get('/learn/court-sizes')->assertRedirect(url('resources/guides/court-sizes'));

        // The settings page lists what still forwards; switching back to /university works the same way.
        $this->actingAs($this->admin)->get('/admin/settings')->assertSee('Still forwarding:')->assertSee('/university/articles/…');
        $this->put('/admin/settings/studio', ['studio_mode' => 'inside', 'articles_section' => 'university', 'articles_folder' => 'articles'])->assertSessionHasNoErrors();
        $this->reloadRoutes();
        $this->assertSame(url('university/articles/court-sizes'), route('university.article', 'court-sizes'));
        $this->get('/resources/guides/court-sizes')->assertStatus(301)->assertRedirect(url('university/articles/court-sizes'));
    }

    public function test_the_whole_learn_hub_moves_with_the_address(): void
    {
        $live = ['status' => 'published', 'published_at' => now()->subDay(), 'author_id' => $this->admin->id];
        Article::create(['title' => 'Court sizes', 'slug' => 'court-sizes', ...$live]);
        Article::create(['title' => 'How to dink', 'slug' => 'how-to-dink', 'type' => 'video', 'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', ...$live]);
        Faq::create(['question' => 'What is the kitchen?', 'answer' => 'The non-volley zone.', 'pages' => ['learn/videos'], 'published' => true]);
        MenuItem::restoreDefaults('main');
        MenuItem::restoreDefaults('footer');

        // "learn" is allowed, and takes the hub, its videos and FAQs, and every guide with it.
        $this->actingAs($this->admin)->put('/admin/settings/studio', ['studio_mode' => 'inside', 'articles_section' => 'learn', 'articles_folder' => 'articles'])
            ->assertSessionHasNoErrors();
        $this->reloadRoutes();
        auth()->logout();

        $this->assertSame(url('learn'), route('learn'));
        $this->assertSame(url('learn/articles'), route('university'));
        $this->assertSame(url('learn/faqs'), route('learn.faqs'));
        $this->assertSame('/learn/videos/how-to-dink', Article::firstWhere('slug', 'how-to-dink')->path());
        $this->get('/learn')->assertOk()->assertSee('href="'.url('/learn').'"', false)->assertSee('href="'.url('/learn/articles').'"', false);
        $this->get('/learn/articles')->assertOk()->assertSee('Court sizes');
        $this->get('/learn/articles/court-sizes')->assertOk();
        $this->get('/learn/videos')->assertOk()->assertSee('What is the kitchen?');
        $this->get('/learn/faqs')->assertOk();
        // The first article links (/learn/{slug}) still find their article.
        $this->get('/learn/court-sizes')->assertStatus(301)->assertRedirect(url('learn/articles/court-sizes'));
        // /university forwards here now.
        $this->get('/university')->assertStatus(301)->assertRedirect(url('learn'));
        $this->get('/university/videos/how-to-dink?t=10')->assertStatus(301)->assertRedirect(url('learn/videos/how-to-dink?t=10'));

        // And back again: menu links and FAQ placements saved under /learn follow.
        $this->actingAs($this->admin)->put('/admin/settings/studio', ['studio_mode' => 'inside', 'articles_section' => 'university', 'articles_folder' => 'articles'])
            ->assertSessionHasNoErrors();
        $this->reloadRoutes();
        auth()->logout();

        $this->get('/university')->assertOk()->assertSee('href="'.url('/university').'"', false)->assertDontSee('href="'.url('/learn').'"', false);
        $this->get('/university/videos')->assertOk()->assertSee('What is the kitchen?');
        $this->get('/learn/faqs')->assertStatus(301)->assertRedirect(url('university/faqs'));
    }

    public function test_the_public_address_cant_clash_with_the_site_or_the_studio(): void
    {
        ArticleCategory::create(['name' => 'Gear', 'slug' => 'gear-guides']);
        $this->actingAs($this->admin);

        $this->put('/admin/settings/studio', ['studio_mode' => 'inside', 'articles_section' => 'explore', 'articles_folder' => 'articles'])->assertSessionHasErrors('articles_section');
        $this->put('/admin/settings/studio', ['studio_mode' => 'inside', 'articles_section' => 'university', 'articles_folder' => 'authors'])->assertSessionHasErrors('articles_folder');
        $this->put('/admin/settings/studio', ['studio_mode' => 'inside', 'articles_section' => 'university', 'articles_folder' => 'videos'])->assertSessionHasErrors('articles_folder');
        $this->put('/admin/settings/studio', ['studio_mode' => 'separate', 'studio_path' => 'learn', 'articles_section' => 'university', 'articles_folder' => 'articles'])->assertSessionHasErrors('studio_path');
        $this->put('/admin/settings/studio', ['studio_mode' => 'inside', 'articles_section' => 'university', 'articles_folder' => 'gear-guides'])->assertSessionHasErrors('articles_folder');
        $this->put('/admin/settings/studio', ['studio_mode' => 'separate', 'studio_path' => 'resources', 'articles_section' => 'resources', 'articles_folder' => 'articles'])->assertSessionHasErrors('studio_path');
        $this->assertNull(Setting::find('articles_section'));
    }

    public function test_a_separate_studio_has_its_own_address_menu_and_roles(): void
    {
        $article = Article::create(['title' => 'Court sizes', 'slug' => 'court-sizes', 'status' => 'draft', 'author_id' => $this->admin->id]);

        $this->actingAs($this->admin)->put('/admin/settings/studio', ['studio_mode' => 'separate', 'studio_path' => 'newsroom', 'studio_roles' => ['Editor']])
            ->assertRedirect(route('admin.settings').'#studio')->assertSessionHas('status', 'Saved. The article studio is now its own dashboard at '.url('newsroom').'.');
        $this->reloadRoutes();

        // Its own address, layout and menu.
        $this->assertSame(url('newsroom/articles'), route('admin.articles.index'));
        $this->get('/newsroom')->assertRedirect(url('newsroom/articles'));
        $this->get('/newsroom/articles')->assertOk()
            ->assertSee('data-layout="studio"', false)
            ->assertSee('Article studio</span>', false)
            ->assertDontSee('Main dashboard')
            ->assertDontSee('>Venues<', false);

        // Old links forward, query and all.
        $this->get("/admin/articles/{$article->id}/edit?tab=seo")->assertRedirect(url("newsroom/articles/{$article->id}/edit?tab=seo"));

        // The main dashboard has one link across.
        $this->get('/dashboard')->assertOk()->assertSee('Article studio')->assertSee(url('newsroom'), false);

        // Editors were picked: they land in the studio and have no way back to a main dashboard they don't use.
        $editor = $this->user('Editor');
        $this->actingAs($editor)->get('/dashboard')->assertRedirect(url('newsroom/articles'));
        $this->get('/newsroom/articles')->assertOk()->assertDontSee('Main dashboard');

        // Writers weren't, so the studio is closed to them even with Articles permissions.
        $this->actingAs($this->user('Writer'))->get('/newsroom/articles')->assertForbidden();

        // And back again.
        $this->actingAs($this->admin)->put('/admin/settings/studio', ['studio_mode' => 'inside', 'studio_path' => 'newsroom']);
        $this->reloadRoutes();
        $this->assertSame(url('admin/articles'), route('admin.articles.index'));
        $this->get('/admin/articles')->assertOk()->assertSee('data-layout="admin"', false);
        $this->actingAs($this->user('Writer'))->get('/admin/articles')->assertOk();
    }
}
