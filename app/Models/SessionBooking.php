<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A player's place at one date of a club session, or their place in its waitlist. */
class SessionBooking extends Model
{
    use HasUuids;

    public const STATUSES = ['booked' => 'Booked', 'waitlist' => 'Waitlist', 'cancelled' => 'Cancelled'];

    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return [
            'date' => 'immutable_date',
            'queued_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(ClubSession::class, 'club_session_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Booked or waiting: everyone still coming or hoping to. */
    public function scopeCurrent(Builder $query): void
    {
        $query->whereIn('status', ['booked', 'waitlist']);
    }

    public function scopeOn(Builder $query, ClubSession $session, string $date): void
    {
        $query->where('club_session_id', $session->id)->whereDate('date', $date);
    }

    public function isBooked(): bool
    {
        return $this->status === 'booked';
    }

    public function isWaiting(): bool
    {
        return $this->status === 'waitlist';
    }

    /** 1 for the first person waiting. */
    public function waitlistPosition(): ?int
    {
        if (! $this->isWaiting()) {
            return null;
        }

        return self::query()->on($this->session, $this->date->toDateString())->where('status', 'waitlist')
            ->where(fn (Builder $query) => $query->where('queued_at', '<', $this->queued_at)
                ->orWhere(fn (Builder $query) => $query->where('queued_at', $this->queued_at)->where('id', '<', $this->id)))
            ->count() + 1;
    }
}
