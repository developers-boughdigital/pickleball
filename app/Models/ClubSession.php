<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * One of a club's regular weekly sessions at a venue. The venue page turns these
 * into dated sessions for the next two weeks (occurrences()).
 */
class ClubSession extends Model
{
    use HasUuids;

    public const WEEKDAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    public const SETTINGS = ['indoor' => 'Indoor courts', 'outdoor' => 'Outdoor courts'];

    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return [
            'weekday' => 'integer',
            'levels' => 'array',
            'dupr_min' => 'float',
            'dupr_max' => 'float',
            'casual_cents' => 'integer',
            'member_cents' => 'integer',
            'capacity' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** Minutes after midnight, for sorting and the week chart. */
    public function startMinute(): int
    {
        return self::minutes($this->starts_at);
    }

    public function endMinute(): int
    {
        return self::minutes($this->ends_at);
    }

    /** "10am to 12pm" */
    public function timeRange(): string
    {
        return self::clock($this->startMinute()).' to '.self::clock($this->endMinute());
    }

    /** "10am", "7:30pm" */
    public static function clock(int $minutes): string
    {
        $hour = intdiv($minutes, 60) % 24;
        $minute = $minutes % 60;

        return ($hour % 12 ?: 12).($minute ? ':'.str_pad((string) $minute, 2, '0', STR_PAD_LEFT) : '').($hour < 12 ? 'am' : 'pm');
    }

    /** The level keys it suits, in order; every level when none are picked. */
    public function levelKeys(): array
    {
        $picked = array_values(array_intersect(array_keys(Club::LEVELS), $this->levels ?? []));

        return $picked ?: array_keys(Club::LEVELS);
    }

    public function suitsAll(): bool
    {
        return count($this->levelKeys()) === count(Club::LEVELS);
    }

    /** "All levels", "Intermediate and Advanced", "Beginner to Advanced" */
    public function levelLabel(): string
    {
        $keys = $this->levelKeys();
        $names = array_map(fn (string $key) => Club::LEVELS[$key], $keys);

        return match (true) {
            $this->suitsAll() => 'All levels',
            count($names) <= 2 => implode(' and ', $names),
            default => $names[0].' to '.end($names),
        };
    }

    /** "$13", or "$12.50" with cents. */
    public static function dollars(?int $cents): ?string
    {
        return $cents === null ? null : '$'.($cents % 100 ? number_format($cents / 100, 2) : intdiv($cents, 100));
    }

    /**
     * The dated sessions from today for $days days, in time order, in the venue's
     * time zone. Today's that have ended are kept, marked past, for the week chart.
     *
     * @param  Collection<int, self>  $sessions
     * @return Collection<int, object{session: self, date: CarbonImmutable, day: int, past: bool}>
     */
    public static function occurrences(Collection $sessions, CarbonImmutable $now, int $days = 14): Collection
    {
        $today = $now->startOfDay();
        $minute = $now->hour * 60 + $now->minute;

        return collect(range(0, $days - 1))
            ->flatMap(fn (int $day) => $sessions
                ->where('weekday', $today->addDays($day)->isoWeekday())
                ->map(fn (self $session) => (object) [
                    'session' => $session,
                    'date' => $today->addDays($day),
                    'day' => $day,
                    'past' => $day === 0 && $session->endMinute() <= $minute,
                ]))
            ->sortBy(fn (object $row) => $row->day * 1440 + $row->session->startMinute())
            ->values();
    }

    private static function minutes(?string $time): int
    {
        [$hour, $minute] = array_map('intval', explode(':', (string) $time) + [0, 0]);

        return $hour * 60 + $minute;
    }
}
