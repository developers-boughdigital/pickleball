<?php

namespace App\Support\Sessions;

use App\Models\ClubSession;
use App\Models\SessionBooking;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Booking places at a session date. Each change locks the session row first, so two
 * players can't both take the last place.
 */
class Bookings
{
    /** A place if there is one, else a place in the waitlist. Booking twice changes nothing. */
    public function book(ClubSession $session, string $date, User $player): SessionBooking
    {
        return DB::transaction(function () use ($session, $date, $player) {
            $this->lock($session);

            $booking = SessionBooking::query()->on($session, $date)->where('user_id', $player->id)->first()
                ?? new SessionBooking(['club_session_id' => $session->id, 'user_id' => $player->id, 'date' => $date]);

            if ($booking->exists && $booking->status !== 'cancelled') {
                return $booking;
            }

            $full = $session->capacity !== null && $this->taken($session, $date) >= $session->capacity;
            $booking->fill([
                'status' => $full ? 'waitlist' : 'booked',
                'queued_at' => now(),
                'cancelled_at' => null,
            ])->save();

            return $booking;
        });
    }

    /** Frees the place, and gives it to the first person waiting. */
    public function cancel(SessionBooking $booking): void
    {
        DB::transaction(function () use ($booking) {
            $this->lock($booking->session);
            $booking->refresh();

            if ($booking->status === 'cancelled') {
                return;
            }

            $booking->update(['status' => 'cancelled', 'cancelled_at' => now()]);
            $this->fill($booking->session, $booking->date->toDateString());
        });
    }

    /**
     * Moves people up from the waitlist while there are places: after a cancellation, or
     * when the session gets more places.
     *
     * @return int how many moved up
     */
    public function fill(ClubSession $session, string $date): int
    {
        return DB::transaction(function () use ($session, $date) {
            $this->lock($session);
            $free = $session->capacity === null ? PHP_INT_MAX : $session->capacity - $this->taken($session, $date);
            if ($free <= 0) {
                return 0;
            }

            $next = SessionBooking::query()->on($session, $date)->where('status', 'waitlist')
                ->orderBy('queued_at')->orderBy('id')->limit(min($free, 500))->get();
            $next->each(fn (SessionBooking $booking) => $booking->update(['status' => 'booked']));

            return $next->count();
        });
    }

    /** Fills every upcoming date that has a waitlist: used when an admin adds places. */
    public function fillUpcoming(ClubSession $session): void
    {
        SessionBooking::query()->where('club_session_id', $session->id)->where('status', 'waitlist')
            ->whereDate('date', '>=', now($session->timezone())->toDateString())
            ->distinct()->pluck('date')
            ->each(fn ($date) => $this->fill($session, substr((string) $date, 0, 10)));
    }

    public function taken(ClubSession $session, string $date): int
    {
        return SessionBooking::query()->on($session, $date)->where('status', 'booked')->count();
    }

    private function lock(ClubSession $session): void
    {
        ClubSession::query()->whereKey($session->id)->lockForUpdate()->first();
    }
}
