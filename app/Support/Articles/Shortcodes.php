<?php

namespace App\Support\Articles;

use App\Models\Article;
use App\Models\ArticleTag;
use App\Models\Club;
use App\Models\ContactForm;
use App\Models\Setting;
use App\Models\Venue;
use Illuminate\Support\Str;

/**
 * Rendered at display time, so live blocks always show current data. Used in article bodies
 * and in page-builder layouts (PageBuilder\Layout), so they work on any page.
 */
class Shortcodes
{
    /** "built": its tool exists, so it can be switched on. "on": the default switch. */
    public const ALL = [
        'venue-finder' => ['label' => 'Venue finder', 'about' => 'Suburb or postcode search that opens the venue directory.', 'insert' => '[venue-finder]', 'built' => true, 'on' => true],
        'coach-finder' => ['label' => 'Coach finder', 'about' => 'Coach search, optionally for one level.', 'insert' => '[coach-finder level="beginner"]', 'built' => true, 'on' => false],
        'location-stats' => ['label' => 'Location stats', 'about' => 'Live counts of venues and clubs in a suburb, council, city or state.', 'insert' => '[location-stats suburb="briar-hill"]', 'built' => true, 'on' => true],
        'venue-card' => ['label' => 'Venue card', 'about' => 'One venue from the directory. Use its address slug or V-number.', 'insert' => '[venue-card id="venue-slug"]', 'built' => true, 'on' => true],
        'related' => ['label' => 'Related articles', 'about' => 'Three live articles that share a tag.', 'insert' => '[related tag="kitchen"]', 'built' => true, 'on' => true],
        'paddle-selector' => ['label' => 'Paddle Selector', 'about' => 'Promo card for the Paddle Selector tool.', 'insert' => '[paddle-selector]', 'built' => false, 'on' => false],
        'dupr-estimator' => ['label' => 'DUPR estimator', 'about' => 'Short quiz that gives a level band with its DUPR range.', 'insert' => '[dupr-estimator]', 'built' => false, 'on' => false],
        'paddle-card' => ['label' => 'Paddle card', 'about' => 'A paddle with its price and where to buy it.', 'insert' => '[paddle-card id="paddle-slug"]', 'built' => false, 'on' => false],
        'newsletter' => ['label' => 'Newsletter sign-up', 'about' => 'Email sign-up, for the end of an article.', 'insert' => '[newsletter]', 'built' => false, 'on' => false],
        'contact-form' => ['label' => 'Contact form', 'about' => 'A form from Contact > Forms. Its id is shown beside it there.', 'insert' => '[contact-form id="contact"]', 'built' => true, 'on' => true],
        'button' => ['label' => 'Button', 'about' => 'A large button to a page on this site or another site.', 'insert' => '[button url="/explore/clubs" text="Find a club"]', 'built' => true, 'on' => true],
    ];

    // A value in straight quotes, quotes the editor turned into entities, or curly quotes pasted from Word.
    private const ATTRIBUTE = '([a-z_]+)\s*=\s*(?:"([^"]*)"|&quot;(.*?)&quot;|“([^”]*)”)';

    /** @var array<string, bool>|null */
    private static ?array $switches = null;

    public static function isOn(string $name): bool
    {
        $saved = static::$switches ??= (array) json_decode((string) rescue(fn () => Setting::values()['shortcodes'] ?? null, null, report: false), true);

        return (self::ALL[$name]['built'] ?? false) && (bool) ($saved[$name] ?? self::ALL[$name]['on'] ?? false);
    }

    /** @param array<string, bool> $switches */
    public static function save(array $switches): void
    {
        Setting::put(['shortcodes' => json_encode(collect(self::ALL)->mapWithKeys(fn ($code, $name) => [$name => (bool) ($switches[$name] ?? false)])->all())]);
        static::$switches = null;
    }

    /** Switches are cached for the request; tests change them mid-way. */
    public static function flush(): void
    {
        static::$switches = null;
    }

    public static function live(): array
    {
        return array_filter(self::ALL, fn ($code, $name) => static::isOn($name), ARRAY_FILTER_USE_BOTH);
    }

    public static function render(string $html, ?Article $article = null): string
    {
        $names = implode('|', array_map('preg_quote', array_keys(self::ALL)));

        // The editor wraps a shortcode on its own line in <p>, and a card can't sit in a paragraph, so take the wrapper too.
        return preg_replace_callback(
            '~(?:<p>\s*)?\[('.$names.')((?:\s+'.self::ATTRIBUTE.')*)\s*\](?:\s*</p>)?~iu',
            fn (array $match) => static::one(strtolower($match[1]), static::attributes($match[2]), $article) ?? '',
            $html,
        );
    }

