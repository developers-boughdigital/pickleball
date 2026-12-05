<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Once;

/** A question and answer shown at the foot of the pages it's assigned to. */
class Faq extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['pages' => 'array', 'published' => 'boolean'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected static function booted(): void
    {
        $forget = function () {
            Cache::forget('faqs');
            Once::flush();
        };
        static::saved($forget);
        static::deleted($forget);
    }

    /**
     * Words in braces that the Find play pages fill in with their own data.
     * The examples are only a fallback; the form shows how each reads on /play.
     */
    public const FILLS = [
        'place' => ['The place name', 'New South Wales'],
        'venues' => ['How many venues there are (suburb pages add “within 5 km”)', '17 venues'],
        'highlights' => ['The busiest areas, or on smaller places the closest venues', '8 in Sydney and 2 in Richmond and Tweed'],
        'indoor' => ['How many venues have indoor courts', '8 venues'],
        'largest' => ['The venues with the most courts', 'Pickledome in Fadden and Kariong Courts in Kariong'],
        'price' => ['What a casual club session costs', '$7 to $12'],
        'outdoor' => ['How many venues have outdoor courts', '9 venues'],
        'free' => ['How many venues are free to use', '2 venues'],
    ];

    /** Pages that have the FILLS values. */
    public const FILL_PAGES = ['play', 'play/*'];

    /**
     * The published questions for one page, in order, with the auto-fills filled in.
     *
     * @param  array<string, ?string>  $fills  the page's values for FILLS (only Find play pages have them)
     * @return list<array{question: string, answer: string}>
     */
    public static function forPath(string $path, array $fills = []): array
    {
        $all = once(fn () => rescue(fn () => Cache::rememberForever('faqs', fn () => static::where('published', true)
            ->orderBy('position')->orderBy('id')
            ->get(['question', 'answer', 'pages'])
            ->map(fn (self $faq) => $faq->only(['question', 'answer', 'pages']))
            ->all()), [], report: false));

        $faqs = [];
        foreach ($all as $faq) {
            if (! static::matches($faq['pages'] ?? [], $path)) {
                continue;
            }
            $question = static::fillIn($faq['question'], $fills);
            $answer = static::fillIn($faq['answer'], $fills);
            if ($question !== null && $answer !== null) {
                $faqs[] = ['question' => $question, 'answer' => $answer];
            }
        }

        return $faqs;
    }

    /**
     * Puts the page's values into {place}, {venues}... Text in [square brackets] around a
     * fill is dropped when that fill has no data on the page; a fill outside brackets with
     * no data means the page can't answer, so null.
     *
     * @param  array<string, ?string>  $fills
     */
    public static function fillIn(string $text, array $fills): ?string
    {
        if (static::fillsIn($text) === []) {
            return $text;
        }

        $known = fn (string $part) => static::fillsIn($part) !== [] && collect(static::fillsIn($part))->every(fn ($name) => filled($fills[$name] ?? null));

        // Optional parts first: kept (without the brackets) only when every fill in them has a value.
        $text = preg_replace_callback('/\[([^\[\]]*)\]/', fn (array $m) => static::fillsIn($m[1]) === []
            ? $m[0]
            : ($known($m[1]) ? $m[1] : ''), $text);

        if (static::fillsIn($text) !== [] && ! $known($text)) {
            return null;
        }

        return preg_replace_callback('/\{([a-z_]+)\}/', fn (array $m) => array_key_exists($m[1], static::FILLS) ? $fills[$m[1]] : $m[0], $text);
    }

    /**
     * The auto-fills a piece of text uses, by name.
     *
     * @return list<string>
     */
    public static function fillsIn(string $text): array
    {
        preg_match_all('/\{([a-z_]+)\}/', $text, $matches);

        return array_values(array_unique(array_intersect($matches[1], array_keys(static::FILLS))));
    }

    /** Does this FAQ use any auto-fills? */
    public function isAutoFilled(): bool
    {
        return static::fillsIn($this->question.' '.$this->answer) !== [];
    }

    /**
     * "play" is that page only, "play/*" every page under it, "*" every page.
     *
     * @param  list<string>  $patterns
     */
    public static function matches(array $patterns, string $path): bool
    {
        $path = PageMeta::normalise($path);

        foreach ($patterns as $pattern) {
            $pattern = trim($pattern);

            if ($pattern === '*' || $pattern === '/*') {
                return true;
            }
            if (str_ends_with($pattern, '/*')) {
                if (str_starts_with($path, PageMeta::normalise(substr($pattern, 0, -2)).'/')) {
                    return true;
                }
            } elseif ($pattern !== '' && PageMeta::normalise($pattern) === $path) {
                return true;
            }
        }

        return false;
    }

    /**
     * Adds the questions to the page's FAQPage node, or adds one. Google wants a single
     * FAQPage per page, and some pages (locations, articles) already write their own.
     *
     * @param  list<array>  $schema
     * @param  list<array{question: string, answer: string}>  $faqs
     */
    public static function addToSchema(array $schema, array $faqs): array
    {
        $questions = array_map(fn (array $faq) => [
            '@type' => 'Question',
            'name' => $faq['question'],
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => $faq['answer']],
        ], $faqs);

        foreach ($schema as $i => $node) {
            if (($node['@type'] ?? null) === 'FAQPage') {
                $schema[$i]['mainEntity'] = [...($node['mainEntity'] ?? []), ...$questions];

                return $schema;
            }
        }

        return [...$schema, ['@type' => 'FAQPage', 'mainEntity' => $questions]];
    }

    /** @param  list<array>  $schema */
    public static function schemaHasFaq(array $schema): bool
    {
        return collect($schema)->contains(fn ($node) => ($node['@type'] ?? null) === 'FAQPage');
    }
}
