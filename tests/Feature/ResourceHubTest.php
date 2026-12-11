<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\Faq;
use App\Models\PageText;
use App\Models\Role;
use App\Models\User;
use App\Models\Video;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Once;
use Tests\TestCase;

/** The Resource hub (/learn), the Video hub (/learn/videos), each video's page, and Videos in the admin. */
class ResourceHubTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private ArticleCategory $technique;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create()->assignRole(Role::SUPER_ADMIN);
        $this->technique = ArticleCategory::create(['name' => 'Technique', 'slug' => 'technique', 'description' => 'Dinks, drives, third shots', 'in_menu' => true, 'active' => true]);
    }

    private function guide(array $attributes = []): Article
    {
        return Article::create($attributes + [
            'title' => 'The kitchen rule, explained', 'body' => '<p>Stay out when you volley.</p>', 'author_id' => $this->admin->id,
            'status' => 'published', 'published_at' => now()->subDay(), 'article_category_id' => $this->technique->id,
        ]);
    }

    private function video(array $attributes = []): Video
    {
        return Video::create($attributes + [
            'title' => 'How to dink at the kitchen line', 'youtube_id' => 'abcdefghijk', 'kind' => 'video',
            'article_category_id' => $this->technique->id, 'level' => 'beginner',
            'status' => 'published', 'published_at' => now()->subHour(),
        ]);
    }

    public function test_the_hub_leads_to_the_guides_and_the_videos(): void
    {
        $this->guide();
        $this->video();
        Faq::create(['question' => 'What is the kitchen?', 'answer' => 'The non-volley zone.', 'pages' => ['learn'], 'published' => true, 'position' => 1]);

        $this->get('/learn')->assertOk()
            ->assertSee('Learn pickleball, the Australian way')
            ->assertSee('Browse by topic')->assertSee('Dinks, drives, third shots')
            ->assertSee('The kitchen rule, explained')
            ->assertSee('How to dink at the kitchen line')->assertSee('Technique · Beginner')
            ->assertSee('Quick answers')->assertSee('What is the kitchen?');

        // The wording is edited in Content > Pages.
        PageText::create(['page' => 'learn', 'key' => 'title', 'value' => 'Get better at pickleball']);
        Cache::forget('page_texts');
        Once::flush();
        $this->get('/learn')->assertSee('Get better at pickleball')->assertDontSee('the Australian way');

        // Old /learn/{slug} article links still redirect.
        $this->get('/learn/the-kitchen-rule-explained')->assertRedirect('/university/articles/the-kitchen-rule-explained');
    }

    public function test_searching_the_hub_looks_through_guides_and_videos(): void
    {
        $this->guide();
        $this->video(['title' => 'Third shot drop: when and how', 'summary' => 'The soft shot after the return.']);

        $this->get('/learn?q=kitchen')->assertOk()->assertSee('The kitchen rule, explained')->assertDontSee('Third shot drop')->assertSee('noindex', false);
        $this->get('/learn?q=soft shot')->assertOk()->assertSee('Third shot drop')->assertDontSee('The kitchen rule, explained');
        $this->get('/learn?q=zzz')->assertOk()->assertSee('Nothing matches');
    }

    public function test_the_video_hub_has_a_featured_video_rows_by_topic_and_replays(): void
    {
        $this->video(['title' => 'Your first serve', 'published_at' => now()->subMinutes(5)]);
        $this->video(['title' => 'Scoring explained', 'featured' => true, 'published_at' => now()->subDays(3)]);
        $this->video(['title' => 'State titles mixed doubles final', 'kind' => 'replay', 'presenter' => 'NSW']);
        $this->video(['title' => 'Draft drill', 'status' => 'draft', 'published_at' => null]);

        $hub = $this->get('/learn/videos')->assertOk()->assertSee('Featured')->assertSee('Watch the video')
            ->assertSee('Your first serve')->assertSee('Tournament replays')->assertSee('State titles mixed doubles final')
            ->assertDontSee('Draft drill');
        // The featured one leads, even though it's older.
        $this->assertLessThan(strpos($hub->getContent(), 'Your first serve'), strpos($hub->getContent(), 'Scoring explained'));

        $this->get('/learn/videos?topic=technique')->assertOk()->assertSee('Technique videos')->assertSee('Your first serve')->assertDontSee('State titles mixed');
        $this->get('/learn/videos?kind=replay')->assertOk()->assertSee('State titles mixed doubles final')->assertDontSee('Your first serve');
        $this->get('/learn/videos?q=scoring')->assertOk()->assertSee('Scoring explained')->assertDontSee('Your first serve');
    }

    public function test_a_video_page_plays_on_click_and_links_its_guide(): void
    {
        $guide = $this->guide();
        $video = $this->video([
            'presenter' => 'Sam Coach', 'summary' => 'Three steps to a steady dink.',
            'chapters' => Video::parseChapters("0:00 Grip and ready position\n1:05 Soft hands and the lift"),
            'transcript' => 'Welcome to the kitchen.', 'article_id' => $guide->id,
        ]);
        $this->video(['title' => 'Your first serve']);

        $this->get('/learn/videos/how-to-dink-at-the-kitchen-line')->assertOk()
            ->assertSee('Technique · Sam Coach · Published')
            ->assertSee('Three steps to a steady dink.')
            ->assertSee('In this video')->assertSee('Soft hands and the lift')->assertSee('@click.prevent="play(65)"', false)
            ->assertSee('Read the transcript')->assertSee('Welcome to the kitchen.')
            ->assertSee('Read the full guide')->assertSee($guide->url())
            ->assertSee('Up next')->assertSee('Your first serve')
            ->assertSee('"@type":"VideoObject"', false)
            // Nothing from YouTube loads until it's played.
            ->assertDontSee('<iframe src', false);

        // Drafts are for editors only.
        $video->update(['status' => 'draft']);
        $this->get($video->url())->assertNotFound();
        $this->actingAs($this->admin)->get($video->url())->assertOk()->assertSee('Preview:');
    }

    public function test_editors_add_videos_from_a_youtube_link(): void
    {
        $this->actingAs($this->admin)->get('/admin/videos')->assertOk()->assertSee('No videos yet');

        $this->post('/admin/videos', ['youtube' => 'not a link', 'title' => 'X', 'kind' => 'video', 'status' => 'draft'])
            ->assertSessionHasErrors('youtube');

        $this->post('/admin/videos', [
            'youtube' => 'https://youtu.be/abcdefghijk?si=share', 'title' => 'How to dink', 'kind' => 'video', 'status' => 'published',
            'article_category_id' => $this->technique->id, 'level' => 'beginner', 'featured' => '1',
            'chapters' => "0:00 Grip\n[1:02:03] - The long bit\nno time here",
        ])->assertRedirect();

        $video = Video::sole();
        $this->assertSame('abcdefghijk', $video->youtube_id);
        $this->assertSame('how-to-dink', $video->slug);
        $this->assertTrue($video->featured);
        $this->assertNotNull($video->published_at);
        $this->assertSame([['time' => '0:00', 'seconds' => 0, 'title' => 'Grip'], ['time' => '1:02:03', 'seconds' => 3723, 'title' => 'The long bit']], $video->chapters);
        $this->get('/admin/videos')->assertSee('How to dink');

        // A Viewer can look but not change anything; editing needs videos.update.
        $viewer = User::factory()->create()->assignRole('Viewer');
        $this->actingAs($viewer)->get('/admin/videos')->assertOk();
        $this->actingAs($viewer)->get("/admin/videos/{$video->slug}/edit")->assertForbidden();
        $this->actingAs($viewer)->delete("/admin/videos/{$video->slug}")->assertForbidden();

        $this->actingAs($this->admin)->delete("/admin/videos/{$video->slug}")->assertRedirect('/admin/videos');
        $this->assertDatabaseCount('videos', 0);
    }

    public function test_only_people_who_can_publish_change_a_videos_status(): void
    {
        $video = $this->video(['status' => 'draft', 'published_at' => null]);
        $role = Role::create(['name' => 'Video helper', 'guard_name' => 'web']);
        $role->givePermissionTo(['videos.view', 'videos.update']);
        $helper = User::factory()->create()->assignRole($role);

        $form = ['youtube' => $video->youtube_id, 'title' => 'Renamed', 'kind' => 'video', 'status' => 'published'];
        $this->actingAs($helper)->put("/admin/videos/{$video->slug}", $form)->assertForbidden();
        $this->actingAs($helper)->put("/admin/videos/{$video->slug}", ['status' => 'draft'] + $form)->assertRedirect();
        $this->assertSame('Renamed', $video->fresh()->title);
        $this->assertSame('draft', $video->fresh()->status);
    }

    public function test_youtube_links_of_every_shape_give_the_id(): void
    {
        foreach ([
            'abcdefghijk',
            'https://www.youtube.com/watch?v=abcdefghijk',
            'https://www.youtube.com/watch?feature=share&v=abcdefghijk&t=30s',
            'youtube.com/shorts/abcdefghijk',
            'https://m.youtube.com/live/abcdefghijk?feature=share',
            'https://www.youtube-nocookie.com/embed/abcdefghijk',
            'https://youtu.be/abcdefghijk',
        ] as $link) {
            $this->assertSame('abcdefghijk', Video::youtubeId($link), $link);
        }
        $this->assertNull(Video::youtubeId('https://vimeo.com/12345'));
        $this->assertNull(Video::youtubeId('https://evil.example/watch?v=abcdefghijk'));
    }

    public function test_the_menus_and_sitemap_include_the_hubs(): void
    {
        $this->video();

        $this->get('/learn')->assertSee('href="'.url('/learn').'"', false);
        $this->get('/sitemaps/pages.xml')->assertSee(route('learn'));
        $this->get('/sitemaps/articles.xml')->assertSee(route('videos'))->assertSee(url('/learn/videos/how-to-dink-at-the-kitchen-line'));
    }
}
