<?php

namespace App\Support;

use App\Models\Club;
use App\Models\Locality;
use App\Models\Venue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Australia, state, city, council or suburb. Each has a page at /play/{state}/{city}/{council}/{suburb}/. */
final class Area
{
    public const LEVELS = ['state', 'city', 'council', 'suburb'];

    private function __construct(
        public readonly ?string $state = null,
        public readonly ?string $city = null,
        public readonly ?string $council = null,
        public readonly ?string $suburb = null,
    ) {}

    public static function australia(): self
    {
        return new self;
    }

    public static function make(?string $state, ?string $city = null, ?string $council = null, ?string $suburb = null): self
    {
        return new self($state, $state ? $city : null, $state && $city ? $council : null, $state && $city && $council ? $suburb : null);
    }

    /** Null when a segment matches no known place name. */
    public static function fromSlugs(string $state, ?string $city = null, ?string $council = null, ?string $suburb = null): ?self
    {
        $state = strtoupper($state);
        if (! in_array($state, Venue::STATES)) {
            return null;
        }
        if ($city === null) {
            return new self($state);
        }

        // A few queries per level on every location page, so cache until the directory changes.
        $key = 'area-slugs:'.Venue::directoryVersion().':'.implode('/', [$state, $city, $council, $suburb]);
        if ($names = Cache::get($key)) {
            return self::make(...$names);
        }

        $area = static::matchSlugs($state, $city, $council, $suburb);
        if ($area) {
            Cache::put($key, $area->values(), now()->addDay());
        }

        return $area;
    }

    private static function matchSlugs(string $state, ?string $city, ?string $council, ?string $suburb): ?self
    {
        $area = new self($state);
        foreach (['city' => $city, 'council' => $council, 'suburb' => $suburb] as $level => $slug) {
            if ($slug === null) {
                break;
            }
            $name = $area->childNames($level)->first(fn (string $name) => Str::slug($name) === $slug);
            if ($name === null) {
                return null;
            }
            $area = $area->with($level, $name);
        }

        return $area;
    }

    /** The deepest level set. */
    public function level(): string
    {
        return collect(array_reverse(self::LEVELS))->first(fn (string $level) => $this->{$level} !== null) ?? 'australia';
    }

    public function childLevel(): ?string
    {
        return [
            'australia' => 'state',
            'state' => 'city',
            'city' => 'council',
            'council' => 'suburb',
        ][$this->level()] ?? null;
    }

    public function name(): string
    {
        return match ($this->level()) {
            'australia' => 'Australia',
            'state' => Venue::STATE_NAMES[$this->state],
            default => $this->{$this->level()},
        };
    }

    public function with(string $level, string $name): self
    {
        $values = $this->values();
        $values[$level] = $name;
        // Changing a level clears the levels below it.
        foreach (array_slice(self::LEVELS, array_search($level, self::LEVELS) + 1) as $below) {
            $values[$below] = null;
        }

        return self::make(...$values);
    }

    public function parent(): ?self
    {
        $level = $this->level();
        if ($level === 'australia') {
            return null;
        }

        $values = $this->values();
        $values[$level] = null;

        return self::make(...$values);
    }

    /** @return list<self> Australia first, this area last. */
    public function trail(): array
    {
        $trail = [$this];
        for ($area = $this->parent(); $area; $area = $area->parent()) {
            array_unshift($trail, $area);
        }

        return $trail;
    }

    /** @return array{state: ?string, city: ?string, council: ?string, suburb: ?string} */
    public function values(): array
    {
        return ['state' => $this->state, 'city' => $this->city, 'council' => $this->council, 'suburb' => $this->suburb];
    }

    public function query(): array
    {
        return array_filter($this->values());
    }

    public function url(array $query = []): string
    {
        if ($this->level() === 'australia') {
            return route('play', $query);
        }

        return route('play.area', [...array_map(fn (?string $value) => $value === null ? null : Str::slug($value), $this->values()), ...$query]);
    }

    public function scope(Builder $query): Builder
    {
        $table = $query->getModel()->getTable();
        foreach ($this->query() as $column => $value) {
            $query->whereRaw("lower({$table}.{$column}) = ?", [mb_strtolower($value)]);
        }

        return $query;
    }

    /** Includes the suburb lookup so a place has a page before anything is listed there. */
    public function childNames(string $level): Collection
    {
        $names = collect([Venue::class, Club::class, Locality::class])
            ->flatMap(fn (string $model) => $this->scope($model::query())->whereNotNull($level)->distinct()->pluck($level));

        return $names->filter()->unique(fn (string $name) => Str::slug($name))->values();
    }

    /**
     * Falls back to venue coordinates when the suburb lookup has none.
     *
     * @return array{lat: float, lng: float}|null
     */
    public function centre(): ?array
    {
        if ($this->level() === 'australia') {
            return null;
        }

        foreach ([Locality::class, Venue::class] as $model) {
            $point = $this->scope($model::query())->whereNotNull('latitude')->whereNotNull('longitude')
                ->selectRaw('avg(latitude) as lat, avg(longitude) as lng')->toBase()->first();
            if ($point?->lat !== null) {
                return ['lat' => round((float) $point->lat, 4), 'lng' => round((float) $point->lng, 4)];
            }
        }

        return null;
    }
}
