<?php

namespace App\Support\Articles;

use App\Models\Article;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * A featured image for an article, without leaving the editor. The writing AI reads the
 * article and describes the picture it needs, then either:
 *
 *  - generate(): Gemini draws it (any Gemini image model; needs billing, as image
 *    generation isn't in Gemini's free tier), or
 *  - search() / fetch(): we look for an openly licensed photo on Openverse, limited to
 *    licences that allow commercial use, and keep the credit the licence asks for.
 *
 * Images are saved like uploads (WebP plus a share crop) but only become the article's
 * featured image when the editor saves the article.
 */
class FeaturedImage
{
    private const OPENVERSE = 'https://api.openverse.org/v1/images/';

    /** Biggest photo we'll download, in bytes. */
    private const MAX_BYTES = 15 * 1024 * 1024;

    public function __construct(private AiStream $ai) {}

    /**
     * The AI's reading of the article: what to draw, the alt text, and words to search for.
     * Falls back to the title and keyword if the writing AI isn't connected or fails.
     *
     * @return array{prompt: string, alt: string, search: string}
     */
    public function describe(Article $article): array
    {
        $topic = $article->primary_keyword ?: $article->title;
        $planned = $article->brief['images'][0] ?? null; // the draft writer's own image suggestion
        $fallback = [
            'prompt' => $planned['brief'] ?? "A realistic editorial photo for an article titled “{$article->title}”.",
            'alt' => $planned['alt'] ?? Str::limit((string) $article->title, 190),
            'search' => $this->aboutPickleball((string) $topic),
        ];

        if (! $this->ai->isConfigured()) {
            return $fallback;
        }

        $text = collect([
            'Title: '.$article->title,
            $article->category ? 'Category: '.$article->category->name : null,
            $article->primary_keyword ? 'Keyword: '.$article->primary_keyword : null,
            $article->key_answer ? 'Key answer: '.$article->key_answer : null,
            $planned ? 'The writer suggested this image: '.$planned['brief'] : null,
            // The opening of the article is enough to know what it's about.
            filled($body = Str::squish(strip_tags((string) $article->body))) ? 'Article: '.Str::limit($body, 4000) : null,
            ! filled($body) && filled($article->brief['instructions'] ?? null) ? 'Brief: '.$article->brief['instructions'] : null,
        ])->filter()->implode("\n");

        $system = <<<'TXT'
            You pick the featured image for an article on an Australian pickleball website. Read the article and answer in exactly three lines:
            PROMPT: a description for an image generator of one realistic editorial photograph that fits the article. Say the scene, the setting (Australian, outdoors or indoors as fits), the light and the camera angle. No text, logos, brand names, watermarks or famous people. Wide 16:9 framing.
            ALT: alt text for that image, under 150 characters, describing what it shows.
            SEARCH: two to four plain words to search a photo library with, most important first, e.g. "pickleball paddle ball".
            TXT;

        // A second try if the reply fails or comes back cut short; then the plain fallback.
        for ($try = 1; $try <= 2; $try++) {
            try {
                $reply = '';
                foreach ($this->ai->stream($system, $text) as $chunk) {
                    $reply .= $chunk;
                }
            } catch (Throwable) {
                continue;
            }

            $line = fn (string $label) => preg_match('/^\W*'.$label.'\W*:\s*(.+)$/mi', $reply, $match) ? Str::squish(trim($match[1], ' "*')) : null;
            if ($line('PROMPT') && $line('SEARCH')) {
                return [
                    'prompt' => $line('PROMPT'),
                    'alt' => Str::limit($line('ALT') ?: $fallback['alt'], 190, ''),
                    'search' => $this->aboutPickleball($line('SEARCH')),
                ];
            }
        }

        return $fallback;
    }

    /** Search words that stay on topic: "how to serve" finds dinner plates, "pickleball how to serve" doesn't. */
    private function aboutPickleball(string $words): string
    {
        $words = Str::squish(preg_replace('/[^\pL\pN ]+/u', ' ', $words));

        return Str::limit(Str::contains(Str::lower($words), 'pickleball') ? $words : trim("pickleball {$words}"), 80, '');
    }

