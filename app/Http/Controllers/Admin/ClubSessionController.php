<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Club;
use App\Models\ClubSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** A club's weekly sessions, added and changed on the club's admin page. */
class ClubSessionController extends Controller
{
    public function store(Request $request, Club $club): RedirectResponse
    {
        $session = $club->sessions()->create($this->validated($request, $club));

        ActivityLog::record('club.session_added', "Added a {$session->timeRange()} session to {$club->name}", $club, $club->name);

        return redirect()->to(route('admin.clubs.show', $club).'#sessions')->with('status', 'Session added.');
    }

    public function update(Request $request, Club $club, ClubSession $session): RedirectResponse
    {
        abort_unless($session->club_id === $club->id, 404);
        $session->update($this->validated($request, $club));

        ActivityLog::record('club.session_updated', "Updated the {$session->timeRange()} session of {$club->name}", $club, $club->name);

        return redirect()->to(route('admin.clubs.show', $club).'#sessions')->with('status', 'Session updated.');
    }

    public function destroy(Club $club, ClubSession $session): RedirectResponse
    {
        abort_unless($session->club_id === $club->id, 404);
        $session->delete();

        ActivityLog::record('club.session_deleted', "Deleted the {$session->timeRange()} session of {$club->name}", $club, $club->name);

        return redirect()->to(route('admin.clubs.show', $club).'#sessions')->with('status', 'Session deleted.');
    }

    private function validated(Request $request, Club $club): array
    {
        $data = $request->validate([
            // Only the club's own venues.
            'venue_id' => ['required', Rule::in($club->venues()->pluck('venues.id'))],
            'weekday' => ['required', 'integer', Rule::in(array_keys(ClubSession::WEEKDAYS))],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'],
            'name' => ['nullable', 'string', 'max:80'],
            'setting' => ['nullable', Rule::in(array_keys(ClubSession::SETTINGS))],
            'levels' => ['nullable', 'array'],
            'levels.*' => [Rule::in(array_keys(Club::LEVELS))],
            'dupr_min' => ['nullable', 'numeric', 'between:1,8'],
            'dupr_max' => ['nullable', 'numeric', 'between:1,8', 'gte:dupr_min'],
            'casual' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'member' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:500'],
            'booking_url' => ['nullable', 'url:http,https', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
            'is_active' => ['boolean'],
        ], [
            'venue_id.in' => 'Pick one of the club’s venues. Link the venue to the club first if it isn’t listed.',
            'ends_at.after' => 'The session has to end after it starts.',
        ], [
            'venue_id' => 'venue', 'starts_at' => 'start time', 'ends_at' => 'end time', 'casual' => 'casual price', 'member' => 'member price',
        ]);

        // Prices are typed in dollars ("13" or "12.50") and kept in cents.
        $cents = fn ($dollars) => $dollars === null || $dollars === '' ? null : (int) round($dollars * 100);

        return [
            ...collect($data)->except(['casual', 'member', 'levels'])->all(),
            // All five ticked is the same as none: every level.
            'levels' => count($data['levels'] ?? []) === count(Club::LEVELS) ? null : (array_values($data['levels'] ?? []) ?: null),
            'casual_cents' => $cents($data['casual'] ?? null),
            'member_cents' => $cents($data['member'] ?? null),
            'is_active' => $request->boolean('is_active', true),
        ];
    }
}
