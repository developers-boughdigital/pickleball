<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Club;
use App\Models\Paddle;
use App\Models\User;
use App\Models\Venue;
use Database\Seeders\GearDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** The live site has no "for example", "e.g." or test notes where players can see them. */
class ExampleWordingTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_migration_cleans_example_wording_from_saved_content(): void
    {
        $club = Club::create(['name' => 'Noosa Pickleball', 'state' => 'QLD', 'session_times_text' => 'Indoor (e.g. 9–11am intermediate+)', 'leagues_text' => 'Graded leagues e.g. 3.0 to 3.49']);
        $venue = Venue::create(['name' => 'Kariong Tennis Courts', 'state' => 'NSW']);
        $session = $club->sessions()->create(['venue_id' => $venue->id, 'weekday' => 1, 'starts_at' => '09:00', 'ends_at' => '11:00',
            'notes' => 'EXAMPLE added 27 Nov 2026 to preview the venue page design. Not Coasties’ real timetable: replace or delete.']);
        DB::table('article_categories')->insert(['name' => 'Expert Tips', 'slug' => 'expert-tips', 'description' => 'Bands mapped to DUPR, moving between levels (e.g. 3.5 to 4.0), coach panels']);
        DB::table('contact_fields')->where('key', 'email')->update(['placeholder' => 'you@example.com']);

        (require database_path('migrations/2026_12_12_170000_remove_example_wording.php'))->up();

        $club->refresh();
        $this->assertSame('Indoor (9–11am intermediate+)', $club->session_times_text);
        $this->assertSame('Graded leagues like 3.0 to 3.49', $club->leagues_text);
        $this->assertNull($session->fresh()->notes);
        $this->assertStringContainsString('not Coasties’ real one', $session->fresh()->checked_by);
        $this->assertSame('Bands mapped to DUPR, moving up a level (3.5 to 4.0), coach panels', DB::table('article_categories')->value('description'));
        $this->assertSame('Your email address', DB::table('contact_fields')->where('key', 'email')->value('placeholder'));
    }

    public function test_gear_gets_real_shop_links_and_loses_test_labels(): void
    {
        $this->seed(GearDemoSeeder::class);
        // As it was set up before: placeholder links and labels, and a shop with no Australian site.
        DB::table('paddle_prices')->update(['url' => DB::raw("'https://example.com/shop/' || id")]);
        DB::table('paddle_shops')->update(['website' => null]);
        DB::table('paddle_shops')->where('name', 'Tennis Warehouse')->update(['name' => 'Pickleball Superstore', 'slug' => 'pickleball-superstore', 'location' => 'QLD']);
        DB::table('paddle_brands')->where('name', 'Ironbark')->update(['origin' => 'Australian brand, Geelong (test data)']);
        DB::table('paddle_brands')->where('name', 'JOOLA')->update(['website' => 'https://example.com/joola']);

        (require database_path('migrations/2026_12_12_180000_give_gear_real_shop_links.php'))->up();

        $this->assertSame(0, DB::table('paddle_prices')->where('url', 'like', '%example.com%')->count());
        $this->assertSame(0, DB::table('paddle_brands')->where('origin', 'like', '%test data%')->orWhere('website', 'like', '%example.com%')->count());
        $this->assertSame('Australian brand, Geelong', DB::table('paddle_brands')->where('name', 'Ironbark')->value('origin'));
        $this->assertSame('https://joola.com.au', DB::table('paddle_brands')->where('name', 'JOOLA')->value('website'));
        $this->assertFalse(DB::table('paddle_shops')->where('name', 'Pickleball Superstore')->exists());
        $warehouse = DB::table('paddle_shops')->where('name', 'Tennis Warehouse')->first();
        $this->assertSame('tennis-warehouse', $warehouse->slug);
        $this->assertSame($warehouse->website, DB::table('paddle_prices')->where('shop_id', $warehouse->id)->value('url'));

        // The paddle pages show real shop links only.
        $paddle = Paddle::query()->where('status', 'published')->first();
        $this->get($paddle->url())->assertOk()->assertDontSee('example.com')->assertDontSee('test data');
    }

    /** Public pages, emails and messages: admin screens and code comments aside. */
    public function test_public_wording_has_no_for_example(): void
    {
        $files = collect(File::allFiles(resource_path('views')))
            ->reject(fn ($file) => str_contains($file->getPathname(), DIRECTORY_SEPARATOR.'admin'.DIRECTORY_SEPARATOR))
            ->merge(File::allFiles(app_path('Notifications')))
            ->push(new \SplFileInfo(app_path('Http/Controllers/ContactController.php')));

        foreach ($files as $file) {
            // Blade and PHP comments are for developers.
            $text = preg_replace(['~\{\{--.*?--\}\}~s', '~/\*.*?\*/~s', '~^\s*//.*$~m'], '', file_get_contents($file->getPathname()));
            $this->assertDoesNotMatchRegularExpression('~for example|\be\.g\.|example\.com|\bdemo\b|\bdummy\b|\blorem\b|test data~i', $text, $file->getFilename());
        }
    }

    public function test_starter_content_loses_demo_wording(): void
    {
        $author = User::factory()->create();
        $article = Article::create(['title' => 'Pickleball scoring explained, with a worked example', 'calendar_id' => 'ED-901', 'author_id' => $author->id,
            'excerpt' => 'What you need to know about pickleball scoring explained, with a worked example, in plain words.',
            'featured_image' => 'uploads/articles/demo/demo-1.webp', 'featured_image_alt' => 'Pickleball scoring explained, with a worked example']);
        // Someone's own article with the same title is left alone.
        $own = Article::create(['title' => 'Pickleball scoring explained, with a worked example', 'author_id' => $author->id]);
        DB::table('editorial_plans')->insert(['planned_for' => now()->toDateString(), 'topic' => 'Footwork patterns at the kitchen line', 'notes' => 'Demo', 'created_at' => now(), 'updated_at' => now()]);
        $club = Club::create(['name' => 'Gold Coast Pickleball', 'state' => 'QLD', 'membership_notes' => 'On-site pro shop with 50+ demo paddles.']);

        (require database_path('migrations/2026_12_13_110000_use_real_wording_for_starter_data.php'))->up();

        $article->refresh();
        $this->assertSame('Pickleball scoring explained, point by point', $article->title);
        $this->assertSame('pickleball-scoring-explained-point-by-point', $article->slug);
        $this->assertStringContainsString('scoring explained, point by point, in plain words', $article->excerpt);
        $this->assertSame('uploads/articles/starter/court-1.webp', $article->featured_image);
        $this->assertSame('Pickleball scoring explained, with a worked example', $own->fresh()->title);
        $this->assertNull(DB::table('editorial_plans')->value('notes'));
        $this->assertSame('On-site pro shop with 50+ paddles to try.', $club->fresh()->membership_notes);
    }
}
