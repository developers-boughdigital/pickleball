<?php

namespace App\Http\Controllers;

use App\Models\ClubSession;
use App\Models\SessionBooking;
use App\Support\Sessions\Bookings;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Players book a place at a session date here, instead of on the club's own website. */
class SessionBookingController extends Controller
{
    public function show(Request $request, ClubSession $session, string $date, Bookings $bookings): View
    {
        $day = $this->date($session, $date);
        $mine = $request->user()
            ? SessionBooking::query()->on($session, $day->toDateString())->where('user_id', $request->user()->id)->current()->first()
            : null;
        $now = CarbonImmutable::now($session->timezone());

        return view('sessions.show', [
            'session' => $session,
            'date' => $day,
            'started' => $session->startsAt($day)->lte($now),
            'taken' => $bookings->taken($session, $day->toDateString()),
            'waiting' => SessionBooking::query()->on($session, $day->toDateString())->where('status', 'waitlist')->count(),
            'mine' => $mine,
            'otherDates' => $session->nextDates(7, $now)->reject(fn (CarbonImmutable $other) => $other->isSameDay($day))->take(6)->values(),
        ]);
    }

    /** Guests come here from "Sign in to book": the auth middleware sends them to log in, then back. */
    public function signIn(ClubSession $session, string $date): RedirectResponse
    {
        return redirect()->route('sessions.show', [$session, $date]);
    }

    public function book(Request $request, ClubSession $session, string $date, Bookings $bookings): RedirectResponse
    {
        $day = $this->date($session, $date);
        $back = redirect()->route('sessions.show', [$session, $day->toDateString()]);

        if ($session->startsAt($day)->lte(CarbonImmutable::now($session->timezone()))) {
            return $back->withErrors(['booking' => 'This session has already started, so it can’t be booked.']);
        }

        if ($session->members_only) {
            $request->validate(['member' => ['accepted']], ['member.accepted' => 'This session is for members of '.$session->club->name.'. Tick the box to say you’re a member.']);
        }

        $booking = $bookings->book($session, $day->toDateString(), $request->user());
        $when = $day->format('l j F').' at '.ClubSession::clock($session->startMinute());

        return $back->with('status', $booking->isBooked()
            ? "You’re booked for {$when}."
            : "The session is full, so you’re on the waitlist (number {$booking->waitlistPosition()}). If a place frees up it’s yours, and it shows on your account page.");
    }

    /** Works even if the session has since been paused or unpublished: a player can always let a place go. */
    public function cancel(Request $request, ClubSession $session, string $date, Bookings $bookings): RedirectResponse
    {
        $booking = SessionBooking::query()->on($session, $date)->where('user_id', $request->user()->id)->current()->firstOrFail();
        $wasBooked = $booking->isBooked();

        $bookings->cancel($booking);

        return back()->with('status', $wasBooked ? 'Your booking is cancelled. Thanks for freeing the place.' : 'You’ve left the waitlist.');
    }

    /** Only real dates of a session players can see, from today to the booking window. */
    private function date(ClubSession $session, string $date): CarbonImmutable
    {
        $session->loadMissing(['club', 'venue']);
        abort_unless(ClubSession::query()->bookable()->whereKey($session->id)->exists(), 404);

        $day = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', $date, $session->timezone()), null, report: false);
        $today = CarbonImmutable::now($session->timezone())->startOfDay();
        abort_unless($day && $day->toDateString() === $date && $session->runsOn($day)
            && $day->gte($today) && $day->lte($today->addDays(ClubSession::BOOKING_DAYS)), 404);

        return $day;
    }
}
