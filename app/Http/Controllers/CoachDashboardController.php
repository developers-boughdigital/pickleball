<?php

namespace App\Http\Controllers;

use App\Http\Requests\Admin\CoachRequest;
use App\Models\ActivityLog;
use App\Models\Coach;
use App\Support\Coaches\Availability;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/** A coach's own page: where their profile is up to, and their details, photo and listing to change. */
class CoachDashboardController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        $coach = $request->user()->coach;
        if (! $coach) {
            return redirect()->route('coaches.join');
        }

        return view('coaches.dashboard', [
            'coach' => $coach->load(['venues:id,name,suburb,state', 'availabilities']),
            'bookings' => $coach->bookings()->upcoming(CarbonImmutable::now($coach->timezone())->toDateString())
                ->with(['user:id,name,email', 'venue:id,name'])->get(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $coach = $this->coach($request);
        $data = Validator::make(CoachRequest::prepare($request->all()), CoachRequest::profileFields(), [], CoachRequest::labels())->validate();

        $coach->fill($data);
        // A new or changed check number has to be sighted again before juniors show.
        if ($coach->isDirty(['wwcc_number', 'wwcc_expiry'])) {
            $coach->wwcc_sighted = null;
        }
        $changes = ActivityLog::diff($coach, [...array_keys(CoachRequest::profileFields()), 'wwcc_sighted']);
        if (! $changes) {
            return back()->with('status', 'Nothing to change.');
        }

        $coach->save();
        ActivityLog::record('coach.self_updated', "{$coach->name()} updated their coach profile", $coach, $coach->name(), $changes);

        return back()->with('status', $coach->status === 'published' ? 'Saved. Your changes are live.' : 'Saved.');
    }

    /** Their photo, cropped in the browser and saved wherever Image storage says, as for venues and clubs. */
    public function photo(Request $request): JsonResponse|RedirectResponse
    {
        return ListingPhotoController::save($request, $this->coach($request), 'coach');
    }

    public function removePhoto(Request $request): JsonResponse|RedirectResponse
    {
        return ListingPhotoController::forget($request, $this->coach($request), 'coach');
    }

    /** The weekly times they teach, which players book lessons in. */
    public function availability(Request $request): RedirectResponse
    {
        $coach = $this->coach($request);
        $data = Availability::validate($request, $coach);
        $before = Availability::summary($coach);

        Availability::save($coach, $data);
        ActivityLog::record('coach.self_updated', "{$coach->name()} changed their lesson times", $coach, $coach->name(), [
            'lesson times' => ['from' => $before, 'to' => Availability::summary($coach)],
        ]);

        return redirect()->to(route('coach.dashboard').'#lesson-times')->with('status', 'Lesson times saved. Players can book them on your profile.');
    }

    /** Take the profile off the site (a no to being listed), or ask for it to be listed again. */
    public function listing(Request $request): RedirectResponse
    {
        $coach = $this->coach($request);
        $listed = $request->validate(['listed' => ['required', 'boolean']])['listed'];

        if ($listed) {
            $coach->forceFill(['consent' => 'yes', 'consent_at' => today(), 'status' => $coach->status === 'published' ? 'published' : 'pending'])->save();
            ActivityLog::record('coach.relisted', "{$coach->name()} asked to be listed again", $coach, $coach->name());

            return back()->with('status', 'Thanks. We’ll look at your profile and put it back up.');
        }

        $coach->forceFill(['consent' => 'no', 'consent_at' => today(), 'status' => 'hidden'])->save();
        ActivityLog::record('coach.unlisted', "{$coach->name()} took their profile off the site", $coach, $coach->name());

        return back()->with('status', 'Your profile is off the site. Your details stay here in case you want to come back.');
    }

    private function coach(Request $request): Coach
    {
        return $request->user()->coach ?? abort(404, 'You don’t have a coach profile yet.');
    }
}
