<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\ChangesListingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ClubSessionRequest;
use App\Models\ActivityLog;
use App\Models\Club;
use App\Models\ClubSession;
use App\Models\SessionBooking;
use App\Models\Venue;
use App\Support\Sessions\Bookings;
use App\Support\Sessions\SessionSheet;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Every club's sessions in one place: the timetable, imports, and who has booked. */
class SessionController extends Controller
{
    use ChangesListingStatus;

    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        $today = CarbonImmutable::now(Venue::timezoneFor('NSW'))->toDateString();
        $upcoming = fn (string $status) => fn (Builder $query) => $query->where('status', $status)->whereDate('date', '>=', $today);

        $sessions = $this->filtered($filters)
            ->with(['club:id,slug,name,ref,status', 'venue:id,slug,name,ref,suburb,state,status'])
            ->withCount(['bookings as booked_count' => $upcoming('booked'), 'bookings as waiting_count' => $upcoming('waitlist')])
            ->orderBy(Club::select('name')->whereColumn('clubs.id', 'club_sessions.club_id'))
            ->orderBy('weekday')->orderBy('starts_at')
            ->paginate(30)->withQueryString();

        $bookings = SessionBooking::query()->whereDate('date', '>=', $today);

        return view('admin.sessions.index', [
            'sessions' => $sessions,
            'filters' => $filters,
            'stats' => [
                'total' => ClubSession::count(),
                'running' => ClubSession::query()->active()->count(),
                'live' => ClubSession::query()->bookable()->count(),
                'booked' => (clone $bookings)->where('status', 'booked')->count(),
                'waiting' => (clone $bookings)->where('status', 'waitlist')->count(),
            ],
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form(new ClubSession([
            'club_id' => $request->query('club'),
            'weekday' => 1, 'starts_at' => '10:00', 'ends_at' => '12:00', 'frequency' => 'weekly', 'is_active' => true,
        ]));
    }

    public function store(ClubSessionRequest $request): RedirectResponse
    {
        $session = ClubSession::create($request->attributesToSave())->load('club');

        ActivityLog::record('club.session_added', "Added a {$session->timeRange()} session to {$session->club->name}", $session->club, $session->club->name);

        return redirect()->route('admin.sessions.show', $session)->with('status', 'Session added.');
    }

    /** The session, and who is booked or waiting for each coming date. */
    public function show(ClubSession $session): View
    {
        $session->load(['club', 'venue']);
        $now = CarbonImmutable::now($session->timezone());

        $bookings = $session->bookings()->with('user:id,name,email')
            ->whereDate('date', '>=', $now->toDateString())
            ->current()
            ->orderBy('status')->orderBy('queued_at')
            ->get()
            ->groupBy(fn (SessionBooking $booking) => $booking->date->toDateString());

        // The next few dates, and any later date someone has already booked.
        $dates = $session->nextDates(6, $now)->map->toDateString()
            ->merge($bookings->keys())->unique()->sort()->values();

        return view('admin.sessions.show', [
            'session' => $session,
            'dates' => $dates->map(fn (string $date) => (object) [
                'date' => CarbonImmutable::parse($date),
                'booked' => ($bookings[$date] ?? collect())->where('status', 'booked')->values(),
                'waiting' => ($bookings[$date] ?? collect())->where('status', 'waitlist')->values(),
            ]),
            'onSite' => ClubSession::query()->bookable()->whereKey($session->id)->exists(),
        ]);
    }

    public function edit(ClubSession $session): View
    {
        return $this->form($session);
    }

    public function update(ClubSessionRequest $request, ClubSession $session, Bookings $bookings): RedirectResponse
    {
        $session->update($request->attributesToSave());
        $bookings->fillUpcoming($session);
        $session->load('club');

        ActivityLog::record('club.session_updated', "Updated the {$session->timeRange()} session of {$session->club->name}", $session->club, $session->club->name);

        return redirect()->route('admin.sessions.show', $session)->with('status', 'Session updated.');
    }

    public function destroy(ClubSession $session): RedirectResponse
    {
        $session->load('club');
        $session->delete();

        ActivityLog::record('club.session_deleted', "Deleted the {$session->timeRange()} session of {$session->club?->name}", $session->club, $session->club?->name);

        return redirect()->route('admin.sessions.index')->with('status', 'Session deleted, with its bookings.');
    }

    /** Pause a session for a break, or start it again. Bookings are kept. */
    public function toggle(ClubSession $session): RedirectResponse
    {
        $session->update(['is_active' => ! $session->is_active]);
        $session->load('club');

        ActivityLog::record('club.session_updated', ($session->is_active ? 'Restarted' : 'Paused')." the {$session->timeRange()} session of {$session->club->name}", $session->club, $session->club->name);

        return back()->with('status', $session->is_active ? 'Session running again.' : 'Session paused. It’s off the site until you start it again.');
    }

    /**
     * Many sessions at once, ticked or every one matching the filters:
     * - "on_site": running, and their club and venue published so players can see them. A club
     *   or venue is only published when it's checked, unless a Platform admin forces it.
     * - "pause": off the site until they're put back. Bookings are kept.
     */
    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['on_site', 'pause'])],
            'ids' => ['required_without:all', 'array', 'max:1000'],
            'ids.*' => ['string'],
            'all' => ['nullable', 'boolean'],
            'force' => ['nullable', 'boolean'],
        ], ['ids.required_without' => 'Tick at least one session first.']);

        $sessions = ($request->boolean('all') ? $this->filtered($this->filters($request)) : ClubSession::query()->whereKey($data['ids']))
            ->with(['club', 'venue'])->get();
        $ids = $sessions->modelKeys();

        if ($data['action'] === 'pause') {
            $paused = ClubSession::whereKey($ids)->where('is_active', true)->update(['is_active' => false]);
            if ($paused) {
                ActivityLog::record('club.session_updated', 'Paused '.static::countOf($paused, 'session'));
            }

            return back()->with('status', $paused ? 'Paused '.static::countOf($paused, 'session').'. They’re off the site until you put them back.' : 'Nothing changed: those sessions were already paused.');
        }

        $started = ClubSession::whereKey($ids)->where('is_active', false)->update(['is_active' => true]);
        $force = $request->boolean('force') && static::canForce($request);
        $published = [];
        $notChecked = [];
        $notAllowed = [];

        // Their clubs and venues go live too, as far as this person may publish them.
        foreach (['club' => 'clubs', 'venue' => 'venues'] as $relation => $permission) {
            $listings = $sessions->pluck($relation)->filter()->unique('id')->reject(fn ($listing) => $listing->status === 'published');
            if ($listings->isNotEmpty() && ! $request->user()->can("{$permission}.publish")) {
                $notAllowed[] = static::countOf($listings->count(), $relation);

                continue;
            }
            foreach ($listings as $listing) {
                if ($listing->record_status !== 'checked') {
                    if (! $force) {
                        $notChecked[$relation] = ($notChecked[$relation] ?? 0) + 1;

                        continue;
                    }
                    static::markChecked($listing, $request);
                }
                $listing->status = 'published';
                $listing->save();
                $published[$relation] = ($published[$relation] ?? 0) + 1;
            }
        }

        $live = ClubSession::whereKey($ids)->bookable()->count();
        $done = collect($published)->map(fn (int $count, string $noun) => static::countOf($count, $noun))->implode(' and ');
        $message = number_format($live).' of '.static::countOf(count($ids), 'session').' '.($live === 1 ? 'is' : 'are').' on the site now.';
        $did = array_filter([$started ? 'started '.static::countOf($started, 'paused session') : null, $done ? "published {$done}" : null]);
        if ($did) {
            $message .= ' '.Str::ucfirst(implode(', and ', $did)).'.';
        }
        if ($notChecked) {
            $message .= ' Not published, because nobody has checked them yet: '.collect($notChecked)->map(fn (int $count, string $noun) => static::countOf($count, $noun))->implode(' and ').'.'
                .(static::canForce($request) ? ' Tick “Publish even if not checked” to put them live anyway.' : ' Check them first, or ask a Platform admin.');
        }
        if ($notAllowed) {
            $message .= ' You can’t publish '.implode(' or ', $notAllowed).', so those sessions stay off the site.';
        }

        ActivityLog::record('club.session_updated', "Put sessions on the site: {$live} of ".count($ids).' live'.($done ? ", published {$done}" : '').($force ? ' (forced, marked checked)' : ''));

        return back()->with('status', $message);
    }

    /** An organiser cancels a player's booking, for example when they ring to say they can't come. */
    public function cancelBooking(ClubSession $session, SessionBooking $booking, Bookings $bookings): RedirectResponse
    {
        abort_unless($booking->club_session_id === $session->id, 404);
        $bookings->cancel($booking);
        $booking->load('user');

        ActivityLog::record('club.booking_cancelled', "Cancelled {$booking->user?->name}’s booking for {$booking->date->format('j M')} at {$session->timeRange()}", $session->club, $session->club?->name);

        return back()->with('status', 'Booking cancelled. The first person waiting, if any, has the place.');
    }

    public function import(Request $request, SessionSheet $sheet): RedirectResponse
    {
        $request->validateWithBag('import', [
            'file' => ['required', 'file', 'max:10240', 'extensions:xlsx,csv'],
        ], ['file.extensions' => 'Upload an .xlsx or .csv file.', 'file.required' => 'Choose a file to import.']);

        $file = $request->file('file');

        try {
            $result = $sheet->import($file->getRealPath(), strtolower($file->getClientOriginalExtension()));
        } catch (RuntimeException $error) {
            return redirect()->route('admin.sessions.index')->withErrors(['file' => $error->getMessage()], 'import');
        }

        $summary = collect([
            "{$result['created']} added",
            "{$result['updated']} updated",
            $result['duplicates'] ? count($result['duplicates']).' duplicates skipped' : null,
            $result['skipped'] ? count($result['skipped']).' not ready' : null,
            $result['errors'] ? count($result['errors']).' with problems' : null,
        ])->filter()->implode(', ');
        ActivityLog::record('club_sessions.imported', "Imported sessions from {$file->getClientOriginalName()}: {$summary}", succeeded: ! $result['errors']);

        // The lists ride in the session, so cap them.
        $cap = fn (array $lines) => count($lines) > 200 ? [...array_slice($lines, 0, 200), 'And '.(count($lines) - 200).' more.'] : $lines;

        return redirect()->route('admin.sessions.index')->with([
            'status' => "Sessions imported: {$summary}.",
            'import' => [
                'file' => $file->getClientOriginalName(),
                'created' => $result['created'],
                'updated' => $result['updated'],
                ...collect(['duplicates', 'skipped', 'errors', 'notes'])->mapWithKeys(fn (string $list) => [$list => $cap($result[$list]), "{$list}_count" => count($result[$list])])->all(),
            ],
        ]);
    }

    public function template(Request $request): StreamedResponse
    {
        $format = $request->query('format') === 'csv' ? 'csv' : 'xlsx';

        return response()->streamDownload(fn () => SessionSheet::template($format), "sessions-template.{$format}", ImportController::contentType($format));
    }

    public function export(Request $request, SessionSheet $sheet): StreamedResponse
    {
        $format = $request->query('format') === 'csv' ? 'csv' : 'xlsx';
        $sessions = $this->filtered($this->filters($request));

        ActivityLog::record('club_sessions.exported', 'Exported sessions as '.strtoupper($format));

        return response()->streamDownload(fn () => $sheet->export($sessions, $format), 'sessions-'.now()->format('Y-m-d').".{$format}", ImportController::contentType($format));
    }

    private function form(ClubSession $session): View
    {
        return view('admin.sessions.form', [
            'session' => $session,
            // Each club with the venues it plays at, for the venue list that follows the club picked.
            'clubs' => Club::query()->orderBy('name')->with('venues:id,name,suburb')->get(['id', 'name', 'ref', 'status']),
        ]);
    }

    /** @return array<string, ?string> */
    private function filters(Request $request): array
    {
        return [
            'search' => $request->string('search')->squish()->limit(100, '')->value() ?: null,
            'state' => in_array($request->query('state'), Club::STATES, true) ? $request->query('state') : null,
            'weekday' => array_key_exists((int) $request->query('weekday'), ClubSession::WEEKDAYS) ? (string) (int) $request->query('weekday') : null,
            'frequency' => array_key_exists((string) $request->query('frequency'), ClubSession::FREQUENCIES) ? $request->query('frequency') : null,
            'status' => in_array($request->query('status'), ['running', 'paused', 'live', 'offsite', 'booked'], true) ? $request->query('status') : null,
        ];
    }

    private function filtered(array $filters): Builder
    {
        return ClubSession::query()
            ->when($filters['search'], function (Builder $query, string $search) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtolower($search)).'%';
                $query->where(fn (Builder $query) => $query
                    ->whereRaw('lower(club_sessions.ref) like ?', [$like])
                    ->orWhereRaw('lower(club_sessions.name) like ?', [$like])
                    ->orWhereHas('club', fn (Builder $query) => $query->whereRaw('lower(name) like ?', [$like])->orWhereRaw('lower(ref) like ?', [$like]))
                    ->orWhereHas('venue', fn (Builder $query) => $query->whereRaw('lower(name) like ?', [$like])->orWhereRaw('lower(suburb) like ?', [$like])->orWhereRaw('lower(ref) like ?', [$like])));
            })
            ->when($filters['state'], fn (Builder $query, string $state) => $query->whereHas('venue', fn (Builder $query) => $query->where('state', $state)))
            ->when($filters['weekday'], fn (Builder $query, string $day) => $query->where('weekday', (int) $day))
            ->when($filters['frequency'], fn (Builder $query, string $frequency) => $query->where('frequency', $frequency))
            ->when($filters['status'], fn (Builder $query, string $status) => match ($status) {
                'running' => $query->active(),
                'paused' => $query->where('is_active', false),
                'live' => $query->bookable(),
                // Running, but its club or venue isn't published, so players can't see it.
                'offsite' => $query->active()->whereNot(fn (Builder $query) => $query->bookable()),
                'booked' => $query->whereHas('bookings', fn (Builder $query) => $query->current()->whereDate('date', '>=', now(Venue::timezoneFor('NSW'))->toDateString())),
            });
    }
}
