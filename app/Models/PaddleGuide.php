<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** A "best paddles for..." list: ranked paddles, each with its own write-up. */
class PaddleGuide extends Model
{
    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return ['faqs' => 'array', 'published_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $guide) {
            $guide->slug = $guide->slug ?: Str::slug($guide->short_title ?: $guide->title);
        });
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function items(): HasMany
    {
        return $this->hasMany(PaddleGuideItem::class)->orderBy('position')->orderBy('id');
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('status', 'published');
    }

    public function url(): string
    {
        return route('gear.guide', $this);
    }

    /** About 200 words a minute, counting the write-ups. */
    public function readingMinutes(): int
    {
        $text = implode(' ', [$this->standfirst, $this->intro, $this->method, $this->closing, ...$this->items->pluck('writeup')->all()]);

        return max(1, (int) round(str_word_count(strip_tags($text)) / 200));
    }
}
