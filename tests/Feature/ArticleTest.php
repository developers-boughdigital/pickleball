<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\ArticleTag;
use App\Models\Club;
use App\Models\EditorialPlan;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Models\Venue;
use App\Support\Articles\Ai;
use App\Support\Articles\AiStream;
use App\Support\Articles\ClaudeStream;
use App\Support\Articles\DraftFailed;
use App\Support\Articles\DraftWriter;
use App\Support\Articles\Html;
use App\Support\Articles\OpenAiStream;
use App\Support\Articles\Shortcodes;
use App\Support\Articles\SourceReader;
use App\Support\Articles\Studio;
use Database\Seeders\ArticleCategoriesSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Generator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The article studio, from drafting to publishing, plus tags, categories and the University pages. */
class ArticleTest extends TestCase
{
    use RefreshDatabase;

    private const DRAFT = <<<'TEXT'
        TITLE: Pickleball rules for beginners
        META_TITLE: Pickleball rules explained simply
        META_DESCRIPTION: The serve, the kitchen and scoring, explained for your first game.
        KEY_ANSWER: Serve underarm, let the ball bounce once each side, and stay out of the kitchen when you volley.
        EXCERPT: Everything you need to know before your first game.
        TAGS: Topic: Rules; Level: New
        ---
        Pickleball is easy to pick up. Here are the rules that matter in your first game, with enough detail to step onto a court and play a full game with confidence today.

        ## What is the serve?

        Serve **underarm** and diagonally. <script>alert(1)</script>

        | Fault | Call |
        | --- | --- |
        | Foot fault | Fault |

