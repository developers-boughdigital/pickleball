<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/** A club's regular session at a venue: weekly, fortnightly or monthly, perhaps only for a season. */
class ClubSession extends Model
{
    use HasUuids;

    public const WEEKDAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    public const SETTINGS = ['indoor' => 'Indoor courts', 'outdoor' => 'Outdoor courts'];

    public const FREQUENCIES = ['weekly' => 'Every week', 'fortnightly' => 'Every second week', 'monthly' => 'Once a month'];

    /** Which week of the month a monthly session falls in. */
    public const WEEKS_OF_MONTH = [1 => '1st', 2 => '2nd', 3 => '3rd', 4 => '4th', 5 => 'Last'];

    /** How far ahead players can book. */
    public const BOOKING_DAYS = 60;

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
            'members_only' => 'boolean',
            'week_of_month' => 'integer',
            'valid_from' => 'immutable_date',
            'valid_to' => 'immutable_date',
            'checked_on' => 'immutable_date',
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

    public function bookings(): HasMany
    {
        return $this->hasMany(SessionBooking::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** Running, and its club and venue are on the public site. */
    public function scopeBookable(Builder $query): void
    {
        $query->active()
            ->whereHas('club', fn (Builder $query) => $query->visible())
            ->whereHas('venue', fn (Builder $query) => $query->visible());
    }

    /**
     * Whether the session is on that date: the right weekday, inside its season, and in
     * the right week for a fortnightly or monthly session.
     */
    public function runsOn(CarbonInterface $date): bool
    {
        $day = $date->toDateString();

        if ($date->isoWeekday() !== $this->weekday
            || ($this->valid_from && $day < $this->valid_from->toDateString())
            || ($this->valid_to && $day > $this->valid_to->toDateString())) {
            return false;
        }

        return match ($this->frequency) {
            // Fortnights count from the season's first day, else from when the session was added.
            'fortnightly' => $this->weeksSince($this->valid_from ?? $this->created_at ?? $date, $date) % 2 === 0,
            // The last week: a week later is already next month.
            'monthly' => ($this->week_of_month ?? 1) === 5
                ? CarbonImmutable::parse($day)->addWeek()->month !== $date->month
                : intdiv($date->day - 1, 7) + 1 === ($this->week_of_month ?? 1),
            default => true,
        };
    }

    /** "Every week", "Every second Tuesday", "1st Saturday of the month" */
    public function frequencyLabel(): string
    {
        $day = self::WEEKDAYS[$this->weekday] ?? '';

        return match ($this->frequency) {
            'fortnightly' => "Every second {$day}",
            'monthly' => (self::WEEKS_OF_MONTH[$this->week_of_month ?? 1] ?? '1st')." {$day} of the month",
            default => 'Every week',
        };
    }

    /** "15 Sep to 14 Dec 2026", "From 15 Sep 2026", or null when it runs all year. */
    public function seasonLabel(): ?string
    {
        return match (true) {
            $this->valid_from && $this->valid_to => $this->valid_from->format($this->valid_from->year === $this->valid_to->year ? 'j M' : 'j M Y').' to '.$this->valid_to->format('j M Y'),
            (bool) $this->valid_from => 'From '.$this->valid_from->format('j M Y'),
            (bool) $this->valid_to => 'Until '.$this->valid_to->format('j M Y'),
            default => null,
        };
    }

    /** The casual price, else the club's casual fee. */
    public function price(): ?int
    {
        return $this->casual_cents ?? $this->club?->casual_fee_cents;
    }

    /** Sessions run on the venue's clock. */
    public function timezone(): string
    {
        return $this->venue?->timezone() ?? Venue::timezoneFor('NSW');
    }

    public function startsAt(CarbonInterface|string $date): CarbonImmutable
    {
        $day = $date instanceof CarbonInterface ? $date->toDateString() : $date;

        return CarbonImmutable::parse($day.' '.substr((string) $this->starts_at, 0, 5), $this->timezone());
    }

    /**
     * The next dates it runs, from today (venue time) up to the booking window.
     *
     * @return Collection<int, CarbonImmutable>
     */
    public function nextDates(int $count = 6, ?CarbonImmutable $now = null): Collection
    {
        $today = ($now ?? CarbonImmutable::now($this->timezone()))->startOfDay();

        return collect(range(0, self::BOOKING_DAYS))
            ->map(fn (int $day) => $today->addDays($day))
            ->filter(fn (CarbonImmutable $date) => $this->runsOn($date))
            ->take($count)
            ->values();
    }

    /** The page where players book that date. */
    public function bookingUrl(CarbonInterface $date): string
    {
        return route('sessions.show', [$this, $date->toDateString()]);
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

    /** No levels picked means it suits every level. */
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
     * Today's sessions that have already ended are kept but marked past, for the week chart.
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
                ->filter(fn (self $session) => $session->runsOn($today->addDays($day)))
                ->map(fn (self $session) => (object) [
                    'session' => $session,
                    'date' => $today->addDays($day),
                    'day' => $day,
                    'past' => $day === 0 && $session->endMinute() <= $minute,
                ]))
            ->sortBy(fn (object $row) => $row->day * 1440 + $row->session->startMinute())
            ->values();
    }

    /** Whole weeks between the Mondays of the two dates. */
    private function weeksSince(CarbonInterface $from, CarbonInterface $to): int
    {
        $monday = fn (CarbonInterface $date) => CarbonImmutable::parse($date->toDateString(), 'UTC')->startOfWeek(CarbonInterface::MONDAY);

        return intdiv((int) abs(round($monday($from)->diffInDays($monday($to)))), 7);
    }

    private static function minutes(?string $time): int
    {
        [$hour, $minute] = array_map('intval', explode(':', (string) $time) + [0, 0]);

        return $hour * 60 + $minute;
    }
}
