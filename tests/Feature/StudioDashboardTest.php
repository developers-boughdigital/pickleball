<?php

namespace Tests\Feature;

use App\Models\Article;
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
            ->assertSee('Main dashboard')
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