        [venue-finder level="new"]
        ===FAQ===
        Q: Can you serve overarm?
        A: No. The serve must be underarm.
        Q: Is the kitchen line in?
        A: On a serve it is a fault.
        ===SOURCES===
        USA Pickleball rulebook | https://usapickleball.org/rules
        ===FACTS===
        - Net height 86.4 cm in the centre (rulebook 3.B.7)
        ===IMAGES===
        - Court diagram with the kitchen shaded | Diagram of a pickleball court with the kitchen shaded
        TEXT;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Shortcodes::flush();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create(['name' => 'Edie Editor'])->assignRole(Role::SUPER_ADMIN);
        $this->fakeClaude(self::DRAFT);
    }

    /** Fakes the AI streaming $reply line by line, and serves source pages without the network. */
    private function fakeClaude(string $reply, bool $configured = true, string $stopReason = 'end_turn'): void
    {
        $this->app->instance(AiStream::class, new class($reply, $configured, $stopReason) extends AiStream
        {
            public array $prompts = [];

            public function __construct(private string $reply, private bool $configured, private string $stop) {}

            public function isConfigured(): bool
            {
                return $this->configured;
            }

            public function stream(string $system, string $prompt): Generator
            {
                $this->prompts[] = $system."\n".$prompt;
                foreach (preg_split('/(?<=\n)/', $this->reply) as $line) {
                    yield $line;
                }
                $this->stopReason = $this->stop;
            }
        });

        $this->app->instance(SourceReader::class, new class extends SourceReader
        {
            public function read(string $url): array
            {
                return str_contains($url, 'broken')
                    ? ['url' => $url, 'title' => null, 'text' => '', 'cut' => false, 'error' => 'We couldn’t reach that page.']
                    : ['url' => $url, 'title' => 'Official rules', 'text' => 'The serve must be made underarm.', 'cut' => false, 'error' => null];
            }
        });
    }

    private function article(array $attributes = []): Article
    {
        return Article::create($attributes + ['title' => 'How to serve', 'body' => '<p>Underarm, every time.</p>', 'author_id' => $this->admin->id]);
    }

    private function live(array $attributes = []): Article
    {
        return $this->article($attributes + ['status' => 'published', 'published_at' => now()->subDay()]);
    }

    /** The editor form's fields, as the browser would send them. */
    private function form(Article $article, array $changes = []): array
    {
        return $changes + ['title' => $article->title, 'slug' => $article->slug, 'body' => $article->body, 'intent' => 'save'];
    }

    private function writer(): User
    {
        return User::factory()->create(['name' => 'Wren Writer'])->assignRole('Writer');
    }

    public function test_the_studio_screens_open_and_a_viewer_can_look_but_not_write(): void
    {
        $article = $this->article();

        foreach (['/admin/articles', '/admin/articles?status=bin', '/admin/articles/create', '/admin/articles/claude', '/admin/articles/calendar',
            '/admin/articles/categories', '/admin/articles/categories?new=1', '/admin/articles/tags', '/admin/articles/tags?group=location',
            '/admin/articles/tags?group=venue', '/admin/articles/settings', "/admin/articles/{$article->id}/edit", "/admin/articles/{$article->id}/revisions", '/dashboard'] as $page) {
            $this->actingAs($this->admin)->get($page)->assertOk();
        }
        $this->get('/admin/articles')->assertSee('How to serve')->assertSee('New article')->assertSee('In review')->assertSee('Bin');

        $viewer = User::factory()->create()->assignRole('Viewer');
        $this->actingAs($viewer)->get('/admin/articles')->assertOk()->assertDontSee('Write it myself');
        $this->get('/admin/articles/create')->assertForbidden();
        $this->get("/admin/articles/{$article->id}/edit")->assertForbidden();
    }

    public function test_a_brief_becomes_a_draft_written_by_claude(): void
    {
        $category = ArticleCategory::create(['name' => 'Rules and Scoring', 'description' => 'Rules, scoring and serving']);
        ArticleTag::create(['name' => 'Rules', 'group' => 'topic']);
        $this->live(['title' => 'The kitchen rule explained', 'slug' => 'kitchen-rule']);

        $this->actingAs($this->admin)->post('/admin/articles/claude', [
            'mode' => 'urls',
            'topic' => 'pickleball rules for beginners',
            'primary_keyword' => 'pickleball rules',
            'secondary_keywords' => 'rules of pickleball; pickleball rules australia',
            'sources' => ['https://example.com/rules', '', 'https://broken.example.com/page'],
            'instructions' => 'For people who have never played.',
            'length' => 'news',
            'include' => ['faq', 'links', 'data'],
            'article_category_id' => $category->id,
            'level' => 'new',
            'format' => 'Guide',
        ])->assertRedirect();

        $article = Article::where('writing_status', 'pending')->sole();
        $this->assertSame(['https://example.com/rules', 'https://broken.example.com/page'], $article->brief['sources']);
        $this->assertSame('new', $article->level);
        $this->assertSame('pickleball rules', $article->primary_keyword);
        $this->get("/admin/articles/{$article->id}/edit")->assertOk()->assertSee('Claude is writing the draft');

        $stream = $this->post("/admin/articles/{$article->id}/write")->assertOk()->streamedContent();
        $events = collect(explode("\n", trim($stream)))->map(fn (string $line) => json_decode($line, true));

        $this->assertSame('done', $events->last()['type']);
        $this->assertTrue($events->contains(fn ($event) => $event['type'] === 'status' && str_contains($event['text'], 'Couldn’t use https://broken.example.com/page')));

        // The prompt carries the source, the brief, the house style, our numbers and linkable articles.
        $prompt = app(AiStream::class)->prompts[0];
        foreach (['The serve must be made underarm.', 'For people who have never played.', 'about 600 words', 'Rules and Scoring', 'Primary keyword (Australian searches): pickleball rules',
            'Level of reader: New', 'Never use em dashes', 'Our directory, published listings by state', '/university/articles/kitchen-rule', 'Write an FAQ'] as $expected) {
            $this->assertStringContainsString($expected, $prompt);
        }
        $this->assertStringNotContainsString('Shortcodes, each on a line', $prompt, 'Shortcodes weren’t ticked.');

        $article->refresh();
        $this->assertSame('done', $article->writing_status);
        $this->assertSame('Pickleball rules for beginners', $article->title);
        $this->assertSame('pickleball-rules-for-beginners', $article->slug);
        $this->assertSame('Pickleball rules explained simply', $article->meta_title);
        $this->assertStringStartsWith('Serve underarm', $article->key_answer);
        $this->assertSame('draft', $article->status);
        $this->assertStringContainsString('<h2>What is the serve?</h2>', $article->body);
        $this->assertStringContainsString('<table>', $article->body);
        $this->assertStringNotContainsString('<script', $article->body);
        $this->assertStringNotContainsString('===FAQ===', $article->body);
        $this->assertSame([['question' => 'Can you serve overarm?', 'answer' => 'No. The serve must be underarm.'], ['question' => 'Is the kitchen line in?', 'answer' => 'On a serve it is a fault.']], $article->faq);
        $this->assertSame([['title' => 'USA Pickleball rulebook', 'url' => 'https://usapickleball.org/rules']], $article->sources);
        $this->assertSame(['Net height 86.4 cm in the centre (rulebook 3.B.7)'], $article->brief['facts']);
        $this->assertSame('Court diagram with the kitchen shaded', $article->brief['images'][0]['brief']);

        // "Topic: Rules" reuses the tag; "Level: New" is new, in the Level group.
        $this->assertEqualsCanonicalizing(['topic:Rules', 'level:New'], $article->tags->map(fn ($tag) => "{$tag->group}:{$tag->name}")->all());
        $this->assertSame('Claude’s draft', $article->revisions()->sole()->note);

        // A second request can't start the same draft again.
        $this->post("/admin/articles/{$article->id}/write")->assertStatus(409);
        $this->get("/admin/articles/{$article->id}/edit")->assertOk()->assertSee('Checks before publishing')->assertSee('Facts to check')->assertSee('Publish now');
    }

    public function test_a_failed_draft_says_why_and_can_be_tried_again(): void
    {
        $this->fakeClaude(self::DRAFT, configured: false);
        $this->actingAs($this->admin)->post('/admin/articles/claude', ['topic' => 'Dinking drills'])->assertRedirect();
        $article = Article::sole();

        $stream = $this->post("/admin/articles/{$article->id}/write")->streamedContent();
        $this->assertStringContainsString('"type":"error"', $stream);
        $this->assertStringContainsString('API key', $stream);
        $this->assertSame('failed', $article->refresh()->writing_status);

        $this->get("/admin/articles/{$article->id}/edit")->assertOk()->assertSee('Try again')->assertSee('Add the API key in System Settings');

        $this->fakeClaude(self::DRAFT);
        $this->put("/admin/articles/{$article->id}/brief", ['topic' => 'Dinking drills for doubles', 'mode' => 'paste', 'pasted' => 'Results: Smith def. Lee 11-7.'])->assertRedirect();
        $this->assertSame('pending', $article->refresh()->writing_status);
        $this->post("/admin/articles/{$article->id}/write")->streamedContent();
        $this->assertSame('done', $article->refresh()->writing_status);
        $this->assertStringContainsString('<pasted_text>', app(AiStream::class)->prompts[0]);
    }

    public function test_add_article_opens_the_editor_and_saves_every_field(): void
    {
        $main = ArticleCategory::create(['name' => 'Club news']);
        $other = ArticleCategory::create(['name' => 'Events']);
        $tag = ArticleTag::create(['name' => 'Events', 'group' => 'event']);

        $this->actingAs($this->admin)->get('/admin/articles/create')->assertOk()
            ->assertSee('Key answer')->assertSee('Questions people ask')->assertSee('Sources')->assertSee('Meta title')
            ->assertSee('YouTube')->assertSee('Table')->assertSee('Shortcode')->assertSee('HTML')->assertSee('Save draft')->assertDontSee('Move to bin');

        $this->post('/admin/articles', ['intent' => 'save'])->assertSessionHasErrors('title');
        $this->assertSame(0, Article::count());

        $this->post('/admin/articles', [
            'title' => 'Club news for March',
            'key_answer' => 'Three clubs joined in March.',
            'body' => '<p>Three new clubs joined this month.</p><table><tbody><tr><th>Club</th><th colspan="2" style="x">State</th></tr></tbody></table>',
            'faq' => [['question' => 'Who joined?', 'answer' => 'Three clubs.'], ['question' => '', 'answer' => '']],
            'sources' => [['title' => 'Club newsletter', 'url' => 'https://example.com/news'], ['title' => '', 'url' => '']],
            'meta_title' => 'March club news',
            'meta_description' => 'New clubs and events in March.',
            'article_category_id' => $main->id,
            'extra_categories' => [$other->id, $main->id],
            'tags' => [$tag->id],
            'level' => 'all',
            'format' => 'News report',
            'calendar_id' => 'ED-042',
            'intent' => 'save',
        ])->assertSessionHas('status', 'Article added as a draft.');

        $article = Article::sole();
        $this->assertSame('club-news-for-march', $article->slug);
        $this->assertSame('draft', $article->status);
        $this->assertSame($this->admin->id, $article->author_id);
        $this->assertSame('Three clubs joined in March.', $article->key_answer);
        $this->assertStringContainsString('<th colspan="2">State</th>', $article->body);
        $this->assertSame([['question' => 'Who joined?', 'answer' => 'Three clubs.']], $article->faq);
        $this->assertSame([['title' => 'Club newsletter', 'url' => 'https://example.com/news']], $article->sources);
        $this->assertSame([$other->id], $article->extraCategories->pluck('id')->all(), 'The main category isn’t repeated as an extra one.');
        $this->assertSame('ED-042', $article->calendar_id);
        $this->assertSame('Created', $article->revisions()->sole()->note);

        // Too long for Google, a duplicate calendar ID and a bad one are all refused.
        $this->put("/admin/articles/{$article->id}", $this->form($article, ['meta_title' => str_repeat('a', 61)]))->assertSessionHasErrors('meta_title');
        $other = $this->article(['title' => 'Another']);
        $this->put("/admin/articles/{$other->id}", $this->form($other, ['calendar_id' => 'ED-042']))->assertSessionHasErrors('calendar_id');
        $this->put("/admin/articles/{$other->id}", $this->form($other, ['calendar_id' => 'ED42']))->assertSessionHasErrors('calendar_id');

        $this->get('/admin/articles?search=ed-042')->assertSee('Club news for March')->assertDontSee('Another');
        $this->get('/admin/articles?level=all')->assertSee('Club news for March');
        $this->get('/admin/articles?tag='.$tag->id)->assertSee('Club news for March')->assertDontSee('Another');
        $this->get('/admin/articles?category='.$other->id)->assertSee('Club news for March');
    }

    public function test_a_writer_sends_for_review_and_an_editor_publishes(): void
    {
        $writer = $this->writer();
        $this->actingAs($writer)->post('/admin/articles', ['title' => 'Court etiquette', 'body' => '<p>Call the score.</p>', 'intent' => 'save']);
        $article = Article::sole();

        $this->get("/admin/articles/{$article->id}/edit")->assertOk()->assertSee('Send for review')->assertDontSee('Publish now');
        $this->put("/admin/articles/{$article->id}", $this->form($article, ['intent' => 'publish']))->assertForbidden();
        $this->put("/admin/articles/{$article->id}", $this->form($article, ['intent' => 'review']))->assertSessionHas('status', 'Sent for review. An editor can now publish or schedule it.');
        $this->assertSame('in_review', $article->refresh()->status);
        $this->get('/admin/articles?status=in_review')->assertSee('Court etiquette');

        $this->actingAs(User::factory()->create()->assignRole('Editor'))->put("/admin/articles/{$article->id}", $this->form($article, ['intent' => 'publish']))
            ->assertSessionHas('status', 'Published. It’s live on the site.');
        $this->assertSame('published', $article->refresh()->status);

        // Once it's live, the writer can't change it.
        $this->actingAs($writer)->put("/admin/articles/{$article->id}", $this->form($article, ['title' => 'Changed by a writer']))->assertSessionHasErrors('intent');
        $this->assertSame('Court etiquette', $article->refresh()->title);
    }

    public function test_saving_cleans_the_body_and_publishing_puts_it_on_the_site(): void
    {
        $article = $this->article();

        $this->actingAs($this->admin)->put("/admin/articles/{$article->id}", $this->form($article, [
            'body' => '<h1>Big</h1><p onclick="x()">Hello <a href="javascript:alert(1)">bad</a> <a href="/play">good</a></p><script>x</script><img src="data:image/png;base64,xx"><img src="/uploads/articles/body-a.webp" alt="A court" onerror="x()">',
            'meta_description' => 'How to serve in pickleball.',
        ]))->assertRedirect()->assertSessionHas('status', 'Saved.');

        $this->assertSame('<h2>Big</h2><p>Hello <a>bad</a> <a href="/play">good</a></p><img src="/uploads/articles/body-a.webp" alt="A court" loading="lazy">', $article->refresh()->body);

        // A draft isn't public, but an editor can preview it at its real address.
        $this->get('/university/articles/how-to-serve')->assertOk()->assertSee('Preview:');
        auth()->logout();
        $this->get('/university/articles/how-to-serve')->assertNotFound();
        $this->get('/university/articles')->assertOk()->assertDontSee('How to serve');

        $this->actingAs($this->admin)->put("/admin/articles/{$article->id}", $this->form($article, ['intent' => 'publish']))->assertSessionHas('status', 'Published. It’s live on the site.');
        auth()->logout();
        $this->get('/university/articles')->assertOk()->assertSee('How to serve');
        $this->get('/university/articles/how-to-serve')->assertOk()->assertSee('How to serve')->assertSee('"@type":"Article"', false)->assertDontSee('Preview:');
        $this->get('/sitemaps/articles.xml')->assertOk()->assertSee('/university/articles/how-to-serve');

        // The Learn hub is at the section address. /learn, where it started, and the first /learn/{slug} links still land.
        $this->get('/university')->assertOk()->assertSee('How to serve');
        $this->get('/learn')->assertStatus(301)->assertRedirect('/university');
        $this->get('/learn/how-to-serve')->assertStatus(301)->assertRedirect('/university/articles/how-to-serve');
    }

    public function test_youtube_embed_code_becomes_a_video_however_it_arrives(): void
    {
        $code = '<iframe width="560" height="315" src="https://www.youtube.com/embed/vP2cqeOrwbI" title="Pickleball court dimensions" frameborder="0" allowfullscreen></iframe>';

        // Pasted as HTML, wrapped by the editor, or pasted from Word as escaped text.
        foreach ([$code, '<div data-youtube-video=""><iframe src="https://www.youtube-nocookie.com/embed/vP2cqeOrwbI?rel=1"></iframe></div>', '<p>'.e($code).'</p>'] as $html) {
            $clean = Html::clean($html);
            $this->assertStringContainsString('<div data-youtube-video=""><iframe src="https://www.youtube-nocookie.com/embed/vP2cqeOrwbI"', $clean);
            $this->assertSame(1, substr_count($clean, '<iframe'));
        }
        $this->assertStringContainsString('title="Pickleball court dimensions"', Html::clean($code));

        // Anything else in an iframe is dropped.
        $this->assertSame('', Html::clean('<iframe src="https://evil.example.com/embed/vP2cqeOrwbI"></iframe>'));
        $this->assertSame('', Html::clean('<div data-youtube-video><iframe src="https://evil.example.com/x"></iframe></div>'));

        $article = $this->live(['body' => Html::clean($code)]);
        $this->get($article->url())->assertSee('youtube-nocookie.com/embed/vP2cqeOrwbI', false);
        $this->assertContains('1 YouTube video: watch before publishing', collect($article->checks())->pluck('label'));
    }

    public function test_the_article_page_shows_the_key_answer_contents_faq_and_sources(): void
    {
        $parent = ArticleCategory::create(['name' => 'Gear and Equipment']);
        $child = ArticleCategory::create(['name' => 'Paddles', 'parent_id' => $parent->id]);
        $soon = $this->article(['title' => 'Paddle weights', 'slug' => 'paddle-weights', 'status' => 'scheduled', 'published_at' => now()->addWeek()]);
        $this->live(['title' => 'Paddle grips', 'slug' => 'paddle-grips']);

        $article = $this->live([
            'title' => 'Best paddles in Australia',
            'article_category_id' => $child->id,
            'level' => 'beginner',
            'key_answer' => 'For most new players, a mid-weight polymer paddle is the safest first buy.',
            'body' => '<p>Intro.</p><h2>Weight</h2><p>See <a href="/university/articles/paddle-weights">paddle weights</a> and <a href="/university/articles/paddle-grips">grips</a>.</p><h2>Grip</h2><p>More.</p><h2>Price</h2><p>End.</p>',
            'faq' => [['question' => 'What weight?', 'answer' => 'Mid-weight.']],
            'sources' => [['title' => 'Retailer price check', 'url' => 'https://example.com/prices']],
        ]);

        auth()->logout();
        $this->get('/university/articles/'.$article->slug)->assertOk()
            ->assertSee('For most new players, a mid-weight polymer paddle')
            ->assertSee('In this article')->assertSee('href="#weight"', false)->assertSee('<h2 id="weight">', false)
            ->assertSee('What weight?')->assertSee('"@type":"FAQPage"', false)
            ->assertSee('Retailer price check')->assertSee('Beginner')
            ->assertSee('href="/university/articles/paddle-grips"', false)
            // Linked to an article that isn't live yet: shown as plain text until it is.
            ->assertDontSee('href="/university/articles/paddle-weights"', false)->assertSee('paddle weights');

        // The parent category page includes its sub-category's articles.
        $this->get('/university/gear-and-equipment')->assertOk()->assertSee('Best paddles in Australia');
        $this->get('/university/gear-and-equipment/paddles')->assertOk()->assertSee('Best paddles in Australia');
        $this->get('/university/gear-and-equipment/paddles?level=advanced')->assertOk()->assertDontSee('Best paddles in Australia');
        $this->get('/university/no-such-category')->assertNotFound();

        $this->travel(8)->days();
        $this->get('/university/articles/'.$article->slug)->assertSee('href="/university/articles/paddle-weights"', false);
        $this->assertSame(1, $soon->linkedFromCount());
    }

    public function test_an_empty_article_cannot_be_published_and_an_image_needs_alt_text(): void
    {
        $article = $this->article(['body' => null]);

        $this->actingAs($this->admin)->put("/admin/articles/{$article->id}", $this->form($article, ['body' => '<p> </p>', 'intent' => 'publish']))
            ->assertSessionHasErrors('body');
        $this->assertSame('draft', $article->refresh()->status);

        $png = UploadedFile::fake()->image('court.png', 1600, 900);
        $this->put("/admin/articles/{$article->id}", $this->form($article, ['featured_image' => $png]))->assertSessionHasErrors('featured_image_alt');
    }

    public function test_a_featured_image_is_saved_as_webp_with_a_share_crop_and_can_be_removed(): void
    {
        $article = $this->article();

        $this->actingAs($this->admin)->put("/admin/articles/{$article->id}", $this->form($article, [
            'featured_image' => UploadedFile::fake()->image('court.jpg', 2400, 1600),
            'featured_image_alt' => 'Four courts in a hall',
        ]))->assertSessionHasNoErrors();

        $path = $article->refresh()->featured_image;
        $this->assertStringStartsWith('uploads/articles/featured-', $path);
        $this->assertStringEndsWith('.webp', $path);
        $this->assertSame([1600, 1067], array_slice(getimagesize(public_path($path)), 0, 2));
        $share = str_replace('.webp', '-share.webp', $path);
        $this->assertSame([1200, 630], array_slice(getimagesize(public_path($share)), 0, 2));
        $this->assertStringContainsString('-share.webp', $article->shareImageUrl());

        $this->put("/admin/articles/{$article->id}", $this->form($article, ['remove_image' => '1']));
        $this->assertNull($article->refresh()->featured_image);
        $this->assertFileDoesNotExist(public_path($path));
        $this->assertFileDoesNotExist(public_path($share));

        $this->put("/admin/articles/{$article->id}", $this->form($article, ['featured_image' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')]))
            ->assertSessionHasErrors('featured_image');
    }

    public function test_images_dropped_into_the_editor_are_uploaded_as_webp(): void
    {
        $response = $this->actingAs($this->admin)->postJson('/admin/articles/images', ['image' => UploadedFile::fake()->image('diagram.png', 800, 400)])->assertOk();

        $url = $response->json('url');
        $this->assertMatchesRegularExpression('~^/uploads/articles/body-[a-z0-9]+\.webp$~', $url);
        $this->assertFileExists(public_path(ltrim($url, '/')));
        File::delete(public_path(ltrim($url, '/')));

        $this->postJson('/admin/articles/images', ['image' => UploadedFile::fake()->create('notes.txt', 1)])->assertStatus(422);
        $this->actingAs(User::factory()->create()->assignRole('Viewer'))->postJson('/admin/articles/images', ['image' => UploadedFile::fake()->image('x.png')])->assertForbidden();
    }

    public function test_a_scheduled_article_goes_live_by_itself_at_its_time(): void
    {
        $article = $this->article();

        $this->actingAs($this->admin)->put("/admin/articles/{$article->id}", $this->form($article, ['intent' => 'schedule', 'publish_at' => now()->subHour()->format('Y-m-d\TH:i')]))
            ->assertSessionHasErrors('publish_at');

        $this->put("/admin/articles/{$article->id}", $this->form($article, ['intent' => 'schedule', 'publish_at' => now()->addDays(2)->format('Y-m-d\TH:i')]))
            ->assertSessionHasNoErrors();
        $this->assertSame('scheduled', $article->refresh()->status);

        auth()->logout();
        $this->get('/university/articles/how-to-serve')->assertNotFound();

        // No cron job has run; the clock passing is enough.
        $this->travel(3)->days();
        $this->get('/university/articles/how-to-serve')->assertOk();

        // The library tidies the status the next time someone opens it.
        $this->actingAs($this->admin)->get('/admin/articles?status=published')->assertSee('How to serve');
        $this->assertSame('published', $article->refresh()->status);
    }

    public function test_the_launch_batch_goes_live_together_at_the_launch_time(): void
    {
        $first = $this->article(['title' => 'First']);
        $second = $this->article(['title' => 'Second']);
        $empty = $this->article(['title' => 'Empty', 'body' => null]);

        $this->actingAs($this->admin)->put("/admin/articles/{$first->id}", $this->form($first, ['intent' => 'schedule', 'launch_batch' => '1']))
            ->assertSessionHas('status', 'Added to the launch batch. It goes live when the launch date is set.');
        $this->assertTrue($first->refresh()->launch_batch);
        $this->assertNull($first->published_at);

        // Many at once from the library: the empty one is skipped.
        $this->post('/admin/articles/bulk', ['ids' => [$second->id, $empty->id], 'bulk' => 'schedule', 'launch_batch' => '1'])
            ->assertSessionHas('status', 'Scheduled: 1 article. 1 skipped: empty, still being written, or already live.');
        $this->get('/admin/articles')->assertSee('Launch batch: 2 articles');

        $launch = now()->addDays(10)->setTime(9, 0);
        $this->post('/admin/articles/launch', ['launch_at' => $launch->format('Y-m-d\TH:i')])->assertSessionHas('status');
        $this->assertTrue($launch->equalTo($second->refresh()->published_at));
        $this->assertEquals($launch, Studio::launchAt());

        auth()->logout();
        $this->get($first->url())->assertNotFound();
        $this->travelTo($launch->copy()->addMinute());
        $this->get($first->url())->assertOk();
        $this->get($second->url())->assertOk();
        $this->assertSame('draft', $empty->refresh()->status);
    }

    public function test_bulk_actions_change_category_add_tags_and_move_to_the_bin(): void
    {
        $category = ArticleCategory::create(['name' => 'Technique']);
        $tag = ArticleTag::create(['name' => 'Serving']);
        $a = $this->article(['title' => 'A']);
        $b = $this->article(['title' => 'B']);

        $this->actingAs($this->admin);
        $this->post('/admin/articles/bulk', ['ids' => [$a->id, $b->id], 'bulk' => 'category', 'article_category_id' => $category->id]);
        $this->assertSame([$category->id, $category->id], [$a->refresh()->article_category_id, $b->refresh()->article_category_id]);

        $this->post('/admin/articles/bulk', ['ids' => [$a->id], 'bulk' => 'tags', 'tags' => [$tag->id]]);
        $this->assertTrue($a->tags()->whereKey($tag->id)->exists());

        $this->post('/admin/articles/bulk', ['ids' => [$a->id, $b->id], 'bulk' => 'bin'])->assertSessionHas('status', 'Moved to the bin: 2 articles.');
        $this->assertSoftDeleted($a);
        $this->get('/admin/articles?status=bin')->assertSee('A')->assertSee('Delete forever');

        // A writer can't bin or schedule in bulk.
        $this->actingAs($this->writer())->post('/admin/articles/bulk', ['ids' => [$b->id], 'bulk' => 'bin'])->assertForbidden();
    }

    public function test_the_bin_restores_as_a_draft_or_deletes_for_good(): void
    {
        $article = $this->live();
        $this->actingAs($this->admin)->delete("/admin/articles/{$article->id}")->assertRedirect('/admin/articles');
        $this->assertSoftDeleted($article);

        $this->post("/admin/articles/{$article->id}/unbin")->assertSessionHas('status', 'Brought back as a draft.');
        $article->refresh();
        $this->assertFalse($article->trashed());
        $this->assertSame('draft', $article->status, 'Nothing goes live again without a person choosing to publish it.');

        // Only an article already in the bin can be deleted for good.
        $this->delete("/admin/articles/{$article->id}/forever")->assertNotFound();
        $article->delete();
        $this->delete("/admin/articles/{$article->id}/forever")->assertSessionHas('status', 'Deleted for good.');
        $this->assertModelMissing($article);
    }

    public function test_a_published_article_keeps_its_address_and_shows_when_it_was_updated(): void
    {
        $article = $this->live();

        $this->actingAs($this->admin)->get("/admin/articles/{$article->id}/edit")->assertSee('Update live page')->assertSee('Unpublish')->assertSee('Locked. Published URLs never change.');
        $this->put("/admin/articles/{$article->id}", $this->form($article, ['title' => 'Serving, made simple', 'slug' => 'a-new-address']))
            ->assertSessionHas('status', 'Saved. The live page shows the changes now.');
        $article->refresh();
        $this->assertSame('how-to-serve', $article->slug);
        $this->assertNotNull($article->content_updated_at);

        $this->put("/admin/articles/{$article->id}", $this->form($article, ['intent' => 'unpublish']));
        $this->assertSame('draft', $article->refresh()->status);
        auth()->logout();
        $this->get('/university/articles/how-to-serve')->assertNotFound();
    }

    public function test_every_changed_save_is_kept_and_an_old_version_can_be_restored(): void
    {
        $article = $this->article(['faq' => [['question' => 'Q1', 'answer' => 'A1']]]);
        $this->actingAs($this->admin);

        $this->put("/admin/articles/{$article->id}", $this->form($article, ['faq' => [['question' => 'Q1', 'answer' => 'A1']]]));
        $this->put("/admin/articles/{$article->id}", $this->form($article, ['faq' => [['question' => 'Q1', 'answer' => 'A1']]]));
        $this->assertSame(1, $article->revisions()->count(), 'Saving without changing the words keeps no new version.');

        $this->put("/admin/articles/{$article->id}", $this->form($article, ['body' => '<p>A rewritten second version.</p>']));
        $this->assertSame(2, $article->revisions()->count());
        $first = $article->revisions()->reorder('id')->first();

        $this->get("/admin/articles/{$article->id}/revisions?revision={$first->id}")->assertOk()
            ->assertSee('Underarm, every time.')->assertSee('Restore this version')->assertSee('Edie Editor');

        $this->post("/admin/articles/{$article->id}/revisions/{$first->id}/restore")->assertRedirect("/admin/articles/{$article->id}/edit");
        $article->refresh();
        $this->assertSame('<p>Underarm, every time.</p>', $article->body);
        $this->assertSame([['question' => 'Q1', 'answer' => 'A1']], $article->faq);
        $this->assertTrue($article->revisions()->where('body', '<p>A rewritten second version.</p>')->exists(), 'The version that was replaced is still in the history.');

        // A revision of another article can't be restored into this one.
        $other = $this->article(['title' => 'Another']);
        $other->keepRevision('Saved');
        $this->post("/admin/articles/{$article->id}/revisions/{$other->revisions()->first()->id}/restore")->assertNotFound();
    }

    public function test_tags_sit_in_groups_nest_and_link_location_tags_to_their_play_page(): void
    {
        $this->actingAs($this->admin);
        $this->post('/admin/articles/tags', ['name' => 'Victoria', 'group' => 'location', 'type' => 'state'])->assertSessionHasNoErrors();
        $vic = ArticleTag::sole();
        $this->post('/admin/articles/tags', ['name' => 'Melbourne', 'group' => 'location', 'type' => 'city', 'parent_id' => $vic->id]);
        $melbourne = ArticleTag::where('name', 'Melbourne')->sole();
        $this->post('/admin/articles/tags', ['name' => 'Banyule', 'group' => 'location', 'type' => 'council', 'parent_id' => $melbourne->id]);
        $banyule = ArticleTag::where('name', 'Banyule')->sole();
        $this->post('/admin/articles/tags', ['name' => 'Briar Hill', 'group' => 'location', 'type' => 'suburb', 'parent_id' => $banyule->id]);
        $briar = ArticleTag::where('name', 'Briar Hill')->sole();

        $this->assertStringEndsWith('/play/vic/melbourne/banyule/briar-hill', rtrim($briar->directoryUrl(), '/'));
        $this->assertStringEndsWith('/play/vic', rtrim($vic->directoryUrl(), '/'));
        $this->assertSame(['Victoria', 'Melbourne', 'Banyule', 'Briar Hill'], ArticleTag::tree('location')->pluck('name')->all());
        $this->assertSame('Victoria › Melbourne › Banyule › Briar Hill', ArticleTag::tree('location')->last()->path);
        $this->get('/admin/articles/tags?group=location&tag='.$briar->id)->assertOk()->assertSee('/play/vic/melbourne/banyule/briar-hill')->assertSee('Banyule');
        $this->get('/admin/articles/tags?group=topic')->assertOk()->assertDontSee('Briar Hill');

        // Not inside itself, and not inside its own grandchild.
        $this->put("/admin/articles/tags/{$vic->id}", ['name' => 'Victoria', 'group' => 'location', 'parent_id' => $banyule->id])->assertSessionHasErrors('parent_id');

        // A venue tag points at the venue's page.
        $venue = Venue::create(['name' => 'Narrandjeri Stadium', 'suburb' => 'Thornbury', 'state' => 'VIC', 'record_status' => 'checked', 'status' => 'published']);
        $this->post('/admin/articles/tags', ['name' => 'Narrandjeri', 'group' => 'venue', 'listing' => 'Narrandjeri Stadium'])->assertSessionHasNoErrors();
        $this->assertSame(route('explore.venue', $venue), ArticleTag::where('group', 'venue')->sole()->directoryUrl());
        $this->post('/admin/articles/tags', ['name' => 'Typo', 'group' => 'venue', 'listing' => 'No such venue'])->assertSessionHasErrors('listing');

        // A parent tag shows everything under it on the University.
        $article = $this->live();
        $article->tags()->attach($briar);
        $this->get('/university/articles?tag=victoria')->assertOk()->assertSee('How to serve');

        // Deleting the middle tag moves its child up rather than deleting it.
        $this->delete("/admin/articles/tags/{$banyule->id}")->assertSessionHas('status');
        $this->assertSame($melbourne->id, $briar->refresh()->parent_id);
    }

    public function test_merging_tags_moves_their_articles_to_the_one_kept(): void
    {
        $keep = ArticleTag::create(['name' => 'Serving']);
        $dupe = ArticleTag::create(['name' => 'Serve']);
        $child = ArticleTag::create(['name' => 'Drop serve', 'parent_id' => $dupe->id]);
        $a = $this->article(['title' => 'A']);
        $b = $this->article(['title' => 'B']);
        $a->tags()->attach([$keep->id, $dupe->id]);
        $b->tags()->attach($dupe->id);

        $this->actingAs($this->admin)->post('/admin/articles/tags/merge', ['merge' => [$dupe->id, $keep->id], 'into' => $keep->id])
            ->assertSessionHas('status', 'Merged 1 tag into Serving.');

        $this->assertModelMissing($dupe);
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $keep->articles()->pluck('articles.id')->all());
        $this->assertSame($keep->id, $child->refresh()->parent_id);
    }

    public function test_categories_nest_one_level_keep_their_order_and_their_articles(): void
    {
        $this->actingAs($this->admin);
        $this->seed(ArticleCategoriesSeeder::class);
        $this->assertSame(17, ArticleCategory::count());
        $this->seed(ArticleCategoriesSeeder::class);
        $this->assertSame(17, ArticleCategory::count(), 'Running the seeder again adds nothing.');

        $gear = ArticleCategory::where('name', 'Gear and Equipment')->sole();
        $this->post('/admin/articles/categories', ['name' => 'Paddles', 'parent_id' => $gear->id, 'intro' => 'Every paddle we’ve tested.', 'meta_title' => 'Pickleball paddles', 'in_menu' => '1'])->assertSessionHasNoErrors();
        $paddles = ArticleCategory::where('name', 'Paddles')->sole();
        $this->assertSame('/university/gear-and-equipment/paddles', $paddles->path());
        $this->get('/admin/articles/categories?category='.$paddles->id)->assertOk()->assertSee('Every paddle we’ve tested.');

        // One level only, and not under itself.
        $this->post('/admin/articles/categories', ['name' => 'Wood paddles', 'parent_id' => $paddles->id])->assertSessionHasErrors('parent_id');
        $this->put("/admin/articles/categories/{$gear->id}", ['name' => 'Gear and Equipment', 'parent_id' => $gear->id])->assertSessionHasErrors('parent_id');
        $this->post('/admin/articles/categories', ['name' => 'Getting Started'])->assertSessionHasErrors('name');

        // Menu order from dragging: the ids top to bottom.
        $ids = ArticleCategory::whereNull('parent_id')->orderBy('position')->pluck('id')->reverse()->values()->all();
        $this->post('/admin/articles/categories/order', ['ids' => $ids]);
        $this->assertSame($ids[0], ArticleCategory::whereNull('parent_id')->orderBy('position')->first()->id);

        // A category with articles can't be deleted; its address locks once one is published.
        $article = $this->live(['article_category_id' => $gear->id]);
        $this->delete("/admin/articles/categories/{$gear->id}")->assertSessionHas('status');
        $this->assertModelExists($gear);
        $this->put("/admin/articles/categories/{$gear->id}", ['name' => 'Gear', 'slug' => 'kit']);
        $this->assertSame('gear-and-equipment', $gear->refresh()->slug);

        $empty = ArticleCategory::where('name', 'Travel')->sole();
        $this->delete("/admin/articles/categories/{$empty->id}")->assertRedirect('/admin/articles/categories');
        $this->assertModelMissing($empty);
        $this->assertTrue($article->exists);
    }

    public function test_a_category_can_be_disabled_and_enabled_without_taking_its_articles_down(): void
    {
        $this->actingAs($this->admin);
        $gear = ArticleCategory::create(['name' => 'Gear', 'in_menu' => true]);
        $paddles = ArticleCategory::create(['name' => 'Paddles', 'parent_id' => $gear->id]);
        $article = $this->live(['title' => 'Best paddles of the year', 'article_category_id' => $gear->id]);

        $this->get('/university/gear')->assertOk();
        $this->get('/university')->assertSee($gear->url(), false);

        // Off with one click: no page for it or its sub-categories, no menu entry, no crumb. The article stays up.
        $this->post("/admin/articles/categories/{$gear->id}/toggle")->assertSessionHas('status', 'Gear is off. Its page and menu entry are hidden; its articles stay live.');
        $this->assertFalse($gear->refresh()->active);
        $this->get('/university/gear')->assertNotFound();
        $this->get('/university/gear/paddles')->assertNotFound();
        $this->get('/university')->assertOk()->assertDontSee($gear->url(), false)->assertSee('Best paddles of the year');
        $this->get($article->url())->assertOk()->assertDontSee($gear->url(), false);
        $this->get('/admin/articles/categories')->assertOk()->assertSee('Disabled')->assertSee('Hidden: its parent is off');
        $this->get("/admin/articles/{$article->id}/edit")->assertSee('Gear (disabled)');

        // Saving the form without the switch leaves it alone; with it, it's back on.
        $this->put("/admin/articles/categories/{$gear->id}", ['name' => 'Gear', 'in_menu' => '1'])->assertSessionHasNoErrors();
        $this->assertFalse($gear->refresh()->active);
        $this->put("/admin/articles/categories/{$gear->id}", ['name' => 'Gear', 'in_menu' => '1', 'active' => '1']);
        $this->assertTrue($gear->refresh()->active);
        $this->get('/university/gear/paddles')->assertOk();

        // Someone who can only look can't flip it.
        $this->actingAs(User::factory()->create()->assignRole('Viewer'))->post("/admin/articles/categories/{$gear->id}/toggle")->assertForbidden();
    }

    public function test_each_calendar_row_has_a_create_article_button_that_carries_the_plan(): void
    {
        $this->actingAs($this->admin);
        $date = now()->addDays(3);
        $this->post('/admin/articles/calendar', ['planned_for' => $date->toDateString(), 'topic' => 'Winter indoor courts', 'notes' => 'Focus on Melbourne.'])
            ->assertRedirect('/admin/articles/calendar?month='.$date->format('Y-m'));
        $plan = EditorialPlan::sole();

        $this->get('/admin/articles/calendar?month='.$date->format('Y-m'))->assertOk()
            ->assertSee('Winter indoor courts')->assertSee('Create article')->assertSee('/admin/articles/claude?plan='.$plan->id, false);

        $this->get('/admin/articles/claude?plan='.$plan->id)->assertOk()->assertSee('Winter indoor courts')->assertSee('Focus on Melbourne.');
        $this->get('/admin/articles/create?plan='.$plan->id)->assertOk()->assertSee('Winter indoor courts')->assertSee('Focus on Melbourne.');

        $this->post('/admin/articles/claude', ['topic' => 'Winter indoor courts', 'instructions' => 'Focus on Melbourne.', 'plan_id' => $plan->id]);
        $article = Article::sole();
        $this->assertSame($article->id, $plan->refresh()->article_id);

        $this->get('/admin/articles/calendar?month='.$date->format('Y-m'))->assertSee('Open article')->assertDontSee('claude?plan=', false);

        // Removing the row leaves the article alone.
        $this->delete("/admin/articles/calendar/{$plan->id}");
        $this->assertModelExists($article);
    }

    public function test_shortcodes_render_live_or_show_a_waitlist_card_when_off(): void
    {
        $venue = Venue::create(['name' => 'Narrandjeri Stadium', 'ref' => 'V0471', 'suburb' => 'Thornbury', 'council' => 'Darebin', 'state' => 'VIC', 'record_status' => 'checked', 'status' => 'published']);
        Venue::create(['name' => 'Hidden Draft Venue', 'suburb' => 'Thornbury', 'state' => 'VIC']);
        Club::create(['name' => 'Darebin Pickleball Club', 'suburb' => 'Thornbury', 'state' => 'VIC', 'record_status' => 'checked', 'status' => 'published']);
        $tag = ArticleTag::create(['name' => 'Kitchen']);
        $related = $this->live(['title' => 'The kitchen rule']);
        $related->tags()->attach($tag);

        $html = Shortcodes::render(
            '<p>Intro.</p><p>[venue-finder level="new"]</p><p>[location-stats suburb="thornbury"]</p><p>[venue-card id=&quot;narrandjeri-stadium&quot;]</p>'
            .'<p>[venue-card id="V0471"]</p><p>[venue-card id="no-such-venue"]</p><p>[related tag="kitchen"]</p><p>[paddle-selector]</p>'
            .'<p>[button url="javascript:alert(1)" text="Bad"]</p><p>Text with [brackets] stays.</p>'
        );

        $this->assertStringContainsString('Find a new session near you', $html);
        $this->assertStringContainsString('Pickleball in Thornbury today', $html);
        $this->assertSame(2, substr_count($html, 'Narrandjeri Stadium'));
        $this->assertStringNotContainsString('Hidden Draft Venue', $html);
        $this->assertStringContainsString('The kitchen rule', $html);
        $this->assertStringContainsString('Coming soon', $html);
        $this->assertStringContainsString('Paddle Selector', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringNotContainsString('[venue-card', $html);
        $this->assertStringContainsString('Text with [brackets] stays.', $html);

        // Switch the venue finder off in Studio settings: it becomes a waitlist card.
        $this->actingAs($this->admin)->put('/admin/articles/settings', ['shortcodes' => ['venue-finder' => '0', 'location-stats' => '1'], 'banned_words' => "delve\ngame-changer"])->assertSessionHas('status');
        Shortcodes::flush();
        $this->assertFalse(Shortcodes::isOn('venue-finder'));
        $this->assertStringContainsString('Coming soon', Shortcodes::render('[venue-finder]'));
        $this->assertSame(['delve', 'game-changer'], Studio::bannedWords());

        // Banned words and em dashes are flagged before publishing.
        $article = $this->article(['body' => '<p>Let’s delve in — fast.</p>']);
        $this->assertStringContainsString('delve', collect($article->checks(Studio::bannedWords()))->first()['label']);
        $this->assertFalse(collect($article->checks(Studio::bannedWords()))->first()['pass']);
    }

    public function test_claudes_reply_is_split_into_fields_even_when_it_is_untidy(): void
    {
        $draft = DraftWriter::parse(self::DRAFT);
        $this->assertSame('Pickleball rules for beginners', $draft['title']);
        $this->assertSame(['Topic: Rules', 'Level: New'], $draft['tags']);
        $this->assertStringContainsString('[venue-finder level="new"]', $draft['body']);
        $this->assertCount(2, $draft['faq']);

        // No header at all: everything is the article, and the title falls back to the brief.
        $bare = DraftWriter::parse("## Just a heading\n\nAnd a paragraph.");
        $this->assertNull($bare['title']);
        $this->assertSame("<h2>Just a heading</h2>\n<p>And a paragraph.</p>", $bare['body']);
        $this->assertSame([], $bare['faq']);

        $this->assertSame('<p>Fine</p>', Html::clean('<div style="x"><p class="a">Fine</p></div><iframe src="x"></iframe>'));
        $this->assertSame('', Html::clean(null));
    }

    public function test_source_pages_are_boiled_down_to_their_text(): void
    {
        [$title, $text] = SourceReader::extract('<html><head><title>Rules</title><script>var a;</script></head><body><nav>Menu</nav><article><h1>The serve</h1><p>Serve underarm.</p><p>Diagonally.</p></article><footer>Footer</footer></body></html>');

        $this->assertSame('Rules', $title);
        $this->assertSame("The serve\nServe underarm.\nDiagonally.", $text);
    }

    public function test_a_site_that_blocks_reading_is_explained_and_pasted_text_still_gets_written(): void
    {
        // The real reader, minus the DNS lookup.
        $reader = new class extends SourceReader
        {
            protected function isPublic(string $url): bool
            {
                return true;
            }
        };
        Http::fake(['www.theguardian.com/*' => Http::response('Forbidden', 403, ['Content-Type' => 'text/plain'])]);
        $this->assertStringContainsString('doesn’t allow automated reading (error 403)', $reader->read('https://www.theguardian.com/wellness/story')['error']);

        // Every link failed and nothing was pasted: stop, and say which site and why.
        $this->fakeClaude(self::DRAFT);
        $this->actingAs($this->admin)->post('/admin/articles/claude', ['topic' => 'Pickleball and marriage', 'mode' => 'urls', 'sources' => ['https://broken.example/story']])->assertRedirect();
        $article = Article::sole();
        $stream = $this->post("/admin/articles/{$article->id}/write")->streamedContent();
        $this->assertStringContainsString('None of the source links could be read (broken.example: we couldn', $stream);
        $this->assertSame('failed', $article->refresh()->writing_status);

        // The same failed link with the page's text pasted in: the draft is written from that.
        $this->put("/admin/articles/{$article->id}/brief", ['topic' => 'Pickleball and marriage', 'mode' => 'urls', 'sources' => ['https://broken.example/story'], 'pasted' => 'A columnist says pickleball took over her weekends.'])->assertRedirect();
        $this->post("/admin/articles/{$article->id}/write")->streamedContent();
        $this->assertSame('done', $article->refresh()->writing_status);
        $this->assertStringContainsString('took over her weekends', app(AiStream::class)->prompts[0]);
    }

    private const SETTINGS = ['app_name' => 'PickleBall', 'app_url' => 'http://localhost', 'timezone' => 'Australia/Melbourne', 'google_client_id' => null, 'google_client_secret' => null, 'google_redirect' => null];

    public function test_ai_keys_are_saved_encrypted_and_each_provider_keeps_its_own(): void
    {
        $this->actingAs($this->admin)->put('/admin/settings', self::SETTINGS + ['ai_provider' => 'anthropic', 'anthropic_api_key' => 'not-a-key'])->assertSessionHasErrors('anthropic_api_key');
        $this->put('/admin/settings', self::SETTINGS + ['ai_provider' => 'anthropic', 'anthropic_api_key' => 'sk-ant-test-123'])->assertSessionHasNoErrors();

        $this->assertNotSame('sk-ant-test-123', Setting::find('anthropic_api_key')->value);
        $this->assertSame('sk-ant-test-123', Setting::values()['anthropic_api_key']);
        $this->get('/admin/settings')->assertSee('Connected: Claude')->assertDontSee('sk-ant-test-123');
        $this->assertInstanceOf(ClaudeStream::class, Ai::stream());

        // Switch to Gemini with its own key: the Claude key stays saved for switching back.
        $this->put('/admin/settings', self::SETTINGS + ['ai_provider' => 'gemini', 'ai_key_gemini' => 'AIza-test', 'ai_model' => 'gemini-3.5-flash'])->assertSessionHasNoErrors();
        $this->assertSame('gemini', Ai::provider());
        $this->assertSame('Gemini', Ai::name());
        $this->assertSame('AIza-test', Ai::key());
        $this->assertSame('gemini-3.5-flash', Ai::model());

        // A model Google has switched off, still saved from before, falls back to the current default.
        $this->put('/admin/settings', self::SETTINGS + ['ai_provider' => 'gemini', 'ai_model' => 'gemini-2.5-flash']);
        $this->assertSame('gemini-3.5-flash-lite', Ai::model());
        $this->assertInstanceOf(OpenAiStream::class, Ai::stream());
        $this->assertSame('sk-ant-test-123', Setting::values()['anthropic_api_key']);
        $this->assertNotSame('AIza-test', Setting::find('ai_key_gemini')->value);
        $this->get('/admin/articles/claude')->assertSee('New article with Gemini')->assertSee('Tell Gemini what to write');

        // Back to Claude: the Gemini model name isn't carried over.
        $this->put('/admin/settings', self::SETTINGS + ['ai_provider' => 'anthropic', 'ai_model' => 'gemini-2.5-flash']);
        $this->assertSame('claude-opus-5-5', Ai::model());
        $this->assertTrue(Ai::ready());

        // "Other" needs a URL; a blank key is kept, the tick box clears it, and a form without the AI fields leaves it alone.
        $this->put('/admin/settings', self::SETTINGS + ['ai_provider' => 'custom'])->assertSessionHasErrors('ai_base_url');
        $this->put('/admin/settings', self::SETTINGS + ['ai_provider' => 'anthropic']);
        $this->assertSame('sk-ant-test-123', Setting::values()['anthropic_api_key']);
        $this->put('/admin/settings', self::SETTINGS);
        $this->assertSame('anthropic', Ai::provider());
        $this->put('/admin/settings', self::SETTINGS + ['ai_provider' => 'anthropic', 'remove_keys' => ['anthropic_api_key']]);
        $this->assertNull(Setting::values()['anthropic_api_key']);
        $this->assertFalse(Ai::ready());
    }

    public function test_an_openai_style_provider_streams_the_draft(): void
    {
        config(['services.ai.provider' => 'groq', 'services.ai.keys.groq' => 'gsk-test', 'services.ai.model' => 'llama-3.3-70b-versatile']);

        $events = collect(['Pickle', 'ball ', 'is fun.'])->map(fn ($text) => 'data: '.json_encode(['choices' => [['delta' => ['content' => $text], 'finish_reason' => null]]]))
            ->push('data: '.json_encode(['choices' => [['delta' => [], 'finish_reason' => 'length']]]))
            ->push('data: [DONE]')->implode("\n\n");
        Http::fake(['api.groq.com/openai/v1/chat/completions' => Http::response($events, 200, ['Content-Type' => 'text/event-stream'])]);

        $stream = new OpenAiStream;
        $this->assertSame('Pickleball is fun.', implode('', iterator_to_array($stream->stream('System', 'Prompt'), false)));
        $this->assertSame('max_tokens', $stream->stopReason);
        $this->assertSame('Groq · llama-3.3-70b-versatile', $stream->describe());

        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer gsk-test')
            && $request['model'] === 'llama-3.3-70b-versatile' && $request['stream'] === true
            && $request['messages'][0] === ['role' => 'system', 'content' => 'System']);
    }

    public function test_a_reply_cut_off_on_the_way_is_not_kept_as_finished(): void
    {
        config(['services.ai.provider' => 'groq', 'services.ai.keys.groq' => 'gsk-test', 'services.ai.model' => 'llama-3.3-70b-versatile']);

        // Two pieces, then the connection closes: no finish reason and no [DONE].
        $events = collect(['Pickle', 'ball is'])->map(fn ($text) => 'data: '.json_encode(['choices' => [['delta' => ['content' => $text], 'finish_reason' => null]]]))->implode("\n\n")."\n\n";
        Http::fake(['api.groq.com/openai/v1/chat/completions' => Http::response($events, 200, ['Content-Type' => 'text/event-stream'])]);

        $this->expectException(DraftFailed::class);
        $this->expectExceptionMessage('Groq stopped before finishing its reply. Try again.');
        iterator_to_array((new OpenAiStream)->stream('System', 'Prompt'), false);
    }

    public function test_a_free_tier_limit_is_explained_plainly(): void
    {
        config(['services.ai.provider' => 'openrouter', 'services.ai.keys.openrouter' => 'sk-or-test', 'services.ai.model' => 'some/model:free']);
        Http::fake(['openrouter.ai/*' => Http::response(['error' => ['message' => 'Rate limit exceeded']], 429)]);

        try {
            iterator_to_array((new OpenAiStream)->stream('System', 'Prompt'));
            $this->fail('Expected the limit to stop the draft.');
        } catch (DraftFailed $error) {
            $this->assertStringContainsString('OpenRouter’s limit is reached', $error->getMessage());
        }
    }

    public function test_test_connection_lists_the_models_a_key_can_use(): void
    {
        Http::fake([
            'openrouter.ai/api/v1/models' => Http::response(['data' => [['id' => 'paid/model'], ['id' => 'deepseek/deepseek-chat:free']]]),
            'api.groq.com/*' => Http::response(['error' => ['message' => 'Invalid API Key']], 401),
        ]);

        $this->actingAs($this->admin)->postJson('/admin/settings/ai-test', ['provider' => 'openrouter', 'key' => 'sk-or-test'])->assertOk()
            ->assertJson(['ok' => true, 'models' => ['deepseek/deepseek-chat:free', 'paid/model']]);
        $this->postJson('/admin/settings/ai-test', ['provider' => 'groq', 'key' => 'bad'])->assertJson(['ok' => false, 'message' => 'The service rejected that key.']);
        $this->postJson('/admin/settings/ai-test', ['provider' => 'deepseek'])->assertJson(['ok' => false, 'message' => 'Add the API key first.']);

        // Gemini answers a bad key with a 400; its own words are passed on.
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => ['code' => 400, 'message' => 'Please pass a valid API key']], 400)]);
        $this->postJson('/admin/settings/ai-test', ['provider' => 'gemini', 'key' => 'bad'])->assertJson(['ok' => false, 'message' => 'The service said: Please pass a valid API key.']);

        // A server whose PHP can't check certificates is told what to fix, not "check the key".
        Http::fake(['api.deepseek.com/*' => fn () => throw new ConnectionException('cURL error 60: SSL certificate problem: unable to get local issuer certificate')]);
        $this->postJson('/admin/settings/ai-test', ['provider' => 'deepseek', 'key' => 'x'])->assertJson(['ok' => false, 'message' => Ai::CERTIFICATE_HELP]);

        $this->actingAs(User::factory()->create()->assignRole('Viewer'))->postJson('/admin/settings/ai-test', ['provider' => 'groq', 'key' => 'x'])->assertForbidden();
    }

    public function test_the_dashboard_article_list_is_newest_date_first(): void
    {
        // Each sorts by the date its row shows: publish date when published or scheduled, last edit otherwise.
        $this->article(['title' => 'Edited last week'])->forceFill(['updated_at' => now()->subWeek()])->saveQuietly();
        $this->live(['title' => 'Published yesterday', 'published_at' => now()->subDay()])->forceFill(['updated_at' => now()->subMonth()])->saveQuietly();
        $this->article(['title' => 'Scheduled for next week', 'status' => 'scheduled', 'published_at' => now()->addWeek()])->forceFill(['updated_at' => now()->subYear()])->saveQuietly();
        $this->article(['title' => 'Edited an hour ago'])->forceFill(['updated_at' => now()->subHour()])->saveQuietly();

        $this->actingAs($this->admin)->get('/admin/articles')->assertOk()
            ->assertSeeInOrder(['Scheduled for next week', 'Edited an hour ago', 'Published yesterday', 'Edited last week']);
    }

    public function test_the_article_list_leads_with_the_newest_and_pages_the_rest(): void
    {
        $this->live(['title' => 'Newest guide', 'published_at' => now()->subHour(), 'body' => '<h2>Grip</h2><p>a</p><h2>Stance</h2><p>b</p>']);
        foreach (range(1, 13) as $day) {
            $this->live(['title' => sprintf('Older guide %02d', $day), 'published_at' => now()->subDays($day)]);
        }

        // The newest is featured with its first headings, and isn't repeated in the grid.
        $page = $this->get('/university/articles')->assertOk()
            ->assertSee('Newest guide')->assertSee('01')->assertSee('Grip')->assertSee('/university/articles/newest-guide#stance', false)
            ->assertSee('Showing 13 of 14 articles');
        $this->assertSame(1, substr_count($page->getContent(), '>Newest guide<'));

        // Page 2 holds the one left over, without the featured block.
        $this->get('/university/articles?page=2')->assertOk()
            ->assertSee('Older guide 13')->assertDontSee('Older guide 01')->assertDontSee('Newest guide')
            ->assertSee('Showing 14 of 14 articles');

        // Sorting changes the grid, not which article is featured.
        $this->get('/university/articles?sort=oldest')->assertOk()->assertSeeInOrder(['Newest guide', 'Older guide 13', 'Older guide 12']);

        // A search is a plain list of matches.
        $this->get('/university/articles?q=newest')->assertOk()->assertDontSee('Featured')->assertSee('Newest guide');
    }
}
