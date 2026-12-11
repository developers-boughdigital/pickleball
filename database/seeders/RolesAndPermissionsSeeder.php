<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

// Safe to rerun: permissions are upserted, and existing roles keep any changes made in the admin.
class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Module => [permission name => purpose].
     */
    public const PERMISSIONS = [
        'Dashboard' => [
            'dashboard.view' => 'View the overview dashboard',
        ],
        'Users' => [
            'users.view' => 'View users',
            'users.create' => 'Create users',
            'users.update' => 'Edit users and their roles',
            'users.delete' => 'Delete users',
        ],
        'Roles' => [
            'roles.view' => 'View roles',
            'roles.create' => 'Create roles',
            'roles.update' => 'Edit roles and their permissions',
            'roles.delete' => 'Delete roles',
        ],
        'Permissions' => [
            'permissions.view' => 'View permissions',
            'permissions.create' => 'Add permissions',
            'permissions.update' => 'Edit permissions',
            'permissions.delete' => 'Delete permissions',
        ],
        'Activity Log' => [
            'activity.view' => 'View the audit log',
        ],
        'Venues' => [
            'venues.view' => 'View venues',
            'venues.create' => 'Add venues',
            'venues.update' => 'Edit venues',
            'venues.delete' => 'Delete venues',
            'venues.import' => 'Import venues from a spreadsheet',
            'venues.export' => 'Export venues to a spreadsheet',
            'venues.publish' => 'Publish and hide checked venues on the public site',
        ],
        'Clubs' => [
            'clubs.view' => 'View clubs',
            'clubs.create' => 'Add clubs',
            'clubs.update' => 'Edit clubs and the venues they play at',
            'clubs.delete' => 'Delete clubs',
            'clubs.import' => 'Import clubs and club–venue links from a spreadsheet',
            'clubs.export' => 'Export clubs and club–venue links to a spreadsheet',
            'clubs.publish' => 'Publish and hide checked clubs on the public site',
        ],
        'Sessions' => [
            'sessions.view' => 'See club sessions and who has booked them',
            'sessions.create' => 'Add sessions',
            'sessions.update' => 'Edit and pause sessions, and cancel players’ bookings',
            'sessions.delete' => 'Delete sessions',
            'sessions.import' => 'Import sessions from a spreadsheet',
            'sessions.export' => 'Export sessions to a spreadsheet',
        ],
        'Coaches' => [
            'coaches.view' => 'See coaches and coach sign-ups',
            'coaches.create' => 'Add coaches',
            'coaches.update' => 'Edit coaches, and merge a sign-up into an imported profile',
            'coaches.delete' => 'Delete coaches',
            'coaches.import' => 'Import coaches from a spreadsheet',
            'coaches.export' => 'Export coaches to a spreadsheet',
            'coaches.publish' => 'Approve, publish and hide coaches on the public site',
        ],
        'Claims' => [
            'claims.view' => 'See the claims queue',
            'claims.decide' => 'Approve or reject claims, which makes the claimant a club admin or venue manager',
        ],
        'Articles' => [
            'articles.view' => 'See articles, the editorial calendar, categories and tags',
            'articles.create' => 'Start articles, by hand or with Claude',
            'articles.update' => 'Edit articles, and manage the calendar, categories and tags',
            'articles.publish' => 'Publish, schedule and unpublish articles',
            'articles.delete' => 'Delete articles',
        ],
        'Pages' => [
            'pages.view' => 'See the editable text on site pages',
            'pages.update' => 'Change the text on site pages',
        ],
        'Menus' => [
            'menus.view' => 'See the site menus',
            'menus.update' => 'Add, edit, reorder and remove menu links',
        ],
        'FAQs' => [
            'faqs.view' => 'See the FAQs and which pages show them',
            'faqs.create' => 'Add FAQs',
            'faqs.update' => 'Edit FAQs, reorder them and choose their pages',
            'faqs.delete' => 'Delete FAQs',
        ],
        'Contact' => [
            'contact.view' => 'Read messages sent from the contact page',
            'contact.update' => 'Change the contact form’s fields and who gets its emails',
            'contact.delete' => 'Delete contact messages and form fields',
        ],
        'Videos' => [
            'videos.view' => 'See the videos in the Video hub, including drafts',
            'videos.update' => 'Add and edit videos and tournament replays',
            'videos.publish' => 'Publish and hide videos on the public site',
            'videos.delete' => 'Delete videos',
        ],
        'Gear' => [
            'gear.view' => 'See paddles, brands, shops, prices and paddle guides',
            'gear.update' => 'Add and edit paddles, brands, shops, prices and guides, and answer player questions and reviews',
            'gear.publish' => 'Publish and hide paddles and guides on the public site',
            'gear.delete' => 'Delete paddles, brands, shops and guides',
        ],
        'System Settings' => [
            'settings.view' => 'View system settings',
            'settings.update' => 'Change system settings',
        ],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $module => $permissions) {
            foreach ($permissions as $name => $description) {
                Permission::updateOrCreate(
                    ['name' => $name, 'guard_name' => 'web'],
                    ['module' => $module, 'description' => $description],
                );
            }
        }

        $all = collect(self::PERMISSIONS)->flatMap(fn (array $permissions) => array_keys($permissions));

        $roles = [
            Role::SUPER_ADMIN => ['Full access to everything, including roles and permissions', $all],
            'Viewer' => ['Can look around the admin but not change anything', $all->filter(fn (string $name) => str_ends_with($name, '.view'))],
            'Editor' => ['Writes, edits, publishes and schedules articles', collect(['dashboard.view', 'articles.view', 'articles.create', 'articles.update', 'articles.publish', 'articles.delete'])],
            'Writer' => ['Writes and edits articles and sends them for review; can’t publish', collect(['dashboard.view', 'articles.view', 'articles.create', 'articles.update'])],
        ];

        foreach ($roles as $name => [$description, $permissions]) {
            $role = Role::firstOrNew(['name' => $name, 'guard_name' => 'web']);

            // Existing roles may be customised, but Platform admin always gets new permissions.
            if ($role->exists) {
                $role->isProtected() && $role->givePermissionTo($permissions->values()->all());

                continue;
            }

            $role->fill(['description' => $description])->save();
            $role->syncPermissions($permissions->values()->all());
        }
    }
}
