<?php

namespace App\Http\Controllers;

use App\Models\SessionBooking;
use App\Models\Venue;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** A signed-in player's page: their session bookings and lessons, the listings they run and the claims they've made. */
class AccountController extends Controller
{
    public function show(Request $request): View
    {
        $user = $request->user();

        return view('account.show', [
            'user' => $user,
            // Places booked or waited for, from today on, soonest first.
            'bookings' => $user->sessionBookings()->current()
                ->whereDate('date', '>=', now(Venue::timezoneFor('WA'))->toDateString())
                ->with(['session.club:id,slug,name', 'session.venue:id,slug,name,suburb,state'])
                ->orderBy('date')->get()
                ->filter(fn (SessionBooking $booking) => $booking->session)
                ->sortBy(fn (SessionBooking $booking) => $booking->date->toDateString().' '.$booking->session->starts_at)
                ->values(),
            // Lessons booked with coaches, from today on (the earliest timezone, so none drop off early).
            'lessons' => $user->coachBookings()->upcoming(now(Venue::timezoneFor('WA'))->toDateString())
                ->with(['coach:id,slug,first_name,last_name,state', 'venue:id,slug,name'])->get()
                ->filter(fn ($booking) => $booking->coach),
            'roles' => $user->listingRoles()->with('listing')->latest()->get()->filter(fn ($role) => $role->listing),
            'claims' => $user->listingClaims()->with('claimable')->latest()->get()->filter(fn ($claim) => $claim->claimable),
        ]);
    }
}
