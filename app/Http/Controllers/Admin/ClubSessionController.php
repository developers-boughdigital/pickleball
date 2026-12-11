<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ClubSessionRequest;
use App\Models\ActivityLog;
use App\Models\Club;
use App\Models\ClubSession;
use App\Support\Sessions\Bookings;
use Illuminate\Http\RedirectResponse;

/** Sessions added and edited from the club's admin page. The Sessions page has the full list. */
class ClubSessionController extends Controller
{
    public function store(ClubSessionRequest $request, Club $club): RedirectResponse
    {
        $session = $club->sessions()->create($request->attributesToSave());

        ActivityLog::record('club.session_added', "Added a {$session->timeRange()} session to {$club->name}", $club, $club->name);

        return redirect()->to(route('admin.clubs.show', $club).'#sessions')->with('status', 'Session added.');
    }

    public function update(ClubSessionRequest $request, Club $club, ClubSession $session, Bookings $bookings): RedirectResponse
    {
        abort_unless($session->club_id === $club->id, 404);
        $session->update($request->attributesToSave());
        // More places: people waiting move up.
        $bookings->fillUpcoming($session);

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
}
