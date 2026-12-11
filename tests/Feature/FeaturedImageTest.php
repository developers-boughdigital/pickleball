<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\Articles\AiStream;
use App\Support\Articles\Images;
use Database\Seeders\RolesAndPermissionsSeeder;
use Generator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FeaturedImageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Article $article;

    /** Saved images, deleted after each test. */
    private array $made = [];

    private const PHOTO_ID = '0aff3595-8168-440b-83ff-7a80b65dea42';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create()->assignRole(Role::SUPER_ADMIN);
        $this->article = Article::create(['title' => 'How to hit a third shot drop', 'body' => '<p>The drop lands softly in the kitchen.</p>', 'author_id' => $this->admin->id]);

        // The writing AI reads the article and answers in three lines.
        $this->app->instance(AiStream::class, new class extends AiStream
        {
            public array $prompts = [];

            public function isConfigured(): bool
            {
                return true;
            }

            public function stream(string $system, string $prompt): Generator
            {
                $this->prompts[] = $prompt;
                yield "PROMPT: A player hitting a soft drop shot on an outdoor court in Brisbane, morning light.\nALT: A player hits a soft drop shot over the net\n";
                yield 'SEARCH: pickleball drop shot';
            }
        });
    }

    protected function tearDown(): void
    {
        array_map(fn (string $path) => Images::delete($path), $this->made);
        parent::tearDown();
    }

    /** A real PNG, as the services would send. */
    private function png(int $width = 1600, int $height = 900): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 31, 79, 163));
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    private function url(string $action): string
    {
        return "/admin/articles/{$this->article->id}/featured-image/{$action}";
    }

    public function test_find_a_photo_searches_openly_licensed_photos_and_keeps_the_credit(): void
    {
        $searches = [];
        $lookUps = 0;
        Http::fake(function (Request $request) use (&$searches, &$lookUps) {
            $url = $request->url();
            if (str_starts_with($url, 'https://api.openverse.org/v1/images/?')) {
                $searches[] = $request->data();

                return Http::response(['results' => [
                    ['id' => self::PHOTO_ID, 'title' => 'Drop shot', 'width' => 4000, 'height' => 2600, 'thumbnail' => 'https://api.openverse.org/v1/images/'.self::PHOTO_ID.'/thumb/', 'url' => 'https://upload.wikimedia.org/wikipedia/commons/a/ab/Drop_shot.jpg', 'attribution' => '"Drop shot" by Sam Smith is licensed under CC BY-SA 4.0.'],
                    ['id' => '1aff3595-8168-440b-83ff-7a80b65dea42', 'title' => 'Tall', 'width' => 2000, 'height' => 3000, 'thumbnail' => 'x', 'url' => 'x', 'attribution' => 'x'],
                    ['id' => '2aff3595-8168-440b-83ff-7a80b65dea42', 'title' => 'Tiny', 'width' => 400, 'height' => 300, 'thumbnail' => 'x', 'url' => 'x', 'attribution' => 'x'],
                ]]);
            }
            if ($url === 'https://api.openverse.org/v1/images/'.self::PHOTO_ID.'/') {
                $lookUps++;

                return Http::response(['id' => self::PHOTO_ID, 'title' => 'Drop shot', 'url' => 'https://upload.wikimedia.org/wikipedia/commons/a/ab/Drop_shot.jpg', 'attribution' => '"Drop shot" by Sam Smith is licensed under CC BY-SA 4.0.']);
            }
            if ($url === 'https://upload.wikimedia.org/wikipedia/commons/a/ab/Drop_shot.jpg') {
                return Http::response($this->png(), 200, ['Content-Type' => 'image/png']);
            }

            return Http::response('Not expected', 500);
        });

        // The AI picks the words; only commercial-use licences are asked for; portraits and small photos are left out.
        $found = $this->actingAs($this->admin)->postJson($this->url('search'))->assertOk()->json();
        $this->assertSame('pickleball drop shot', $found['search']);
        $this->assertSame([self::PHOTO_ID], array_column($found['results'], 'id'));
        $this->assertSame('commercial,modification', $searches[0]['license_type']);
        $this->assertStringContainsString('The drop lands softly in the kitchen.', app(AiStream::class)->prompts[0]);
        // Openverse's preview service refuses Wikimedia photos, so Wikimedia's own 500px copy is shown.
        $this->assertSame('https://upload.wikimedia.org/wikipedia/commons/thumb/a/ab/Drop_shot.jpg/500px-Drop_shot.jpg', $found['results'][0]['thumb']);

        // The editor's own words are searched as typed.
        $this->postJson($this->url('search'), ['search' => 'paddle'])->assertOk()->assertJsonPath('search', 'paddle');

        // Picking straight after a search uses what the search found; no second call to Openverse.
        $picked = $this->postJson($this->url('pick'), ['id' => self::PHOTO_ID])->assertOk()->json();
        $this->made[] = $picked['path'];
        $this->assertSame(0, $lookUps);
        $this->assertSame('"Drop shot" by Sam Smith is licensed under CC BY-SA 4.0.', $picked['credit']);

        // Later, once that is forgotten, Openverse is asked again.
        Cache::flush();
        $again = $this->postJson($this->url('pick'), ['id' => self::PHOTO_ID])->assertOk()->json();
        $this->made[] = $again['path'];
        $this->assertSame(1, $lookUps);
        $this->assertSame($picked['credit'], $again['credit']);
        $this->assertFileExists(public_path($picked['path']));
        $this->assertNull($this->article->refresh()->featured_image, 'Nothing changes until the article is saved.');

        // Saving the article makes it the featured image, credit and all, shown under the photo.
        $this->put("/admin/articles/{$this->article->id}", [
            'title' => $this->article->title, 'body' => $this->article->body, 'intent' => 'save', 'ai_image' => $picked['path'],
            'featured_image_alt' => 'A player hits a drop shot', 'featured_image_credit' => $picked['credit'],
        ])->assertSessionHasNoErrors();
        $this->article->refresh();
        $this->assertSame($picked['path'], $this->article->featured_image);
        $this->assertSame($picked['credit'], $this->article->featured_image_credit);

        $this->article->update(['status' => 'published', 'published_at' => now()->subHour()]);
        $this->get($this->article->url())->assertOk()->assertSee('Drop shot&quot; by Sam Smith is licensed under CC BY-SA 4.0.', false);

        // Only an Openverse id is accepted, never an address.
        $this->postJson($this->url('pick'), ['id' => 'https://example.com/a.jpg'])->assertUnprocessable();
    }

    public function test_generate_asks_gemini_to_draw_what_the_article_needs(): void
    {
        Setting::put(['ai_key_gemini' => 'AIza-test']);
        Setting::applyToConfig();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [
            ['text' => 'Here you go'],
            ['inlineData' => ['mimeType' => 'image/png', 'data' => base64_encode($this->png())]],
        ]]]]])]);

        $made = $this->actingAs($this->admin)->postJson($this->url('generate'))->assertOk()->json();
        $this->made[] = $made['path'];
        $this->assertSame('A player hits a soft drop shot over the net', $made['alt']);
        $this->assertNull($made['credit']);
        $this->assertSame([1200, 630], array_slice(getimagesize(public_path(str_replace('.webp', '-share.webp', $made['path']))), 0, 2));

        Http::assertSent(fn (Request $request) => str_contains($request->url(), ':generateContent')
            && $request->header('x-goog-api-key')[0] === 'AIza-test'
            && $request['generationConfig']['responseModalities'] === ['IMAGE']
            && $request['generationConfig']['imageConfig']['aspectRatio'] === '16:9'
            && str_contains($request['contents'][0]['parts'][0]['text'], 'soft drop shot on an outdoor court in Brisbane'));
    }

    public function test_generate_explains_the_free_tier_and_a_missing_key(): void
    {
        $this->actingAs($this->admin)->postJson($this->url('generate'))->assertUnprocessable()
            ->assertJsonPath('message', 'Generating images uses Gemini. Add a Gemini API key in System Settings › AI for writing articles, then try again.');

        Setting::put(['ai_key_gemini' => 'AIza-test']);
        Setting::applyToConfig();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => ['code' => 429, 'message' => 'Quota exceeded']], 429)]);
        $this->postJson($this->url('generate'))->assertUnprocessable()
            ->assertJson(['message' => 'Gemini wouldn’t draw it: image generation isn’t part of Gemini’s free tier, or today’s limit is used up. Turn on billing for the Gemini API key in Google AI Studio, or use Find a photo instead.']);
    }

    public function test_a_saved_path_must_be_an_image_we_made_and_viewers_cannot_use_the_buttons(): void
    {
        foreach (['../.env', 'uploads/articles/featured-../../x.webp', 'uploads/articles/featured-abcdefabcdef.webp'] as $forged) {
            $this->actingAs($this->admin)->put("/admin/articles/{$this->article->id}", [
                'title' => $this->article->title, 'body' => $this->article->body, 'intent' => 'save', 'ai_image' => $forged,
            ])->assertSessionHasNoErrors();
            $this->assertNull($this->article->refresh()->featured_image, "{$forged} was ignored");
        }

        $viewer = User::factory()->create()->assignRole('Viewer');
        $this->actingAs($viewer)->postJson($this->url('search'))->assertForbidden();
        $this->postJson($this->url('generate'))->assertForbidden();
    }
}
