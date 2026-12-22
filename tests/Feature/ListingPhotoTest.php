<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Club;
use App\Models\Coach;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Models\Venue;
use App\Support\Media\ListingPhotos;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as SentRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ListingPhotoTest extends TestCase
{
    use RefreshDatabase;

    private const BUCKET = 'https://dink-pictures.s3.ap-southeast-2.amazonaws.com';

    /** Pictures these tests wrote into the real public folder, removed afterwards. */
    private array $written = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    protected function tearDown(): void
    {
        foreach ($this->written as $path) {
            File::delete(public_path($path));
        }
        File::deleteDirectory(public_path('club-media'));

        parent::tearDown();
    }

    private function signInAs(?string $role): User
    {
        $user = User::factory()->create();
        if ($role) {
            $user->assignRole($role);
        }
        $this->actingAs($user);

        return $user;
    }

    private function picture(int $width = 1200, int $height = 600): UploadedFile
    {
        return UploadedFile::fake()->image('court.jpg', $width, $height);
    }

    private function venue(): Venue
    {
        return Venue::create(['name' => 'Narrandjeri Stadium', 'suburb' => 'Thornbury', 'state' => 'VIC', 'record_status' => 'checked', 'status' => 'published']);
    }

    private function club(string $name = 'Banyule Pickleball Club'): Club
    {
        return Club::create(['name' => $name, 'state' => 'VIC', 'record_status' => 'checked', 'status' => 'published']);
    }

    public function test_staff_upload_replace_and_remove_a_venue_picture(): void
    {
        $this->signInAs(Role::SUPER_ADMIN);
        $venue = $this->venue();

        $first = $this->postJson(route('admin.photos.update', ['venue', $venue->slug]), ['photo' => $this->picture()])
            ->assertOk()->assertJsonPath('message', 'Picture saved.')->json();
        $this->written[] = $path = $venue->fresh()->photo;

        $this->assertSame($path, $first['stored']);
        $this->assertSame(asset($path), $first['url']);
        $this->assertMatchesRegularExpression('#^uploads/venues/venue-[a-z0-9]{12}\.webp$#', $path);
        // The cropper sends a square; anything else is cut to its middle square, never enlarged.
        $this->assertSame([600, 600], array_slice(getimagesize(public_path($path)), 0, 2));
        $this->assertTrue(ActivityLog::where('action', 'venue.photo')->exists());
        $this->get(route('explore.venue', $venue))->assertSee(asset($path));

        // A new picture takes the old one's place, and the old file goes.
        $this->postJson(route('admin.photos.update', ['venue', $venue->slug]), ['photo' => $this->picture(2000, 2000)])->assertOk();
        $this->written[] = $newer = $venue->fresh()->photo;
        $this->assertSame([800, 800], array_slice(getimagesize(public_path($newer)), 0, 2));
        $this->assertNotSame($path, $newer);
        $this->assertFileDoesNotExist(public_path($path));

        $this->deleteJson(route('admin.photos.destroy', ['venue', $venue->slug]))->assertOk()->assertJsonPath('url', null);
        $this->assertNull($venue->fresh()->photo);
        $this->assertFileDoesNotExist(public_path($newer));
    }

    public function test_pictures_must_be_pictures(): void
    {
        $this->signInAs(Role::SUPER_ADMIN);
        $venue = $this->venue();

        $this->postJson(route('admin.photos.update', ['venue', $venue->slug]), ['photo' => UploadedFile::fake()->create('menu.pdf', 10, 'application/pdf')])
            ->assertUnprocessable()->assertJsonValidationErrors('photo');
        $this->postJson(route('admin.photos.update', ['venue', $venue->slug]), ['photo' => UploadedFile::fake()->image('huge.jpg')->size(9000)])
            ->assertJsonValidationErrors(['photo' => 'That picture is over 8 MB. Try a smaller one.']);
        $this->assertNull($venue->fresh()->photo);
    }

    public function test_a_viewer_or_a_stranger_cannot_change_pictures(): void
    {
        $venue = $this->venue();
        $club = $this->club();

        $this->post(route('admin.photos.update', ['venue', $venue->slug]), ['photo' => $this->picture()])->assertRedirect('/login');

        $this->signInAs('Viewer');
        $this->postJson(route('admin.photos.update', ['venue', $venue->slug]), ['photo' => $this->picture()])->assertForbidden();
        $this->deleteJson(route('admin.photos.destroy', ['club', $club->slug]))->assertForbidden();
        // A viewer doesn't run the club either.
        $this->postJson(route('manage.photo', ['club', $club->slug]), ['photo' => $this->picture()])->assertForbidden();

        $this->assertNull($venue->fresh()->photo);
    }

    public function test_a_club_admin_changes_their_own_clubs_picture_only(): void
    {
        $club = $this->club();
        $other = $this->club('Darebin Pickleball Club');
        $sam = User::factory()->create();
        $club->listingRoles()->create(['user_id' => $sam->id, 'role' => 'admin']);

        $this->actingAs($sam)->get(route('manage.edit', ['club', $club->slug]))->assertOk()->assertSee('Add a picture');

        $this->postJson(route('manage.photo', ['club', $club->slug]), ['photo' => $this->picture()])->assertOk();
        $this->written[] = $path = $club->fresh()->photo;
        $this->assertMatchesRegularExpression('#^uploads/clubs/club-[a-z0-9]{12}\.webp$#', $path);
        $this->get(route('explore.club', $club))->assertSee(asset($path));

        $this->postJson(route('manage.photo', ['club', $other->slug]), ['photo' => $this->picture()])->assertForbidden();
        $this->assertNull($other->fresh()->photo);

        // The plain form (no JavaScript) gets a redirect back.
        $this->from(route('manage.edit', ['club', $club->slug]))->delete(route('manage.photo.destroy', ['club', $club->slug]))
            ->assertRedirect(route('manage.edit', ['club', $club->slug]))->assertSessionHas('status', 'Picture removed.');
        $this->assertNull($club->fresh()->photo);
    }

    public function test_a_coach_changes_their_own_picture_from_the_picker(): void
    {
        $user = User::factory()->create();
        $coach = Coach::create(['user_id' => $user->id, 'first_name' => 'Mei', 'consent' => 'yes']);

        $this->actingAs($user)->postJson('/coach/photo', ['photo' => $this->picture(400, 400)])->assertOk()->assertJsonPath('message', 'Picture saved.');
        $this->written[] = $path = $coach->fresh()->photo;
        $this->assertMatchesRegularExpression('#^uploads/coaches/coach-[a-z0-9]{12}\.webp$#', $path);
        $this->assertSame(asset($path), $coach->fresh()->photoUrl());
    }

    public function test_pictures_can_go_to_a_different_folder(): void
    {
        $this->signInAs(Role::SUPER_ADMIN);

        $this->put(route('admin.settings.storage'), ['media_driver' => 'public', 'media_folder' => '/Club-Media/Pictures/'])
            ->assertRedirect(route('admin.settings').'#storage')->assertSessionHasNoErrors();
        $this->assertSame('club-media/pictures', (Setting::values()['media_folder'] ?? null));
        $this->assertDirectoryExists(public_path('club-media/pictures'));

        $venue = $this->venue();
        $this->postJson(route('admin.photos.update', ['venue', $venue->slug]), ['photo' => $this->picture()])->assertOk();
        $path = $venue->fresh()->photo;
        $this->assertStringStartsWith('club-media/pictures/venues/venue-', $path);
        $this->assertFileExists(public_path($path));
        $this->assertTrue(ActivityLog::where('action', 'settings.storage')->exists());
    }

    public function test_pictures_keep_full_quality_until_compression_is_set(): void
    {
        $this->signInAs(Role::SUPER_ADMIN);
        $venue = $this->venue();
        $upload = function () use ($venue) {
            $this->postJson(route('admin.photos.update', ['venue', $venue->slug]), ['photo' => $this->picture(900, 900)])->assertOk();

            return file_get_contents(public_path($this->written[] = $venue->fresh()->photo));
        };

        // Off by default: lossless WebP (a VP8L chunk), nothing thrown away.
        $this->assertStringContainsString('VP8L', $upload());

        $this->put(route('admin.settings.storage'), ['media_driver' => 'public', 'media_folder' => 'uploads', 'media_compression' => 40])
            ->assertSessionHasNoErrors()->assertSessionHas('status', fn ($status) => str_contains($status, 'compressed by 40%'));
        $this->assertSame(60, ListingPhotos::quality());
        // Lossy WebP (a "VP8 " chunk) at quality 60.
        $lossy = $upload();
        $this->assertStringContainsString('VP8 ', $lossy);
        $this->assertStringNotContainsString('VP8L', $lossy);
        $this->assertTrue(ActivityLog::where('action', 'settings.storage')->where('description', 'like', '%compressed by 40%')->exists());

        // Saving the card without the bar (an older page) leaves the level alone; past 80% is refused.
        $this->put(route('admin.settings.storage'), ['media_driver' => 'public', 'media_folder' => 'uploads'])->assertSessionHas('status', 'Nothing to change.');
        $this->put(route('admin.settings.storage'), ['media_driver' => 'public', 'media_folder' => 'uploads', 'media_compression' => 95])->assertSessionHasErrors('media_compression');
        $this->assertSame('40', Setting::values()['media_compression']);
    }

    public function test_storage_settings_are_checked(): void
    {
        $this->signInAs(Role::SUPER_ADMIN);

        $this->put(route('admin.settings.storage'), ['media_driver' => 'public', 'media_folder' => 'build'])->assertSessionHasErrors('media_folder');
        $this->put(route('admin.settings.storage'), ['media_driver' => 'public', 'media_folder' => 'images/venues'])->assertSessionHasErrors('media_folder');
        $this->put(route('admin.settings.storage'), ['media_driver' => 'public', 'media_folder' => '../secrets'])->assertSessionHasErrors('media_folder');
        $this->put(route('admin.settings.storage'), ['media_driver' => 's3', 'media_folder' => 'uploads'])
            ->assertSessionHasErrors(['s3_key', 's3_secret', 's3_bucket']);
        $this->assertNull((Setting::values()['media_folder'] ?? null));

        $this->signInAs('Viewer');
        $this->get(route('admin.settings'))->assertOk()->assertSee('Image storage');
        $this->put(route('admin.settings.storage'), ['media_driver' => 'public', 'media_folder' => 'uploads'])->assertForbidden();
    }

    public function test_s3_is_only_switched_on_when_the_check_passes(): void
    {
        $this->signInAs(Role::SUPER_ADMIN);
        $form = ['media_driver' => 's3', 'media_folder' => 'uploads', 's3_key' => 'AKIAIOSFODNN7', 's3_secret' => 'wJalrXUtnFEMI', 's3_region' => 'ap-southeast-2', 's3_bucket' => 'dink-pictures'];

        // Laravel keeps the first fake that matches, so one fake answers both attempts.
        $refuse = true;
        Http::fake([self::BUCKET.'/*' => function () use (&$refuse) {
            return $refuse
                ? Http::response('<Error><Code>InvalidAccessKeyId</Code><Message>The key does not exist.</Message></Error>', 403)
                : Http::response('ok');
        }]);
        $this->put(route('admin.settings.storage'), $form)->assertSessionHasErrors('s3');
        $this->assertStringContainsString('InvalidAccessKeyId (The key does not exist.)', session('errors')->first('s3'));
        $this->assertNull((Setting::values()['media_driver'] ?? null));
        $this->assertNull((Setting::values()['s3_secret'] ?? null));

        $refuse = false;
        $this->put(route('admin.settings.storage'), $form)->assertSessionHasNoErrors()->assertSessionHas('status', fn ($status) => str_contains($status, 'Connected to S3'));
        $this->assertSame('s3', (Setting::values()['media_driver'] ?? null));
        // The check uploaded, read back and deleted its file, every request signed.
        Http::assertSent(fn (SentRequest $request) => $request->method() === 'PUT' && str_contains($request->url(), '/uploads/connection-check-')
            && str_starts_with($request->header('authorization')[0] ?? '', 'AWS4-HMAC-SHA256 Credential=AKIAIOSFODNN7/'));
        Http::assertSent(fn (SentRequest $request) => $request->method() === 'DELETE' && str_contains($request->url(), '/uploads/connection-check-'));
        $this->get(route('admin.settings'))->assertSee('S3: dink-pictures')->assertDontSee('wJalrXUtnFEMI');

        // Pictures now go to the bucket, and the database keeps the full address.
        $club = $this->club();
        $this->postJson(route('admin.photos.update', ['club', $club->slug]), ['photo' => $this->picture()])->assertOk();
        $stored = $club->fresh()->photo;
        $this->assertMatchesRegularExpression('#^'.preg_quote(self::BUCKET, '#').'/uploads/clubs/club-[a-z0-9]{12}\.webp$#', $stored);
        $this->assertSame($stored, $club->fresh()->photoUrl());
        Http::assertSent(fn (SentRequest $request) => $request->method() === 'PUT' && $request->url() === $stored && $request->header('content-type')[0] === 'image/webp');

        $this->deleteJson(route('admin.photos.destroy', ['club', $club->slug]))->assertOk();
        Http::assertSent(fn (SentRequest $request) => $request->method() === 'DELETE' && $request->url() === $stored);

        // Saving again with the secret left blank keeps it.
        $this->put(route('admin.settings.storage'), [...$form, 's3_secret' => ''])->assertSessionHasNoErrors();
        $this->assertSame('wJalrXUtnFEMI', (Setting::values()['s3_secret'] ?? null));
    }

    public function test_a_bucket_visitors_cannot_read_is_refused(): void
    {
        $this->signInAs(Role::SUPER_ADMIN);

        Http::fake(fn (SentRequest $request) => Http::response('', $request->method() === 'GET' ? 403 : 200));
        $this->put(route('admin.settings.storage'), ['media_driver' => 's3', 'media_folder' => 'uploads', 's3_key' => 'AKIAIOSFODNN7', 's3_secret' => 'wJalrXUtnFEMI', 's3_region' => 'ap-southeast-2', 's3_bucket' => 'dink-pictures'])
            ->assertSessionHasErrors('s3');
        $this->assertStringContainsString('visitors can’t open the files', session('errors')->first('s3'));
        $this->assertNull((Setting::values()['media_driver'] ?? null));
    }
}
