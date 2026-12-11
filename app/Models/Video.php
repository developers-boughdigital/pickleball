<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A YouTube video in the Video hub (/learn/videos). Its topic is an article category and its
 * level one of the article level bands, so videos and guides are sorted the same way.
 */
class Video extends Model
{
    protected $guarded = ['id', 'created_at', 'updated_at'];

    public const KINDS = ['video' => 'Video', 'replay' => 'Tournament replay'];

    public const STATUSES = ['draft' => 'Draft', 'published' => 'Published'];

    protected function casts(): array
    {
        return ['chapters' => 'array', 'featured' => 'boolean', 'published_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $video) {
            $video->slug = $video->slug ?: static::freeSlug($video->title, $video->id);
        });
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ArticleCategory::class, 'article_category_id');
    }

    /** The guide offered under the video as "Read the full guide". */
    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }

    public function scopeLive(Builder $query): void
    {
        $query->where('status', 'published')->where('published_at', '<=', now());
    }

    public function isLive(): bool
    {
        return $this->status === 'published' && $this->published_at?->lte(now());
    }

    public function isReplay(): bool
    {
        return $this->kind === 'replay';
    }

    public function url(): string
    {
        return route('videos.show', $this);
    }

    /** YouTube's own still. hqdefault exists for every video; the card crops it to 16:9. */
    public function thumbnailUrl(): string
    {
        return "https://i.ytimg.com/vi/{$this->youtube_id}/hqdefault.jpg";
    }

    /** The privacy-enhanced player, which sets no cookies until the video plays. */
    public function embedUrl(int $start = 0): string
    {
        return "https://www.youtube-nocookie.com/embed/{$this->youtube_id}?autoplay=1&rel=0".($start > 0 ? '&start='.$start : '');
    }

    public function watchUrl(): string
    {
        return "https://www.youtube.com/watch?v={$this->youtube_id}";
    }

    public function levelLabel(): ?string
    {
        return Article::LEVELS[$this->level][0] ?? null;
    }

    public function levelColour(): string
    {
        return Article::LEVELS[$this->level][1] ?? Article::LEVELS['all'][1];
    }

    /** The small line under a card's title: "Technique · Beginner", or for a replay its date. */
    public function meta(): string
    {
        $topic = $this->category?->isOn() ? $this->category->name : null;

        return collect($this->isReplay()
            ? [$this->published_at?->format('j M Y'), $this->presenter]
            : [$topic, $this->levelLabel()])->filter()->implode(' · ');
    }

    /**
     * The video's id from whatever the editor pasted: a watch, share, embed, Shorts or live link, or the id itself.
     */
    public static function youtubeId(?string $input): ?string
    {
        $input = trim((string) $input);

        if (preg_match('~^[A-Za-z0-9_-]{11}$~', $input)) {
            return $input;
        }

        $pattern = '~^(?:https?://)?(?:www\.|m\.)?(?:youtu\.be/|youtube(?:-nocookie)?\.com/(?:watch\?(?:[^#]*&)?v=|embed/|shorts/|live/|v/))([A-Za-z0-9_-]{11})(?:[?&#/].*)?$~i';

        return preg_match($pattern, $input, $match) ? $match[1] : null;
    }

    /**
     * Chapters typed one a line, "1:05 Soft hands and the lift". Lines without a time are skipped.
     *
     * @return list<array{time: string, seconds: int, title: string}>
     */
    public static function parseChapters(?string $text): array
    {
        $chapters = [];
        foreach (preg_split('/\R/', (string) $text) as $line) {
            if (preg_match('/^\s*\[?((?:\d{1,2}:)?\d{1,2}:\d{2})\]?\s*[-–—:]?\s*(.+?)\s*$/u', $line, $match)) {
                $parts = array_reverse(array_map('intval', explode(':', $match[1])));
                $seconds = $parts[0] + ($parts[1] ?? 0) * 60 + ($parts[2] ?? 0) * 3600;
                $chapters[] = ['time' => $match[1], 'seconds' => $seconds, 'title' => Str::limit($match[2], 120, '')];
            }
        }

        return $chapters;
    }

    public function chapterText(): string
    {
        return collect($this->chapters ?? [])->map(fn (array $chapter) => $chapter['time'].' '.$chapter['title'])->implode("\n");
    }

    private static function freeSlug(string $title, ?int $ignore): string
    {
        $base = Str::slug($title) ?: 'video';
        $slug = $base;
        for ($i = 2; static::where('slug', $slug)->when($ignore, fn ($query) => $query->whereKeyNot($ignore))->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
