<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** User & Security (users, roles, permissions, activity log) does only what the signed-in person's role allows. */
class UserSecurityAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_a_viewer_can_look_but_not_create_change_or_delete(): void
    {
        $viewer = User::factory()->create(['name' => 'Nina Viewer'])->assignRole('Viewer');
        $other = User::factory()->create(['name' => 'Omar Other']);
        $role = Role::findByName('Editor');
        $permission = Permission::findByName('articles.publish');
        $this->actingAs($viewer);

        // Looking is fine, with no buttons for what they can't do.
        $this->get('/admin/users')->assertOk()->assertSee('Omar Other')->assertDontSee(route('admin.users.create'), false)->assertDontSee('icon-btn-edit', false)->assertDontSee('icon-btn-delete', false);
        $this->get("/admin/users/{$other->id}")->assertOk()->assertDontSee('Change roles');
        $this->get('/admin/roles')->assertOk()->assertSee('Editor')->assertDontSee(route('admin.roles.create'), false)->assertDontSee('icon-btn-delete', false);
        $this->get('/admin/permissions')->assertOk()->assertDontSee(route('admin.permissions.create'), false)->assertDontSee('icon-btn-delete', false);
        $this->get('/admin/activity-log')->assertOk();
        // A role's page shows what it can do, but nothing can be changed there.
        $this->get("/admin/roles/{$role->id}/edit")->assertOk()->assertSee('your own role doesn’t let you change it')->assertDontSee('Save changes');

        // Every change is refused, whatever the screens show.
        $this->get('/admin/users/create')->assertForbidden();
        $this->post('/admin/users', ['name' => 'Sneaky', 'email' => 'sneaky@dinkcircle.com.au', 'password' => 'a-long-password-1', 'password_confirmation' => 'a-long-password-1'])->assertForbidden();
        $this->get("/admin/users/{$other->id}/edit")->assertForbidden();
        $this->put("/admin/users/{$other->id}", ['name' => 'Changed', 'email' => $other->email, 'roles' => [Role::SUPER_ADMIN]])->assertForbidden();
        $this->delete("/admin/users/{$other->id}")->assertForbidden();

        $this->get('/admin/roles/create')->assertForbidden();
        $this->post('/admin/roles', ['name' => 'Sneaky role', 'permissions' => ['users.create']])->assertForbidden();
        $this->put("/admin/roles/{$role->id}", ['name' => 'Editor', 'permissions' => ['users.create']])->assertForbidden();
        $this->delete("/admin/roles/{$role->id}")->assertForbidden();
        // Not even their own role.
        $viewerRole = Role::findByName('Viewer');
        $this->put("/admin/roles/{$viewerRole->id}", ['name' => 'Viewer', 'permissions' => ['users.create', 'roles.update']])->assertForbidden();

        $this->get('/admin/permissions/create')->assertForbidden();
        $this->post('/admin/permissions', ['name' => 'sneaky.do', 'module' => 'Sneaky'])->assertForbidden();
        $this->get("/admin/permissions/{$permission->id}/edit")->assertForbidden();
        $this->delete("/admin/permissions/{$permission->id}")->assertForbidden();

        $this->assertSame('Omar Other', $other->fresh()->name);
        $this->assertFalse(Role::where('name', 'Sneaky role')->exists());
        $this->assertFalse($viewer->fresh()->can('users.create'));
        $this->assertTrue(Permission::where('name', 'articles.publish')->exists());
    }

    public function test_staff_without_these_permissions_dont_see_or_reach_them(): void
    {
        // Staff who look after venues have nothing to do with users or roles.
        $role = Role::create(['name' => 'Venue helper', 'guard_name' => 'web']);
        $role->givePermissionTo(['dashboard.view', 'venues.view']);
        $this->actingAs(User::factory()->create()->assignRole($role));

        $this->get('/dashboard')->assertOk()
            ->assertDontSee(route('admin.users.index'), false)
            ->assertDontSee(route('admin.roles.index'), false)
            ->assertDontSee(route('admin.activity'), false)
            ->assertDontSee('Recent activity');

        foreach (['/admin/users', '/admin/roles', '/admin/permissions', '/admin/activity-log'] as $page) {
            $this->get($page)->assertForbidden();
        }
    }

    public function test_the_platform_admin_can_still_do_everything(): void
    {
        $this->actingAs(User::factory()->create()->assignRole(Role::SUPER_ADMIN));

        $this->get('/admin/users')->assertOk()->assertSee('Add user');
        $this->get('/admin/roles')->assertOk()->assertSee('Create role');
        $this->get('/admin/permissions')->assertOk()->assertSee('Add permission');
        $this->post('/admin/roles', ['name' => 'Court checker', 'permissions' => ['venues.view']])->assertRedirect();
        $this->assertTrue(Role::where('name', 'Court checker')->exists());
    }
}
