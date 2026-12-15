<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\Faq;
use App\Models\PageText;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Once;
use Tests\TestCase;

/** The Resource hub (/university), the Video hub (/university/videos), each video's page, and making videos in the article editor. */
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

    private function video(array $attributes = []): Article
    {
        return Article::create($attributes + [
            'type' => 'video', 'title' => 'How to dink at the kitchen line', 'video_source' => 'youtube', 'video_url' => 'https://www.youtube.com/watch?v=abcdefghijk',
            'article_category_id' => $this->technique->id, 'level' => 'beginner', 'author_id' => $this->admin->id,
            'status' => 'published', 'published_at' => now()->subHour(),
        ]);
    }

    public function test_the_hub_leads_to_the_guides_and_the_videos(): void
    {
        $this->guide();
        $this->video();
        Faq::create(['question' => 'What is the kitchen?', 'answer' => 'The non-volley zone.', 'pages' => ['learn/faqs'], 'topic' => 'rules', 'published' => true, 'position' => 1]);

        $this->get('/university')->assertOk()
            ->assertSee('Learn pickleball, the Australian way')
            ->assertSee('Browse by topic')->assertSee('Dinks, drives, third shots')
            ->assertSee('The kitchen rule, explained')
            ->assertSee('How to dink at the kitchen line')->assertSee('Technique · Beginner')
            ->assertSee('Quick answers')->assertSee('See all the questions')->assertDontSee('What is the kitchen?');

        // The wording is edited in Content > Pages.
        PageText::create(['page' => 'learn', 'key' => 'title', 'value' => 'Get better at pickleball']);
        Cache::forget('page_texts');
        Once::flush();
        $this->get('/university')->assertSee('Get better at pickleball')->assertDontSee('the Australian way');

        // Old /learn/{slug} article links still redirect.
        $this->get('/learn/the-kitchen-rule-explained')->assertRedirect('/university/articles/the-kitchen-rule-explained');
    }

    public function test_searching_the_hub_looks_through_guides_and_videos(): void
    {
        $this->guide();
        $this->video(['title' => 'Third shot drop: when and how', 'excerpt' => 'The soft shot after the return.']);

        $this->get('/university?q=kitchen')->assertOk()->assertSee('The kitchen rule, explained')->assertDontSee('Third shot drop')->assertSee('noindex', false);
        $this->get('/university?q=soft shot')->assertOk()->assertSee('Third shot drop')->assertDontSee('The kitchen rule, explained');
        $this->get('/university?q=zzz')->assertOk()->assertSee('Nothing matches');
    }

    public function test_the_video_hub_has_a_featured_video_rows_by_topic_and_replays(): void
    {
        $this->video(['title' => 'Your first serve', 'published_at' => now()->subMinutes(5)]);
        $this->video(['title' => 'Scoring explained', 'video_featured' => true, 'published_at' => now()->subDays(3)]);
        $this->video(['title' => 'State titles mixed doubles final', 'video_replay' => true, 'video_presenter' => 'NSW']);
        $this->video(['title' => 'Draft drill', 'status' => 'draft', 'published_at' => null]);

        $hub = $this->get('/university/videos')->assertOk()->assertSee('Featured')->assertSee('Watch the video')
            ->assertSee('Your first serve')->assertSee('Tournament replays')->assertSee('State titles mixed doubles final')
            ->assertDontSee('Draft drill');
        // The featured one leads, even though it's older.
        $this->assertLessThan(strpos($hub->getContent(), 'Your first serve'), strpos($hub->getContent(), 'Scoring explained'));

        $this->get('/university/videos?topic=technique')->assertOk()->assertSee('Technique videos')->assertSee('Your first serve')->assertDontSee('State titles mixed');
        $this->get('/university/videos?kind=replay')->assertOk()->assertSee('State titles mixed doubles final')->assertDontSee('Your first serve');
        $this->get('/university/videos?q=scoring')->assertOk()->assertSee('Scoring explained')->assertDontSee('Your first serve');
    }

    public function test_a_video_page_plays_on_click_and_links_its_guide(): void
    {
        $guide = $this->guide();
        $video = $this->video([
            'video_presenter' => 'Sam Coach', 'body' => '<h2>Three steps</h2><p>Three steps to a steady dink.</p>',
            'video_chapters' => Article::parseChapters("0:00 Grip and ready position\n1:05 Soft hands and the lift"),
            'video_transcript' => 'Welcome to the kitchen.', 'guide_id' => $guide->id,
            'faq' => [['question' => 'How soft is a dink?', 'answer' => 'Soft enough to land in the kitchen.']],
        ]);
        $this->video(['title' => 'Your first serve']);

        $this->get('/university/videos/how-to-dink-at-the-kitchen-line')->assertOk()
            ->assertSee('Technique · Sam Coach · Published')
            ->assertSee('Three steps to a steady dink.')
            ->assertSee('In this video')->assertSee('Soft hands and the lift')->assertSee('@click.prevent="play(65)"', false)
            ->assertSee('Read the transcript')->assertSee('Welcome to the kitchen.')
            ->assertSee('Read the full guide')->assertSee($guide->url())
            ->assertSee('Up next')->assertSee('Your first serve')
            ->assertSee('How soft is a dink?')->assertSee('"@type":"FAQPage"', false)
            ->assertSee('"@type":"VideoObject"', false)->assertSee('"thumbnailUrl":"https://i.ytimg.com/vi/abcdefghijk/hqdefault.jpg"', false)
            // Nothing from YouTube loads until it's played.
            ->assertDontSee('<iframe src', false);

        // Drafts are for editors only.
        $video->update(['status' => 'draft']);
        $this->get($video->url())->assertNotFound();
        $this->actingAs($this->admin)->get($video->url())->assertOk()->assertSee('Preview:');
    }

    public function test_new_video_opens_the_article_editor_with_video_chosen(): void
    {
        $this->actingAs($this->admin)->get('/admin/articles?type=video')->assertOk()->assertSee('No videos yet');
        $this->get('/admin/articles/create?type=video')->assertOk()
            ->assertSee('Add video')->assertSee('YouTube link')->assertSee('Chapters and transcript')
            ->assertSee('name="type" :value="type" value="video"', false);
        $this->get('/admin/articles/create')->assertOk()->assertSee('name="type" :value="type" value="text"', false);
    }

    public function test_a_video_from_youtube_is_saved_like_an_article(): void
    {
        $this->actingAs($this->admin);
        $form = ['type' => 'video', 'video_source' => 'youtube', 'title' => 'How to dink', 'body' => '', 'intent' => 'save'];

        $this->post('/admin/articles', ['video_url' => 'not a link'] + $form)->assertSessionHasErrors('video_url');
        // A video needs the video, not writing, before it goes live.
        $this->post('/admin/articles', ['video_url' => '', 'intent' => 'publish'] + $form)->assertSessionHasErrors('video_url');

        $this->post('/admin/articles', [
            'video_url' => 'https://youtu.be/abcdefghijk?si=share', 'video_presenter' => 'Sam Coach', 'video_featured' => '1',
            'video_chapters' => "0:00 Grip\n[1:02:03] - The long bit\nno time here", 'article_category_id' => $this->technique->id,
            'intent' => 'publish',
        ] + $form)->assertRedirect();

        $video = Article::sole();
        $this->assertTrue($video->isVideo());
        $this->assertTrue($video->isLive());
        $this->assertSame('https://www.youtube.com/watch?v=abcdefghijk', $video->video_url);
        $this->assertSame('abcdefghijk', $video->youtubeId());
        $this->assertTrue($video->video_featured);
        $this->assertSame([['time' => '0:00', 'seconds' => 0, 'title' => 'Grip'], ['time' => '1:02:03', 'seconds' => 3723, 'title' => 'The long bit']], $video->video_chapters);
        $this->assertSame('/university/videos/how-to-dink', $video->path());

        // Only in the video hub, never in the guides.
        $this->get('/university/videos')->assertSee('How to dink');
        $this->get('/university/articles')->assertDontSee('How to dink');
        $this->get('/university/articles/how-to-dink')->assertRedirect('/university/videos/how-to-dink')->assertStatus(301);
        $this->get('/admin/articles?type=video')->assertSee('How to dink');
        $this->get('/admin/articles?type=text')->assertDontSee('How to dink');
    }

    public function test_a_video_can_be_a_link_to_a_file_or_vimeo(): void
    {
        $this->actingAs($this->admin);
        $form = ['type' => 'video', 'video_source' => 'url', 'title' => 'Club drills', 'intent' => 'save'];

        $this->post('/admin/articles', ['video_url' => 'http://example.com/clip.mp4'] + $form)->assertSessionHasErrors('video_url');
        $this->post('/admin/articles', ['video_url' => 'https://example.com/page'] + $form)->assertSessionHasErrors('video_url');
        $this->post('/admin/articles', ['video_url' => 'https://cdn.example.com/clips/drills.mp4'] + $form)->assertSessionHasNoErrors();

        $video = Article::sole();
        $video->update(['status' => 'published', 'published_at' => now()->subMinute()]);
        $this->get($video->url())->assertOk()
            ->assertSee('<source src="https://cdn.example.com/clips/drills.mp4" type="video/mp4">', false)
            ->assertSee('"contentUrl":"https://cdn.example.com/clips/drills.mp4"', false);

        $this->put("/admin/articles/{$video->id}", ['video_url' => 'https://vimeo.com/76979871'] + $form)->assertSessionHasNoErrors();
        $this->assertSame('76979871', $video->fresh()->vimeoId());
        $this->get($video->url())->assertSee('https://player.vimeo.com/video/76979871', false)->assertDontSee('<source', false);
    }

    public function test_a_video_can_be_uploaded(): void
    {
        $public = sys_get_temp_dir().'/pickleball-public-'.uniqid();
        mkdir($public);
        $this->app->usePublicPath($public);
        $this->withoutVite();
        $this->actingAs($this->admin);
        $form = ['type' => 'video', 'video_source' => 'upload', 'title' => 'Our club final', 'intent' => 'save'];

        $this->post('/admin/articles', ['video_file' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')] + $form)->assertSessionHasErrors('video_file');
        $this->post('/admin/articles', ['video_file' => UploadedFile::fake()->create('Club Final.mp4', 100, 'video/mp4')] + $form)->assertSessionHasNoErrors();

        $video = Article::sole();
        $this->assertStringStartsWith('uploads/videos/', $video->video_path);
        $this->assertStringContainsString('club-final-', $video->video_path);
        $this->assertFileExists($public.'/'.$video->video_path);
        $first = $video->video_path;

        // Publishing keeps the file it already has.
        $this->put("/admin/articles/{$video->id}", ['intent' => 'publish'] + $form)->assertSessionHasNoErrors();
        $this->get($video->fresh()->url())->assertSee('<source src="'.asset($first).'"', false);

        // Switching to YouTube deletes the upload.
        $this->put("/admin/articles/{$video->id}", ['video_source' => 'youtube', 'video_url' => 'abcdefghijk'] + $form)->assertSessionHasNoErrors();
        $this->assertNull($video->fresh()->video_path);
        $this->assertFileDoesNotExist($public.'/'.$first);

        File::deleteDirectory($public);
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
            $this->assertSame('abcdefghijk', Article::parseYoutube($link), $link);
        }
        $this->assertNull(Article::parseYoutube('https://vimeo.com/12345'));
        $this->assertNull(Article::parseYoutube('https://evil.example/watch?v=abcdefghijk'));
    }

    public function test_the_menus_and_sitemap_include_the_hubs(): void
    {
        $this->video();

        $this->get('/university')->assertSee('href="'.url('/university').'"', false);
        $this->get('/sitemaps/pages.xml')->assertSee(route('learn'));
        $this->get('/sitemaps/articles.xml')->assertSee(route('videos'))->assertSee(url('/university/videos/how-to-dink-at-the-kitchen-line'));
    }
}
