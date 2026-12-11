<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A lesson a player booked with a coach, in one of the coach's free slots. */
class CoachBooking extends Model
{
    use HasUuids;

    public const STATUSES = ['booked' => 'Booked', 'cancelled' => 'Cancelled'];

    public const LESSONS = ['private' => 'Private lesson', 'group' => 'Small group'];

    /** The most players one group lesson takes. */
    public const MAX_PLAYERS = 6;

    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return [
            'date' => 'immutable_date',
            'players' => 'integer',
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    public function coach(): BelongsTo
    {
        return $this->belongsTo(Coach::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class);
    }

    public function scopeBooked(Builder $query): void
    {
        $query->where('status', 'booked');
    }

    /** Booked lessons from today on, soonest first. */
    public function scopeUpcoming(Builder $query, string $today): void
    {
        $query->booked()->whereDate('date', '>=', $today)->orderBy('date')->orderBy('starts_at');
    }

    public function isBooked(): bool
    {
        return $this->status === 'booked';
    }

    public function startMinute(): int
    {
        return self::minutes($this->starts_at);
    }

    public function endMinute(): int
    {
        return self::minutes($this->ends_at);
    }

    public function startsAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->date->toDateString().' '.substr((string) $this->starts_at, 0, 5), $this->coach->timezone());
    }

    /** "Saturday 14 March, 9am to 10am" */
    public function when(): string
    {
        return $this->date->format('l j F').', '.ClubSession::clock($this->startMinute()).' to '.ClubSession::clock($this->endMinute());
    }

    /** "Private lesson" or "Small group, 3 players" */
    public function lessonLabel(): string
    {
        return (self::LESSONS[$this->lesson] ?? $this->lesson).($this->lesson === 'group' ? ", {$this->players} players" : '');
    }

    /** "09:30:00" or "09:30" => 570 */
    public static function minutes(?string $time): int
    {
        [$hour, $minute] = array_map('intval', explode(':', (string) $time) + [0, 0]);

        return $hour * 60 + $minute;
    }

    /** 570 => "09:30" */
    public static function time(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }
}
