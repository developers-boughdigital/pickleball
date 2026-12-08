<?php

namespace App\Models;

use App\Support\Gear\Scoring;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** A paddle sold in Australia, with its specs, scores out of 10 and our review. */
class Paddle extends Model
{
    public const STATUSES = ['draft' => 'Draft', 'published' => 'Published'];

    /** Key => [name, what it's like]. */
    public const SHAPES = [
        'widebody' => ['Widebody', 'Bigger sweet spot'],
        'hybrid' => ['Hybrid', 'Balanced reach'],
        'elongated' => ['Elongated', 'Reach and power'],
    ];

    public const CORE_TYPES = ['honeycomb' => 'Polymer honeycomb', 'honeycomb_foam' => 'Honeycomb + foam', 'foam' => 'Full foam'];

    public const FACES = ['raw_carbon' => 'Raw carbon', 'carbon' => 'Carbon fibre', 'fibreglass' => 'Fibreglass', 'graphite' => 'Graphite'];

    /** Key => [full name, short name for the score tiles]. */
    public const SCORES = [
        'power' => ['Power', 'Power'],
        'control' => ['Control and touch', 'Control'],
        'spin' => ['Spin', 'Spin'],
        'hand_speed' => ['Hand speed', 'Hand speed'],
        'forgiveness' => ['Forgiveness', 'Forgiving'],
    ];

    /** Key => [name, grams from, grams to, what it's like]. */
    public const WEIGHTS = [
        'light' => ['Light', 0, 214, 'Under 215 g · easy on the arm'],
        'mid' => ['Mid', 215, 235, '215 to 235 g · suits most players'],
        'heavy' => ['Heavy', 236, 999, 'Over 235 g · more drive'],
    ];

    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return [
            'levels' => 'array',
            'pros' => 'array',
            'cons' => 'array',
            'good_for' => 'array',
            'look_elsewhere' => 'array',
            'faqs' => 'array',
            'gallery' => 'array',
            'weight_g' => 'integer',
            'core_mm' => 'float',
            'length_in' => 'float',
            'width_in' => 'float',
            'handle_in' => 'float',
            'grip_in' => 'float',
            'swing_weight' => 'integer',
            'twist_weight' => 'float',
            'usap_approved' => 'boolean',
            'cover_included' => 'boolean',
            'elbow_friendly' => 'boolean',
            'rrp_cents' => 'integer',
            'score_power' => 'float',
            'score_control' => 'float',
            'score_spin' => 'float',
            'score_hand_speed' => 'float',
            'score_forgiveness' => 'float',
            'published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $paddle) {
            $paddle->slug = static::uniqueSlug($paddle->slug ?: $paddle->fullName());
        });
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(PaddleBrand::class);
    }

    public function prices(): HasMany
    {
        return $this->hasMany(PaddlePrice::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(PaddleQuestion::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(PaddleReview::class);
    }

    public function guideItems(): HasMany
    {
        return $this->hasMany(PaddleGuideItem::class);
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('status', 'published');
    }

    public function isPublished(): bool
    {
        return $this->status === 'published';
    }

    /** "Six Zero Quartz". The name may already start with the brand. */
    public function fullName(): string
    {
        $brand = $this->brand?->name;

        return $brand && ! Str::startsWith(Str::lower($this->name), Str::lower($brand)) ? "{$brand} {$this->name}" : (string) $this->name;
    }

    public function url(): string
    {
        return route('gear.paddle', $this);
    }

    /** @return array<string, ?float> key => score out of 10 */
    public function scores(): array
    {
        return collect(self::SCORES)->mapWithKeys(fn ($names, string $key) => [$key => $this->{"score_{$key}"}])->all();
    }

    /** The highest scores first: ['spin' => 8.0, 'control' => 7.0]. */
    public function topScores(int $count = 3): array
    {
        return collect($this->scores())->filter(fn ($score) => $score !== null)->sortDesc()->take($count)->all();
    }

    /** What the specs say the scores should be; the admin form shows these as a guide. */
    public function suggestedScores(): array
    {
        return Scoring::fromSpecs($this);
    }

    public function levelKeys(): array
    {
        return array_values(array_intersect(array_keys(Club::LEVELS), $this->levels ?? []));
    }

    public function weightBand(): ?string
    {
        if (! $this->weight_g) {
            return null;
        }

        return collect(self::WEIGHTS)->search(fn (array $band) => $this->weight_g >= $band[1] && $this->weight_g <= $band[2]) ?: null;
    }

    /**
     * Where to buy, best first: cheapest, and on a tie the brand's own store, then in stock.
     *
     * @return Collection<int, PaddlePrice>
     */
    public function rankedPrices(): Collection
    {
        return $this->prices->sortBy(fn (PaddlePrice $price) => [
            $price->in_stock ? 0 : 1,
            $price->price_cents,
            $price->shop?->brand_id && $price->shop->brand_id === $this->brand_id ? 0 : 1,
            $price->shop?->name,
        ])->values();
    }

    public function bestPrice(): ?PaddlePrice
    {
        return $this->rankedPrices()->first();
    }

    /** The cheapest price, or the RRP when no shop is listed. */
    public function fromCents(): ?int
    {
        return $this->bestPrice()?->price_cents ?? $this->rrp_cents;
    }

    /** "222 g · 16 mm core · Raw carbon · Hybrid" */
    public function specLine(bool $long = true): string
    {
        return collect([
            $this->weight_g ? "{$this->weight_g} g" : null,
            $this->core_mm ? self::number($this->core_mm).' mm'.($long ? ' core' : '') : null,
            $long && $this->face ? self::FACES[$this->face] : null,
            $this->shape ? self::SHAPES[$this->shape][0] : null,
        ])->filter()->implode(' · ');
    }

    /** "16.5" or "16" for whole numbers; specs read better without trailing zeros. */
    public static function number(?float $value): ?string
    {
        return $value === null ? null : rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');
    }

    /** Scores show halves: 6.5, 7. */
    public static function score(?float $value): string
    {
        return $value === null ? '–' : self::number($value);
    }

    public static function dollars(?int $cents): ?string
    {
        return $cents === null ? null : '$'.number_format($cents / 100, 2);
    }

    private static function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'paddle';
        $slug = $base;
        for ($i = 2; static::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
