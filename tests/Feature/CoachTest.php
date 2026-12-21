<?php

namespace Tests\Feature;

use App\Models\Coach;
use App\Models\Role;
use App\Models\User;
use App\Models\Venue;
use App\Support\Coaches\CoachSheet;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** Coaches: the client's sheet, signing up on the site, the coach dashboard and the admin's review. */
class CoachTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create(['name' => 'Dane Admin'])->assignRole(Role::SUPER_ADMIN);
    }

    /** A CSV with the client's headers exactly as their sheet has them. */
    private function csv(array $rows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'coaches');
        $file = fopen($path, 'w');
        fputcsv($file, CoachSheet::COLUMNS);
        foreach ($rows as $row) {
            $cells = array_fill_keys(CoachSheet::COLUMNS, '');
            foreach ($row as $header => $value) {
                $this->assertArrayHasKey($header, $cells);
                $cells[$header] = $value;
            }
            fputcsv($file, array_values($cells));
        }
        fclose($file);

        return new UploadedFile($path, 'Coaches_11_Dec_2026.csv', 'text/csv', null, true);
    }

    /** Like K0001 in the client's file. */
    private function lurie(array $more = []): array
    {
        return [
            'Coach ID' => 'K0001', 'First name' => 'David', 'Last name' => 'Lurie', 'Home suburb' => 'Caulfield', 'State' => 'VIC',
            'Suburbs or areas covered' => 'Caulfield, Mentone', 'Venue IDs' => 'V0411, V0999', 'Accreditation' => 'International',
            'Teaches: New' => 'Yes', 'Teaches: Beginner' => 'Yes', 'Teaches: Advanced' => 'No',
            'Lesson types' => 'Private (1:1), Small group', 'Coaches juniors' => 'Yes', 'WWCC sighted' => 'Unknown',
            'Contact email' => 'hello@baysidepickleballacademy.com.au', 'Phone' => '0416 098 771', 'Website' => 'https://baysidepickleballacademy.com.au/',
            'Consent to be listed' => 'Not asked', 'Source type' => 'Own website', 'Source URL' => 'https://a.example/ | https://b.example/',
            'Date checked' => '10/12/2026', 'Checked by' => 'Dane', 'Record status' => 'Checked', 'Notes' => 'Pilot ref VIC-C001.',
            'Council (LGA)' => 'Glen Eira', 'City or region' => 'Melbourne', 'Bio (our words, 40–80 words)' => 'David is a Level 3 Master Coach.',
            'Group rate (AUD per player)' => '15', 'Ready to publish' => 'No', 'Why not ready' => 'Consent not asked.',
            ...$more,
        ];
    }

    private function import(UploadedFile $file)
    {
        return $this->actingAs($this->admin)->post('/admin/coaches/import', ['file' => $file]);
    }

    public function test_the_coaches_sheet_imports_as_it_is_and_never_twice(): void
    {
        Venue::create(['ref' => 'V0411', 'name' => 'Pickle Park Caulfield', 'state' => 'VIC']);

        $file = $this->csv([
            $this->lurie(),
            ['Coach ID' => 'K0012', 'First name' => 'James', 'State' => 'VIC', 'Accreditation' => 'Unaccredited', 'Contact email' => 'team@leveluppickleball.com.au'],
            ['Coach ID' => 'K0011', 'First name' => 'Giorgio', 'Last name' => 'Psallas', 'State' => 'VIC', 'Contact email' => 'team@leveluppickleball.com.au'],
            ['Coach ID' => 'K0001', 'First name' => 'David', 'Last name' => 'Lurie', 'State' => 'VIC'],          // the same ID again
            ['Coach ID' => 'K0031', 'First name' => 'david', 'Last name' => 'LURIE', 'State' => 'vic'],          // the same coach, new ID
            ['Coach ID' => 'K0032', 'First name' => 'Ben', 'Last name' => 'Teo', 'Accreditation' => 'Level 9'], // not an accreditation
        ]);

        $this->import($file)->assertRedirect('/admin/coaches')
            ->assertSessionHas('status', 'Coaches imported: 3 added, 0 updated, 2 duplicates skipped, 1 with problems.')
            ->assertSessionHas('import', fn ($result) => $result['duplicates'] === [
                'Row 5 (K0001): the Coach ID K0001 is already on row 2.',
                'Row 6 (K0031): “david LURIE” in the same state is already on row 2.',
            ] && str_contains($result['errors'][0], 'Row 7 (K0032): the accreditation “Level 9”')
                && $result['notes'] === ['Row 2 (K0001): no venue has the ID V0999, so it was left off. Import the venue, then this file again.']);

        $lurie = Coach::firstWhere('ref', 'K0001');
        $this->assertSame('international', $lurie->accreditation);
        $this->assertSame(['new', 'beginner'], $lurie->levels);
        $this->assertNull($lurie->rate_cents);
        $this->assertSame(1500, $lurie->group_rate_cents);
        $this->assertTrue($lurie->coaches_juniors);
        $this->assertNull($lurie->wwcc_sighted);
        $this->assertSame('not_asked', $lurie->consent);
        $this->assertSame('checked', $lurie->record_status);
        $this->assertSame('draft', $lurie->status);
        $this->assertSame('2026-12-10', $lurie->checked_at->toDateString());
        $this->assertSame(['V0411'], $lurie->venues->pluck('ref')->all());
        $this->assertSame('david-lurie', $lurie->slug);
        // Coaches at one business share its email; that doesn't make them the same coach.
        $this->assertSame(2, Coach::where('email', 'team@leveluppickleball.com.au')->count());

        // Again: nothing new, nothing changed.
        $this->import($this->csv([$this->lurie()]))->assertSessionHas('import', fn ($result) => $result['created'] === 0 && $result['updated'] === 0);
        // A new ID for a coach already here is a duplicate, deleted ones included.
        $lurie->delete();
        $this->import($this->csv([$this->lurie(['Coach ID' => 'K0040'])]))
            ->assertSessionHas('import', fn ($result) => $result['created'] === 0
                && $result['duplicates'] === ['Row 2 (K0040): “David Lurie” is already listed as K0001, in the deleted coaches. To update them, use that ID.']);
        $this->assertSame(3, Coach::withTrashed()->count());
    }

    public function test_ready_to_publish_needs_consent_and_an_export_imports_back_unchanged(): void
    {
        $this->import($this->csv([
            $this->lurie(['Ready to publish' => 'Yes', 'Venue IDs' => '']),
            ['Coach ID' => 'K0002', 'First name' => 'David', 'Last name' => 'Nickels', 'State' => 'VIC', 'Consent to be listed' => 'Yes', 'Record status' => 'Checked', 'Ready to publish' => 'Yes'],
        ]))->assertSessionHas('import', fn ($result) => $result['notes'] === ['Row 2 (K0001): marked ready to publish, but kept off the site: the coach hasn’t said yes to being listed.']);

        $this->assertSame('draft', Coach::firstWhere('ref', 'K0001')->status);
        $this->assertSame('published', Coach::firstWhere('ref', 'K0002')->status);

        $export = $this->actingAs($this->admin)->get('/admin/coaches/export?format=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('K0002,David,Nickels', $export);
        $path = tempnam(sys_get_temp_dir(), 'export');
        file_put_contents($path, $export);
        $this->import(new UploadedFile($path, 'coaches.csv', 'text/csv', null, true))
            ->assertSessionHas('import', fn ($result) => $result['created'] === 0 && $result['updated'] === 0 && ! $result['errors'] && ! $result['duplicates']);
    }

    public function test_a_visitor_signs_up_as_a_coach_with_an_account(): void
    {
        $this->get('/coaches/join')->assertOk()->assertSee('List yourself as a coach')->assertSee('Create my account and profile');

        $form = [
            'email' => 'mei@example.com', 'password' => 'password-123', 'password_confirmation' => 'password-123',
            'first_name' => 'Mei', 'last_name' => 'Wong', 'phone' => '0400 111 222', 'suburb' => 'Reservoir', 'state' => 'VIC',
            'areas' => 'Reservoir, Preston', 'accreditation' => 'pa1', 'levels_sent' => '1', 'levels' => ['new', 'beginner'],
            'lesson_types' => 'Private, junior clinics', 'rate' => '55',
        ];

        // Without the yes, there's no profile.
        $this->post('/coaches/join', $form)->assertSessionHasErrors('consent');
        $this->assertGuest();

        $this->post('/coaches/join', [...$form, 'consent' => '1'])->assertRedirect('/coach');

        $user = User::firstWhere('email', 'mei@example.com');
        $this->assertAuthenticatedAs($user);
        $this->assertSame('Mei Wong', $user->name);
        $coach = $user->coach;
        $this->assertSame('K0001', $coach->ref);
        $this->assertSame('pending', $coach->status);
        $this->assertSame('yes', $coach->consent);
        $this->assertSame(5500, $coach->rate_cents);
        $this->assertSame(['new', 'beginner'], $coach->levels);
        $this->assertSame('mei@example.com', $coach->email);

        $this->get('/coach')->assertOk()->assertSee('Waiting for review')->assertSee('Mei Wong');
        // Back to the form: they already have a profile.
        $this->get('/coaches/join')->assertRedirect('/coach');
        $this->get('/dashboard')->assertRedirect('/coach');
        $this->get('/account')->assertOk()->assertSee('Coach dashboard');
    }

    public function test_coaches_find_their_way_in_from_the_for_coaches_page(): void
    {
        // Every page links to it, beside "For clubs".
        $this->get('/')->assertOk()->assertSee('href="'.url('/for-coaches').'"', false);

        $this->get('/for-coaches')->assertOk()
            ->assertSee('Coach pickleball? Get found by players near you.')
            ->assertSee('Register as a coach')->assertSee('href="'.route('coaches.login').'"', false);

        // The coach login ends on the coach dashboard.
        $user = User::factory()->create(['email' => 'mei@example.com']);
        Coach::create(['user_id' => $user->id, 'first_name' => 'Mei', 'consent' => 'yes', 'status' => 'pending']);
        $this->get('/coaches/login')->assertOk()->assertSee('Coach login')->assertSee('Register as a coach');
        $this->post('/login', ['email' => 'mei@example.com', 'password' => 'password'])->assertRedirect('/coach');

        // Signed in, the header and the page lead to the dashboard.
        $this->get('/for-coaches')->assertSee('Go to your coach dashboard')->assertDontSee('Coach login');
        $this->get('/explore/clubs')->assertSee('Coach dashboard');
        $this->get('/login')->assertRedirect();
    }

    public function test_a_signed_in_player_signs_up_without_a_new_account(): void
    {
        $player = User::factory()->create(['name' => 'Ana Mijatovic']);

        $this->actingAs($player)->get('/coaches/join')->assertOk()->assertSee($player->email)->assertSee('value="Mijatovic"', false);
        $this->post('/coaches/join', ['first_name' => 'Ana', 'last_name' => 'Mijatovic', 'state' => 'VIC', 'consent' => '1'])->assertRedirect('/coach');

        $this->assertSame(1, User::count() - 1);
        $this->assertSame('Ana Mijatovic', $player->fresh()->coach->name());
    }

    public function test_a_coach_runs_their_own_profile(): void
    {
        $user = User::factory()->create();
        $coach = Coach::create(['user_id' => $user->id, 'first_name' => 'Mei', 'last_name' => 'Wong', 'consent' => 'yes', 'record_status' => 'checked', 'status' => 'published', 'coaches_juniors' => true, 'wwcc_number' => 'WWC1', 'wwcc_sighted' => true]);

        $this->actingAs($user)->put('/coach', [
            'first_name' => 'Mei', 'last_name' => 'Wong', 'bio' => 'Patient lessons for new players.', 'levels_sent' => '1', 'levels' => ['new'],
            'rate' => '60', 'group_rate' => '', 'coaches_juniors' => '1', 'wwcc_number' => 'WWC2', 'website' => 'not a link',
        ])->assertSessionHasErrors('website');

        $this->put('/coach', [
            'first_name' => 'Mei', 'last_name' => 'Wong', 'bio' => 'Patient lessons for new players.', 'levels_sent' => '1', 'levels' => ['new'],
            'rate' => '60', 'coaches_juniors' => '1', 'wwcc_number' => 'WWC2',
            // Ours, not theirs: ignored.
            'status' => 'published', 'consent' => 'yes', 'record_status' => 'checked', 'wwcc_sighted' => '1', 'notes' => 'hi',
        ])->assertSessionHas('status', 'Saved. Your changes are live.');

        $coach->refresh();
        $this->assertSame(6000, $coach->rate_cents);
        $this->assertSame(['new'], $coach->levels);
        $this->assertNull($coach->notes);
        // A changed check number has to be sighted again.
        $this->assertNull($coach->wwcc_sighted);
        $this->assertFalse($coach->showsJuniors());

        // Taking the profile down is a no to being listed.
        $this->post('/coach/listing', ['listed' => '0']);
        $this->assertSame(['no', 'hidden'], [$coach->fresh()->consent, $coach->fresh()->status]);
        $this->get('/coach')->assertSee('Your profile is off the site')->assertSee('List me again');
        $this->post('/coach/listing', ['listed' => '1']);
        $this->assertSame(['yes', 'pending'], [$coach->fresh()->consent, $coach->fresh()->status]);
    }

    public function test_a_coach_uploads_a_photo(): void
    {
        $user = User::factory()->create();
        $coach = Coach::create(['user_id' => $user->id, 'first_name' => 'Mei', 'consent' => 'yes']);

        $this->actingAs($user)->post('/coach/photo', ['photo' => UploadedFile::fake()->image('me.jpg', 400, 400)])->assertSessionHas('status', 'Picture saved.');
        $path = $coach->fresh()->photo;
        $this->assertMatchesRegularExpression('#^uploads/coaches/coach-[a-z0-9]{12}\.webp$#', $path);
        $this->assertFileExists(public_path($path));

        $this->delete('/coach/photo');
        $this->assertNull($coach->fresh()->photo);
        $this->assertFileDoesNotExist(public_path($path));

        $this->post('/coach/photo', ['photo' => UploadedFile::fake()->create('me.pdf', 10, 'application/pdf')])->assertSessionHasErrors('photo');
    }

    public function test_pages_need_a_profile_or_the_permission(): void
    {
        $player = User::factory()->create();

        $this->get('/coach')->assertRedirect('/login');
        $this->actingAs($player)->get('/coach')->assertRedirect('/coaches/join');
        $this->put('/coach', ['first_name' => 'X'])->assertNotFound();
        $this->get('/admin/coaches')->assertForbidden();
        $this->post('/admin/coaches/import')->assertForbidden();
    }

    public function test_nobody_goes_live_without_saying_yes(): void
    {
        // Said no: not even a Platform admin can put them live.
        $imported = Coach::create(['ref' => 'K0001', 'first_name' => 'David', 'last_name' => 'Lurie', 'record_status' => 'checked', 'consent' => 'no']);

        $this->actingAs($this->admin)->from('/admin/coaches/david-lurie')->post('/admin/coaches/david-lurie/status', ['status' => 'published'])
            ->assertSessionHas('error');
        $this->assertSame('draft', $imported->fresh()->status);

        // Saving it as published from the form keeps it a draft and says why.
        $this->put('/admin/coaches/david-lurie', ['first_name' => 'David', 'last_name' => 'Lurie', 'consent' => 'not_asked', 'record_status' => 'checked', 'status' => 'published'])
            ->assertSessionHas('status', 'Coach updated. It isn’t live yet: the coach hasn’t said yes to being listed.');
        $this->assertSame('draft', $imported->fresh()->status);

        // A sign-up said yes: approving marks it checked and puts it live.
        $signUp = Coach::create(['user_id' => User::factory()->create()->id, 'first_name' => 'Mei', 'last_name' => 'Wong', 'consent' => 'yes', 'status' => 'pending']);
        $this->get('/admin/coaches')->assertOk()->assertSeeInOrder(['Mei Wong', 'David Lurie']);
        $this->get('/admin/coaches/mei-wong')->assertOk()->assertSee('Approve and publish');
        $this->post('/admin/coaches/mei-wong/status', ['status' => 'published'])->assertSessionHas('status', 'Mei Wong is approved and published.');
        $signUp->refresh();
        $this->assertSame(['published', 'checked', 'Dane Admin'], [$signUp->status, $signUp->record_status, $signUp->checked_by]);

        // Their own "no" later takes them off the site.
        $signUp->update(['consent' => 'no']);
        $this->assertNotSame('published', $signUp->fresh()->status);
    }

    public function test_a_sign_up_merges_into_the_coach_we_imported(): void
    {
        $venue = Venue::create(['ref' => 'V0411', 'name' => 'Pickle Park Caulfield', 'state' => 'VIC']);
        $imported = Coach::create(['ref' => 'K0001', 'first_name' => 'David', 'last_name' => 'Lurie', 'state' => 'VIC', 'record_status' => 'checked', 'notes' => 'Pilot ref VIC-C001.', 'bio' => 'Our words.']);
        $imported->venues()->attach($venue);
        $user = User::factory()->create();
        $signUp = Coach::create(['user_id' => $user->id, 'first_name' => 'David', 'last_name' => 'Lurie', 'state' => 'VIC', 'phone' => '0416 098 771', 'consent' => 'yes', 'consent_at' => '2026-12-12', 'status' => 'pending']);

        $this->actingAs($this->admin)->get("/admin/coaches/{$signUp->slug}")->assertOk()->assertSee('Already listed?')->assertSee('Merge into K0001');
        $this->post("/admin/coaches/{$signUp->slug}/merge/{$imported->slug}")->assertRedirect('/admin/coaches/david-lurie');

        $this->assertNull(Coach::withTrashed()->find($signUp->id));
        $imported->refresh();
        $this->assertSame($user->id, $imported->user_id);
        $this->assertSame(['yes', 'pending', 'checked'], [$imported->consent, $imported->status, $imported->record_status]);
        $this->assertSame('0416 098 771', $imported->phone);
        $this->assertSame('Our words.', $imported->bio); // they hadn't written one
        $this->assertSame('Pilot ref VIC-C001.', $imported->notes);
        $this->assertSame(['V0411'], $imported->venues->pluck('ref')->all());

        // From now on the import leaves their words alone, and its "Not asked" doesn't undo their yes.
        $this->import($this->csv([$this->lurie(['Phone' => '0400 000 000', 'Notes' => 'Merged with the sign-up.', 'Venue IDs' => 'V0411'])]))
            ->assertSessionHas('import', fn ($result) => $result['notes'] === ['Row 2 (K0001): David Lurie runs their own profile, so only our checks and notes were updated.']);
        $imported->refresh();
        $this->assertSame('0416 098 771', $imported->phone);
        $this->assertSame('Merged with the sign-up.', $imported->notes);
        $this->assertSame('yes', $imported->consent);
        $this->actingAs($user)->get('/coach')->assertOk()->assertSee('David Lurie');
    }
}
