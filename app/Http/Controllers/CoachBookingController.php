<?php

namespace App\Http\Controllers;

use App\Models\Coach;
use App\Models\CoachBooking;
use App\Support\Coaches\Lessons;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Players book a lesson in a coach's calendar, on the coach's profile, and cancel it there or on their account page. */
class CoachBookingController extends Controller
{
    /** Guests come here from "Sign in to book": the auth middleware sends them to log in, then back to the time they picked. */
    public function signIn(Request $request, Coach $coach): RedirectResponse
    {
        return redirect()->to(route('explore.coach', [$coach, ...array_filter($request->only('date', 'time'))]).'#book');
    }

    public function book(Request $request, Coach $coach, Lessons $lessons): RedirectResponse
    {
        abort_unless($coach->status === 'published', 404);
        $back = fn (array $query = []) => redirect()->to(route('explore.coach', [$coach, ...$query]).'#book');

        if ($coach->user_id && $coach->user_id === $request->user()->id) {
            return $back()->withErrors(['time' => 'This is your own calendar, so you can’t book a lesson in it.']);
        }

        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'lesson' => ['required', Rule::in(array_keys(self::lessonsOffered($coach)))],
            'players' => ['nullable', 'integer', 'min:1', 'max:'.CoachBooking::MAX_PLAYERS],
            'message' => ['nullable', 'string', 'max:1000'],
        ], [
            'date.required' => 'Pick a day in the calendar.',
            'time.required' => 'Pick a time.',
        ], ['lesson' => 'Lesson type', 'message' => 'Note for the coach']);

        $day = CarbonImmutable::createFromFormat('!Y-m-d', $data['date'], $coach->timezone());
        $booking = $lessons->book($coach, $day, CoachBooking::minutes($data['time']), $request->user(), [
            'lesson' => $data['lesson'],
            'players' => (int) ($data['players'] ?? 1),
            'message' => $data['message'] ?? null,
        ]);

        return $back()->with('status', "You’re booked with {$coach->first_name}: {$booking->when()}. It’s on your account page too.");
    }

    /** The player, or the coach whose lesson it is, can cancel it. */
    public function cancel(Request $request, CoachBooking $booking, Lessons $lessons): RedirectResponse
    {
        $user = $request->user();
        $by = match (true) {
            $booking->user_id === $user->id => 'player',
            $booking->coach?->user_id !== null && $booking->coach->user_id === $user->id => 'coach',
            default => abort(403),
        };

        if ($booking->isBooked() && $booking->startsAt()->isPast()) {
            return back()->withErrors(['booking' => 'This lesson has already started, so it can’t be cancelled here.']);
        }

        $lessons->cancel($booking, $by);

        return back()->with('status', $by === 'player'
            ? 'Your lesson is cancelled. We’ve let the coach know.'
            : 'The lesson is cancelled. We’ve let the player know.');
    }

    /** @return array<string, string> lesson => label: private always, small groups if the coach runs them. */
    public static function lessonsOffered(Coach $coach): array
    {
        $groups = ($coach->group_rate_cents ?? 0) > 0 || array_intersect(['semi', 'clinic'], $coach->lessonKinds()) !== [];

        return $groups ? CoachBooking::LESSONS : array_intersect_key(CoachBooking::LESSONS, ['private' => 1]);
    }
}