    /**
     * Asks Gemini to draw the image and saves it.
     *
     * @return array{path: string, url: string, alt: string, credit: ?string}
     */
    public function generate(Article $article): array
    {
        $key = Ai::key('gemini');
        if (blank($key)) {
            throw new DraftFailed('Generating images uses Gemini. Add a Gemini API key in System Settings › AI for writing articles, then try again.');
        }

        $about = $this->describe($article);
        $model = (string) config('services.ai.image_model');

        try {
            $response = Http::withHeaders(['x-goog-api-key' => $key])->acceptJson()->timeout(120)
                ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                    'contents' => [['role' => 'user', 'parts' => [['text' => $about['prompt']]]]],
                    'generationConfig' => ['responseModalities' => ['IMAGE'], 'imageConfig' => ['aspectRatio' => '16:9', 'imageSize' => '2K']],
                ]);
        } catch (ConnectionException $error) {
            throw new DraftFailed(Ai::isCertificateProblem($error) ? Ai::CERTIFICATE_HELP : 'We couldn’t reach Gemini. Try again in a minute.');
        }

        if (! $response->successful()) {
            $said = Str::limit((string) ($response->json('error.message') ?? ''), 200);
            throw new DraftFailed(match (true) {
                $response->status() === 429 => 'Gemini wouldn’t draw it: image generation isn’t part of Gemini’s free tier, or today’s limit is used up. Turn on billing for the Gemini API key in Google AI Studio, or use Find a photo instead.',
                in_array($response->status(), [401, 403]) => 'Gemini rejected the API key. Check it in System Settings.',
                $response->status() === 404 => "Gemini doesn’t know the image model “{$model}”. Set GEMINI_IMAGE_MODEL to one your key can use.",
                default => 'Gemini couldn’t draw it'.($said !== '' ? ": {$said}" : ' (error '.$response->status().').'),
            });
        }

        $image = collect($response->json('candidates.0.content.parts') ?? [])->first(fn (array $part) => isset($part['inlineData']['data']));
        if (! $image) {
            throw new DraftFailed('Gemini didn’t send an image back. It sometimes declines a description; try again, or use Find a photo.');
        }

        return $this->save(base64_decode($image['inlineData']['data']), $about['alt'], null);
    }

    /**
     * Openly licensed photos that may be used commercially, for the editor to choose from.
     *
     * @return array{search: string, results: list<array{id: string, thumb: string, title: string, credit: string, size: string}>}
     */
    public function search(Article $article, ?string $words = null): array
    {
        $search = Str::squish((string) $words) ?: $this->describe($article)['search'];
        $results = $this->openverse($search);

        // Too narrow? Try the first two words, then just the sport.
        foreach (array_unique([Str::of($search)->explode(' ')->take(2)->implode(' '), 'pickleball']) as $wider) {
            if (count($results) >= 3) {
                break;
            }
            if (Str::lower($wider) !== Str::lower($search)) {
                $results = [...$results, ...$this->openverse($wider)];
            }
        }

        // Photos that say they're pickleball first: a loose word like "court" also finds courtrooms.
        $results = collect($results)->unique('id')
            ->sortBy(fn (array $photo) => $photo['pickleball'] ? 0 : 1)
            ->take(12)
            ->map(fn (array $photo) => Arr::except($photo, 'pickleball'))
            ->values()->all();

        return ['search' => $search, 'results' => $results];
    }

    /**
     * Downloads the chosen photo. Only an Openverse id comes from the browser. Its address and
     * credit come from our own search (remembered for an hour) or from Openverse again, so
     * nobody can make the server fetch anything else.
     *
     * @return array{path: string, url: string, alt: string, credit: ?string}
     */
    public function fetch(string $id): array
    {
        if (! Str::isUuid($id)) {
            throw new DraftFailed('That photo couldn’t be found.');
        }

        try {
            $photo = Cache::get("openverse-photo:{$id}") ?? $this->lookUp($id);
            if (! filter_var($photo['url'] ?? null, FILTER_VALIDATE_URL) || ! str_starts_with($photo['url'], 'https://')) {
                throw new DraftFailed('That photo isn’t available any more. Pick another.');
            }

            $download = Http::timeout(60)->withUserAgent($this->agent())->get($photo['url']);
        } catch (ConnectionException) {
            throw new DraftFailed('We couldn’t download that photo. Try again or pick another.');
        }

        $bytes = $download->body();
        if (! $download->successful() || strlen($bytes) > self::MAX_BYTES || ! Str::startsWith((string) $download->header('Content-Type'), 'image/')) {
            throw new DraftFailed('That photo couldn’t be downloaded. Pick another.');
        }

        $alt = Str::limit(Str::squish((string) ($photo['title'] ?: 'Pickleball photo')), 190, '');

        return $this->save($bytes, $alt, Str::limit(Str::squish((string) $photo['attribution']), 300, ''));
    }

    /** @return array{url: ?string, title: ?string, attribution: ?string} */
    private function lookUp(string $id): array
    {
        $photo = $this->openverseRequest()->get(self::OPENVERSE.$id.'/');

        return $photo->successful() ? ['url' => $photo->json('url'), 'title' => $photo->json('title'), 'attribution' => $photo->json('attribution')] : ['url' => null, 'title' => null, 'attribution' => null];
    }

    /** Openverse's thumbnail service is refused for Wikimedia photos; Wikimedia makes its own at set widths. */
    private function preview(array $photo): string
    {
        if (preg_match('#^https://upload\.wikimedia\.org/wikipedia/commons/([0-9a-f])/([0-9a-f]{2})/([^/]+\.(?:jpe?g|png))$#i', (string) ($photo['url'] ?? ''), $part)) {
            return "https://upload.wikimedia.org/wikipedia/commons/thumb/{$part[1]}/{$part[2]}/{$part[3]}/500px-{$part[3]}";
        }

        return (string) ($photo['thumbnail'] ?? $photo['url'] ?? '');
    }

    /** @return list<array{id: string, thumb: string, title: string, credit: string, size: string}> */
    private function openverse(string $search): array
    {
        try {
            $response = $this->openverseRequest()->get(self::OPENVERSE, [
                'q' => $search,
                // Commercial use, and changes allowed (we resize and crop): leaves out NC and ND licences.
                'license_type' => 'commercial,modification',
                'mature' => 'false',
                'page_size' => 20,
            ]);
        } catch (ConnectionException) {
            throw new DraftFailed('We couldn’t reach the photo library. Try again in a minute.');
        }

        if (! $response->successful()) {
            throw new DraftFailed($response->status() === 429 ? 'The photo library is busy. Try again in a minute.' : 'The photo library couldn’t search right now. Try again later.');
        }

        return collect($response->json('results') ?? [])
            // Big enough for a 1200-wide share image, and not a portrait strip.
            ->filter(fn (array $photo) => ($photo['width'] ?? 0) >= 1000 && ($photo['height'] ?? 0) > 0 && $photo['width'] / $photo['height'] >= 1.1)
            // Remembered for the editor's pick, so it needs no second call to Openverse.
            ->each(fn (array $photo) => Cache::put('openverse-photo:'.$photo['id'], Arr::only($photo, ['url', 'title', 'attribution']), now()->addHour()))
            ->map(fn (array $photo) => [
                'id' => (string) $photo['id'],
                'thumb' => $this->preview($photo),
                'title' => Str::limit((string) ($photo['title'] ?? ''), 80),
                'credit' => Str::limit(Str::squish((string) ($photo['attribution'] ?? '')), 300, ''),
                'size' => ($photo['width'] ?? '?').' × '.($photo['height'] ?? '?'),
                'pickleball' => Str::contains(Str::lower(($photo['title'] ?? '').' '.collect($photo['tags'] ?? [])->pluck('name')->implode(' ')), 'pickleball'),
            ])
            ->values()->all();
    }

    private function openverseRequest(): PendingRequest
    {
        // Openverse sometimes answers a single request with a server error; one quiet retry hides that.
        return Http::acceptJson()->timeout(20)->withUserAgent($this->agent())
            ->retry(2, 800, fn (Throwable $e) => $e instanceof RequestException && $e->response->serverError(), throw: false);
    }

    private function agent(): string
    {
        return config('app.name').' article studio (+'.config('app.url').')';
    }

    /** @return array{path: string, url: string, alt: string, credit: ?string} */
    private function save(string $bytes, string $alt, ?string $credit): array
    {
        try {
            $path = Images::storeBytes($bytes, 'featured', withShareCrop: true);
        } catch (Throwable) {
            throw new DraftFailed('That image couldn’t be read. Try again.');
        }

        return ['path' => $path, 'url' => asset($path), 'alt' => $alt, 'credit' => $credit ?: null];
    }
}
