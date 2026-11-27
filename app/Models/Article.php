<?php

namespace App\Models;

use App\Support\Articles\Shortcodes;
use App\Support\Articles\Studio;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * An article in the University (/university/articles/{slug}). Written by hand
 * or drafted by Claude, checked by a person, then published now, on a date,
 * or with the launch batch. Deleting moves it to the bin.
 */
class Article extends Model
{
    use SoftDeletes;

    public const STATUSES = [
        'draft' => 'Draft',
        'in_review' => 'In review',
        'scheduled' => 'Scheduled',
        'published' => 'Published',
    ];

    /** The level bands from the brand bible, with their badge colours. */
    public const LEVELS = [
        'new' => ['New', '#0E7C86'],
        'beginner' => ['Beginner', '#2E7D32'],
        'intermediate' => ['Intermediate', '#1F4FA3'],
        'advanced' => ['Advanced', '#6A3FB5'],
        'open' => ['Open', '#9E2A2B'],
        'all' => ['All levels', '#5B6475'],
    ];

    /** The formats on the "New article" screen; the calendar uses more, which are kept as written. */
    public const FORMATS = ['Pillar guide', 'Guide', 'How-to', 'Explainer', 'News report', 'Data report', 'Interview', 'Buying guide', 'Product review', 'Comparison'];

    /** Length options on the "New article" form => [label, roughly how many words Claude aims for]. */
    public const LENGTHS = [
        'long' => ['Long, 2,500 to 3,500 words', 3000],
        'standard' => ['Standard, about 1,500 words', 1500],
        'news' => ['News, about 600 words', 600],
    ];

    /** The words. A change to any of these on save is kept as a revision. */
    public const CONTENT = ['title', 'excerpt', 'key_answer', 'body', 'faq', 'sources', 'meta_title', 'meta_description'];

    public const META_TITLE_MAX = 60;

    public const META_DESCRIPTION_MAX = 155;

