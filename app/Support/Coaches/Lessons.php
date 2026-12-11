<?php

namespace App\Support\Coaches;

use App\Models\Coach;
use App\Models\CoachBooking;
use App\Models\User;
use App\Notifications\LessonBooked;
use App\Notifications\LessonCancelled;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * A coach's lesson calendar. The free slots are the coach's weekly times cut into lessons
 * (lesson_minutes long), less the lessons already booked and anything starting too soon.
 * Booking locks the coach row first, so two players can't take the same slot.
 */
class Lessons
{
    /**
     * Every day in the booking window that still has a free slot.
     *
     * @return array<string, list<array{start: int, end: int, venue_id: ?string}>> date => slots
     */
    public function calendar(Coach $coach, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now($coach->timezone());
        $today = $now->setTimezone($coach->timezone())->startOfDay();
        $coach->loadMissing('availabilities');
        if ($coach->availabilities->isEmpty()) {
            return [];
        }

        $booked = $coach->bookings()->booked()
            ->whereDate('date', '>=', $today->toDateString())
            ->whereDate('date', '<=', $today->addDays(Coach::BOOKING_DAYS)->toDateString())
            ->get(['date', 'starts_at', 'ends_at'])
            ->groupBy(fn (CoachBooking $booking) => $booking->date->toDateString());

        $days = [];
        for ($i = 0; $i <= Coach::BOOKING_DAYS; $i++) {
            $day = $today->addDays($i);
            $slots = $this->free($coach, $day, $booked->get($day->toDateString(), collect()), $now);
            if ($slots) {
                $days[$day->toDateString()] = $slots;
            }
        }

        return $days;
    }

    /** @return list<array{start: int, end: int, venue_id: ?string}> the free slots on one day */
    public function slots(Coach $coach, CarbonImmutable $day, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now($coach->timezone());
        if ($day->toDateString() > $now->setTimezone($coach->timezone())->addDays(Coach::BOOKING_DAYS)->toDateString()) {
            return [];
        }

        $booked = $coach->bookings()->booked()->whereDate('date', $day->toDateString())->get(['starts_at', 'ends_at']);

        return $this->free($coach->loadMissing('availabilities'), $day, $booked, $now);
    }

    /**
     * Books the slot starting at $start (minutes after midnight) on $day, if it's still free.
     *
     * @param  array{lesson: string, players: int, message: ?string}  $details
     *
     * @throws ValidationException when the slot is gone
     */
    public function book(Coach $coach, CarbonImmutable $day, int $start, User $player, array $details): CoachBooking
    {
        $booking = DB::transaction(function () use ($coach, $day, $start, $player, $details) {
            Coach::query()->whereKey($coach->id)->lockForUpdate()->first();

            $slot = collect($this->slots($coach, $day))->firstWhere('start', $start);
            if (! $slot) {
                throw ValidationException::withMessages(['time' => 'Sorry, that time has just been taken. Please pick another.']);
            }

            return CoachBooking::create([
                'coach_id' => $coach->id,
                'user_id' => $player->id,
                'date' => $day->toDateString(),
                'starts_at' => CoachBooking::time($slot['start']),
                'ends_at' => CoachBooking::time($slot['end']),
                'venue_id' => $slot['venue_id'],
                'lesson' => $details['lesson'],
                'players' => $details['lesson'] === 'group' ? $details['players'] : 1,
                'message' => $details['message'] ?: null,
                'status' => 'booked',
            ]);
        });

        $booking->setRelation('coach', $coach)->setRelation('user', $player);
        $this->tellCoach($booking, new LessonBooked($booking));

        return $booking;
    }

    /** Frees the slot. $by is player, coach or staff: whoever didn't cancel hears about it. */
    public function cancel(CoachBooking $booking, string $by): void
    {
        if (! $booking->isBooked()) {
            return;
        }

        $booking->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => $by]);

        $notice = new LessonCancelled($booking, $by);
        if ($by !== 'player') {
            rescue(fn () => $booking->user?->notify($notice));
        }
        if ($by !== 'coach') {
            $this->tellCoach($booking, $notice);
        }
    }

    /** The coach's email: their account's, else the one from the coaches sheet. */
    public static function coachEmail(Coach $coach): ?string
    {
        return $coach->user?->email ?: ($coach->email ?: null);
    }

    private function tellCoach(CoachBooking $booking, object $notice): void
    {
        $email = static::coachEmail($booking->coach);
        if ($email) {
            rescue(fn () => Notification::route('mail', $email)->notify($notice));
        }
    }

    /** @return list<array{start: int, end: int, venue_id: ?string}> */
    private function free(Coach $coach, CarbonImmutable $day, Collection $booked, CarbonImmutable $now): array
    {
        $length = max(15, $coach->lesson_minutes ?: 60);
        $earliest = $now->addMinutes(Coach::NOTICE_MINUTES);
        $taken = $booked->map(fn (CoachBooking $booking) => [$booking->startMinute(), $booking->endMinute()]);

        $slots = [];
        foreach ($coach->availabilities->where('weekday', $day->dayOfWeek) as $time) {
            for ($start = $time->startMinute(); $start + $length <= $time->endMinute(); $start += $length) {
                $end = $start + $length;
                $startsAt = CarbonImmutable::parse($day->toDateString().' '.CoachBooking::time($start), $coach->timezone());
                $clashes = $taken->contains(fn (array $lesson) => $start < $lesson[1] && $end > $lesson[0]);

                if ($startsAt->gte($earliest) && ! $clashes) {
                    $slots[$start] = ['start' => $start, 'end' => $end, 'venue_id' => $time->venue_id];
                }
            }
        }
        ksort($slots);

        return array_values($slots);
    }
}