    /** Plain text for meta descriptions: shortcodes go, and paragraphs keep a space between them. */
    public static function plainText(string $html): string
    {
        $names = implode('|', array_map('preg_quote', array_keys(self::ALL)));
        $html = preg_replace('~\[(?:'.$names.')\b[^\]]*\]~iu', ' ', str_replace('</', ' </', $html));

        return (string) str(strip_tags($html))->squish();
    }

    /**
     * @return array<string, string>
     */
    private static function attributes(string $text): array
    {
        preg_match_all('~'.self::ATTRIBUTE.'~iu', $text, $matches, PREG_SET_ORDER);

        return collect($matches)->mapWithKeys(fn (array $match) => [
            strtolower($match[1]) => trim(html_entity_decode($match[2] ?: ($match[3] ?? '') ?: ($match[4] ?? ''))),
        ])->all();
    }

    private static function one(string $name, array $attributes, ?Article $article): ?string
    {
        if (! static::isOn($name)) {
            // Plain content blocks just disappear; tool promos say the tool is on its way.
            return in_array($name, ['button', 'venue-card', 'related', 'location-stats', 'contact-form'])
                ? null
                : view('university.shortcodes.waitlist', ['code' => self::ALL[$name]])->render();
        }

        return match ($name) {
            'venue-finder' => view('university.shortcodes.venue-finder', ['level' => Club::LEVELS[$attributes['level'] ?? ''] ?? null])->render(),
            'coach-finder' => view('university.shortcodes.coach-finder', ['level' => array_key_exists($attributes['level'] ?? '', Club::LEVELS) ? $attributes['level'] : null])->render(),
            'location-stats' => static::locationStats($attributes),
            'venue-card' => static::venueCard($attributes['id'] ?? ''),
            'related' => static::related($attributes['tag'] ?? '', $article),
            'button' => static::button($attributes),
            'contact-form' => static::contactForm($attributes['id'] ?? ContactForm::MAIN),
            default => null,
        };
    }

    private static function locationStats(array $attributes): ?string
    {
        $level = collect(['suburb', 'council', 'city', 'state'])->first(fn (string $level) => filled($attributes[$level] ?? null));
        if (! $level) {
            return null;
        }

        $slug = Str::slug($attributes[$level]);
        $counts = [];
        $name = null;
        foreach ([Venue::class => 'venues', Club::class => 'clubs'] as $model => $key) {
            $rows = $model::query()->where('status', 'published')
                ->when($level === 'state', fn ($query) => $query->where('state', Str::upper($attributes[$level])), fn ($query) => $query->whereNotNull($level))
                ->get([$level, 'state']);
            $matching = $level === 'state' ? $rows : $rows->filter(fn ($row) => Str::slug($row->{$level}) === $slug);
            $counts[$key] = $matching->count();
            $name ??= $level === 'state' ? (Venue::STATE_NAMES[Str::upper($attributes[$level])] ?? null) : $matching->first()?->{$level};
        }

        // A place we hold nothing for shows nothing, rather than "0 venues".
        return $name && array_sum($counts)
            ? view('university.shortcodes.location-stats', ['name' => $name, 'counts' => $counts])->render()
            : null;
    }

    private static function venueCard(string $id): ?string
    {
        $venue = $id === '' ? null : Venue::where('status', 'published')
            ->where(fn ($query) => $query->where('slug', $id)->orWhere('ref', Str::upper($id))->orWhere('id', Str::isUuid($id) ? $id : null))
            ->first();

        // Unpublished or a mistyped id: render nothing rather than the raw code.
        return $venue ? view('university.shortcodes.venue-card', ['venue' => $venue])->render() : null;
    }

    private static function related(string $tagSlug, ?Article $article): ?string
    {
        $tag = ArticleTag::where('slug', Str::slug($tagSlug))->first();
        if (! $tag) {
            return null;
        }

        $articles = Article::live()->text()
            ->whereHas('tags', fn ($query) => $query->whereIn('article_tags.id', $tag->branchIds()))
            ->when($article?->exists, fn ($query) => $query->whereKeyNot($article->id))
            ->latest('published_at')->take(3)->get();

        return $articles->isEmpty() ? null : view('university.shortcodes.related', ['articles' => $articles])->render();
    }

    private static function contactForm(string $id): ?string
    {
        $form = ContactForm::where('key', strtolower($id))->orWhere('id', ctype_digit($id) ? (int) $id : 0)->with('fields')->first();

        // A deleted form or a mistyped id: show nothing rather than the raw code.
        return $form ? view('contact.shortcode', ['form' => $form])->render() : null;
    }

    private static function button(array $attributes): ?string
    {
        $url = $attributes['url'] ?? '';

        if (! preg_match('~^(https?://|/(?!/))~i', $url)) {
            return null;
        }

        return view('university.shortcodes.button', ['url' => $url, 'text' => $attributes['text'] ?? 'Find out more'])->render();
    }
}