    /** How many revisions to keep for each article. */
    public const REVISIONS_KEPT = 30;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'content_updated_at' => 'datetime',
            'writing_started_at' => 'datetime',
            'launch_batch' => 'boolean',
            'brief' => 'array',
            'faq' => 'array',
            'sources' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $article) {
            // Once an article is published its address stays put, so links to it keep working.
            if ($article->exists && $article->isDirty('slug') && $article->getOriginal('status') === 'published') {
                $article->slug = $article->getOriginal('slug');
            }

            if (blank($article->slug) || $article->isDirty('slug')) {
                $article->slug = static::freeSlug(static::class, $article->slug ?: $article->title, $article->id);
            }

            // Readers see "Updated" when a live article's words change, not when it's merely re-filed.
            if ($article->exists && $article->getOriginal('status') === 'published' && $article->isDirty(['title', 'key_answer', 'body', 'faq'])) {
                $article->content_updated_at = now();
            }
        });
    }

    /** A slug no other row of $model uses: "serving-tips", then "serving-tips-2". */
    public static function freeSlug(string $model, string $text, ?int $ignoreId = null): string
    {
        $base = Str::limit(Str::slug($text), 90, '') ?: 'untitled';
        $query = $model::query()->where('slug', 'like', "{$base}%")->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId));
        $taken = (in_array(SoftDeletes::class, class_uses_recursive($model)) ? $query->withTrashed() : $query)->pluck('slug')->flip();

        $slug = $base;
        for ($i = 2; $taken->has($slug); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /** The main category: the one in the breadcrumb and the address of the category page. */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ArticleCategory::class, 'article_category_id');
    }

    /** Any other categories the article also shows in. */
    public function extraCategories(): BelongsToMany
    {
        return $this->belongsToMany(ArticleCategory::class, 'article_category_links');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(ArticleTag::class, 'article_tag');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(ArticleRevision::class)->latest('id');
    }

    /**
     * What readers can see: published, or scheduled for a time that has passed.
     * Checking the clock here means a scheduled article goes live on time even
     * on a host with no cron job. A launch-batch article has no time until the
     * launch date is set, so it stays hidden.
     */
    public function scopeLive(Builder $query): void
    {
        $query->whereIn('status', ['published', 'scheduled'])->where('published_at', '<=', now());
    }

    /**
     * Whether anything is live, for the "Learn" links in the site header and footer.
     * Asked once per request. rescue: those are on every public page, so a database
     * that isn't migrated yet mustn't break them.
     */
    public static function anyLive(): bool
    {
        return once(fn () => rescue(fn () => static::live()->exists(), false, report: false));
    }

    public function isLive(): bool
    {
        return in_array($this->status, ['published', 'scheduled']) && $this->published_at?->lte(now());
    }

    /** Mark scheduled articles whose time has come as published. Tidies the lists; readers already see them. */
    public static function publishDue(): int
    {
        return static::where('status', 'scheduled')->where('published_at', '<=', now())->update(['status' => 'published', 'launch_batch' => false]);
    }

    public function statusLabel(): string
    {
        return $this->trashed() ? 'In the bin' : (self::STATUSES[$this->status] ?? $this->status);
    }

    public function statusBadge(): string
    {
        return match (true) {
            $this->trashed() => 'badge-danger',
            $this->status === 'published' => 'badge-success',
            $this->status === 'scheduled' => 'badge-pending',
            $this->status === 'in_review' => 'badge-review',
            default => 'badge-muted',
        };
    }

    public function levelLabel(): ?string
    {
        return self::LEVELS[$this->level][0] ?? null;
    }

    public function levelColour(): string
    {
        return self::LEVELS[$this->level][1] ?? self::LEVELS['all'][1];
    }

    /** "Mon 23 Nov, 9:00 am", "Goes live with the site", or when it was last touched. */
    public function dateLabel(): string
    {
        return match (true) {
            $this->status === 'scheduled' && $this->launch_batch && ! $this->published_at => 'With the launch batch',
            in_array($this->status, ['scheduled', 'published']) && $this->published_at !== null => $this->published_at->format('D j M, g:i a'),
            default => 'Edited '.$this->updated_at?->diffForHumans(),
        };
    }

    /** Claude has been asked for a draft and hasn't finished. */
    public function isBeingWritten(): bool
    {
        return in_array($this->writing_status, ['pending', 'writing']);
    }

    /** "Writing" for too long means the request died; let the editor start it again. */
    public function writingStalled(): bool
    {
        return $this->writing_status === 'writing' && $this->writing_started_at?->lt(now()->subMinutes(12));
    }

    /**
     * Keep the article's words as a revision, unless nothing changed since the last one.
     */
    public function keepRevision(string $note, ?User $user = null): ?ArticleRevision
    {
        $now = $this->only(self::CONTENT);
        $last = $this->revisions()->first();

        if ($last && $last->only(self::CONTENT) == $now) {
            return null;
        }

        $revision = $this->revisions()->create([...$now, 'note' => $note, 'user_id' => $user?->id, 'created_at' => now()]);

        $old = $this->revisions()->skip(self::REVISIONS_KEPT)->take(100)->pluck('id');
        $old->isNotEmpty() && ArticleRevision::whereIn('id', $old)->delete();

        return $revision;
    }

    public function url(): string
    {
        return route('university.article', $this->slug);
    }

    /** The path other articles use to link here. */
    public function path(): string
    {
        return Studio::articlePrefix().$this->slug;
    }

    /** How many other articles link to this one. */
    public function linkedFromCount(): int
    {
        return static::whereKeyNot($this->id)->where('body', 'like', '%'.$this->path().'%')->count();
    }

    /** The body as readers see it: shortcodes rendered, links to articles that aren't live yet shown as plain text. */
    public function renderedBody(): string
    {
        return static::hideUnpublishedLinks(Shortcodes::render((string) $this->body, $this));
    }

    /**
     * Articles can link to ones that are scheduled or still being written. Those
     * links show as plain text until the article they point to goes live.
     */
    public static function hideUnpublishedLinks(string $html): string
    {
        preg_match_all('~href="(?:https?://[^/"]+)?'.Studio::articleLinkPattern().'([a-z0-9-]+)/?(?:[?#][^"]*)?"~', $html, $matches);
        $slugs = array_unique($matches[1]);

        if (! $slugs) {
            return $html;
        }

        $live = static::live()->whereIn('slug', $slugs)->pluck('slug')->flip();

        return preg_replace_callback(
            '~<a\b[^>]*href="(?:https?://[^/"]+)?'.Studio::articleLinkPattern().'([a-z0-9-]+)/?(?:[?#][^"]*)?"[^>]*>(.*?)</a>~s',
            // A live link written under an earlier address (System Settings) points at today's, saving a redirect.
            fn (array $link) => isset($live[$link[1]])
                ? preg_replace('~(href="(?:https?://[^/"]+)?)'.Studio::articleLinkPattern().'~', '${1}'.Studio::articlePrefix(), $link[0], 1)
                : $link[2],
            $html,
        );
    }

    /**
     * The body with an id on each H2, and the list of H2s, for the table of contents.
     *
     * @return array{0: string, 1: array<int, array{id: string, text: string}>}
     */
    public static function withHeadingIds(string $html): array
    {
        $contents = [];
        $used = [];

        $html = preg_replace_callback('~<h2>(.*?)</h2>~s', function (array $match) use (&$contents, &$used) {
            $text = trim(html_entity_decode(strip_tags($match[1])));
            $id = $base = Str::slug($text) ?: 'section';
            for ($i = 2; isset($used[$id]); $i++) {
                $id = "{$base}-{$i}";
            }
            $used[$id] = true;
            $contents[] = ['id' => $id, 'text' => $text];

            return "<h2 id=\"{$id}\">{$match[1]}</h2>";
        }, $html);

        return [$html, $contents];
    }

    public function wordCount(): int
    {
        return str_word_count(strip_tags((string) $this->body));
    }

    public function readingMinutes(): int
    {
        return max(1, (int) round($this->wordCount() / 220));
    }

    public function imageUrl(): ?string
    {
        return $this->featured_image ? asset($this->featured_image) : null;
    }

    /** The 1200 x 630 crop made on upload, for Open Graph and Twitter cards. */
    public function shareImageUrl(): ?string
    {
        if (! $this->featured_image) {
            return null;
        }
        $share = preg_replace('~\.webp$~', '-share.webp', $this->featured_image);

        return asset(is_file(public_path($share)) ? $share : $this->featured_image);
    }

    /**
     * The checks shown before publishing. None of them block: they tell the
     * editor what to look at, as in the "Review and publish" design.
     *
     * @param  array<int, string>  $bannedWords
     * @return array<int, array{label: string, pass: bool}>
     */
    public function checks(array $bannedWords = []): array
    {
        $text = strip_tags((string) $this->body).' '.$this->title.' '.$this->key_answer;
        $found = collect($bannedWords)->filter(fn (string $word) => preg_match('/\b'.preg_quote($word, '/').'\b/iu', $text))->values();
        $dashes = substr_count($text, '—');
        $links = preg_match_all('~href="(?:https?://[^/"]+)?'.Studio::articleLinkPattern().'~', (string) $this->body);
        $videos = substr_count((string) $this->body, 'data-youtube-video');
        $metaTitle = Str::length($this->meta_title ?: $this->title);
        $metaText = Str::length((string) $this->meta_description);

        return array_values(array_filter([
            ['label' => match (true) {
                $found->isNotEmpty() && $dashes => "Banned words ({$found->implode(', ')}) and {$dashes} em ".Str::plural('dash', $dashes),
                $found->isNotEmpty() => 'Banned words: '.$found->implode(', '),
                $dashes > 0 => "{$dashes} em ".Str::plural('dash', $dashes).' to replace',
                default => 'No banned words or em dashes',
            }, 'pass' => $found->isEmpty() && ! $dashes],
            ['label' => $metaTitle <= self::META_TITLE_MAX && $metaText > 0 && $metaText <= self::META_DESCRIPTION_MAX
                ? 'Meta title and description in length'
                : ($metaText === 0 ? 'Meta description missing' : 'Meta title or description too long'),
                'pass' => $metaTitle <= self::META_TITLE_MAX && $metaText > 0 && $metaText <= self::META_DESCRIPTION_MAX],
            ['label' => filled($this->key_answer) ? 'Key answer at the top' : 'Key answer missing', 'pass' => filled($this->key_answer)],
            ['label' => $links ? "{$links} internal ".Str::plural('link', $links) : 'No links to other articles yet', 'pass' => $links > 0],
            ['label' => $this->faq ? count($this->faq).' FAQ '.Str::plural('question', count($this->faq)) : 'No FAQ yet', 'pass' => (bool) $this->faq],
            $videos ? ['label' => "{$videos} YouTube ".Str::plural('video', $videos).': watch before publishing', 'pass' => false] : null,
            ['label' => match (true) {
                ! $this->featured_image => 'Featured image missing',
                blank($this->featured_image_alt) => 'Featured image alt text missing',
                default => 'Featured image with alt text',
            }, 'pass' => $this->featured_image && filled($this->featured_image_alt)],
        ]));
    }
}
