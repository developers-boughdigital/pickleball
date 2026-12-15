<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CoachRequest;
use App\Models\ActivityLog;
use App\Models\Coach;
use App\Models\CoachBooking;
use App\Models\Role;
use App\Models\Venue;
use App\Support\Coaches\Availability;
use App\Support\Coaches\CoachPhotos;
use App\Support\Coaches\CoachSheet;
use App\Support\Coaches\Lessons;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Coaches: the imported sheet, the coaches who sign up on the site, and who is live. */
class CoachController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:coaches.view', only: ['index', 'show']),
            new Middleware('permission:coaches.create', only: ['create', 'store']),
            new Middleware('permission:coaches.update', only: ['edit', 'update', 'merge', 'availability', 'cancelBooking']),
            new Middleware('permission:coaches.delete', only: ['destroy']),
            new Middleware('permission:coaches.import', only: ['import', 'template']),
            new Middleware('permission:coaches.export', only: ['export']),
            new Middleware('permission:coaches.publish', only: ['status', 'bulkStatus']),
        ];
    }

    public function index(Request $request): View
    {
        $filters = $this->filters($request);

        return view('admin.coaches.index', [
            'coaches' => $this->filtered($filters)->with('user:id,email')->withCount('venues')
                // Sign-ups waiting for us first, then by state and name.
                ->orderByRaw("case when status = 'pending' then 0 else 1 end")
                ->orderBy('state')->orderBy('first_name')->orderBy('last_name')
                ->paginate(25)->withQueryString(),
            'filters' => $filters,
            'stats' => [
                'total' => Coach::count(),
                'pending' => Coach::where('status', 'pending')->count(),
                'published' => Coach::where('status', 'published')->count(),
                'consent' => Coach::where('consent', 'yes')->count(),
                'notAsked' => Coach::where('consent', 'not_asked')->count(),
                'accounts' => Coach::whereNotNull('user_id')->count(),
            ],
        ]);
    }

    public function create(): View
    {
        return view('admin.coaches.form', ['coach' => new Coach(['ref' => Coach::nextRef()])]);
    }

    public function store(CoachRequest $request): RedirectResponse
    {
        $coach = Coach::create($request->coachData());
        $coach->venues()->sync($this->venueIds($request));
        $this->savePhoto($request, $coach);

        ActivityLog::record('coach.created', "Added coach {$coach->name()}", $coach, $coach->name());

        return redirect()->route('admin.coaches.show', $coach)->with('status', $this->savedMessage($coach, 'Coach added.'));
    }

    public function show(Coach $coach): View
    {
        $coach->load(['venues' => fn ($query) => $query->orderBy('name'), 'user', 'availabilities']);

        return view('admin.coaches.show', [
            'coach' => $coach,
            'bookings' => $coach->bookings()->upcoming(CarbonImmutable::now($coach->timezone())->toDateString())
                ->with(['user:id,name,email', 'venue:id,name'])->get(),
            // A sign-up may be a coach we already imported: offer to merge it into that profile.
            'matches' => $coach->user_id ? $coach->possibleMatches() : collect(),
        ]);
    }

    /** The weekly lesson times, for coaches without an account (from the sheet) or to help one out. */
    public function availability(Request $request, Coach $coach): RedirectResponse
    {
        $data = Availability::validate($request, $coach);
        $before = Availability::summary($coach);

        Availability::save($coach, $data);
        ActivityLog::record('coach.updated', "Changed {$coach->name()}’s lesson times", $coach, $coach->name(), [
            'lesson times' => ['from' => $before, 'to' => Availability::summary($coach)],
        ]);

        return redirect()->to(route('admin.coaches.show', $coach).'#lesson-times')->with('status', 'Lesson times saved.');
    }

    /** Cancels a booked lesson; the player and the coach both get an email. */
    public function cancelBooking(Coach $coach, CoachBooking $booking, Lessons $lessons): RedirectResponse
    {
        abort_unless($booking->coach_id === $coach->id, 404);
        $lessons->cancel($booking, 'staff');
        ActivityLog::record('coach.lesson_cancelled', "Cancelled a lesson with {$coach->name()} on {$booking->when()}", $coach, $coach->name());

        return back()->with('status', 'Lesson cancelled. The player and the coach have been emailed.');
    }

    public function edit(Coach $coach): View
    {
        return view('admin.coaches.form', ['coach' => $coach->load('venues')]);
    }

    public function update(CoachRequest $request, Coach $coach): RedirectResponse
    {
        $coach->fill($request->coachData());
        $changes = ActivityLog::diff($coach, array_keys(CoachRequest::fields()));
        $coach->save();

        $before = $coach->venues()->pluck('ref')->sort()->implode(', ');
        $coach->venues()->sync($this->venueIds($request));
        if ($before !== ($after = $coach->venues()->pluck('ref')->sort()->implode(', '))) {
            $changes['venues'] = ['from' => $before, 'to' => $after];
        }
        if ($this->savePhoto($request, $coach)) {
            $changes['photo'] = ['from' => null, 'to' => 'new photo'];
        }

        if ($changes) {
            ActivityLog::record('coach.updated', "Updated coach {$coach->name()}", $coach, $coach->name(), $changes);
        }

        return redirect()->route('admin.coaches.show', $coach)->with('status', $changes ? $this->savedMessage($coach, 'Coach updated.') : 'Nothing to change.');
    }

    public function destroy(Coach $coach): RedirectResponse
    {
        $coach->delete();

        ActivityLog::record('coach.deleted', "Deleted coach {$coach->name()}", $coach, $coach->name());

        return redirect()->route('admin.coaches.index')->with('status', "Deleted {$coach->name()}.");
    }

    /**
     * Publish (approving a sign-up marks it checked) or hide. Staff need the coach's yes first;
     * a Platform admin can publish anyone who hasn't said no (see approve()).
     */
    public function status(Request $request, Coach $coach): RedirectResponse
    {
        $status = $request->validate(['status' => ['required', 'in:published,hidden']])['status'];

        if ($status === 'published') {
            if (! $this->approve($coach, $request)) {
                return back()->with('error', $coach->consent === 'no'
                    ? "{$coach->name()} said no to being listed, so they can’t go live. If that’s changed, set their consent on the edit page first."
                    : "{$coach->name()} hasn’t said yes to being listed, so they can’t go live. Ask them first, then set their consent, or ask a Platform admin.");
            }
        } else {
            $coach->status = 'hidden';
        }
        $changes = ActivityLog::diff($coach, ['status', 'record_status', 'consent']);
        $coach->save();

        ActivityLog::record($status === 'published' ? 'coach.published' : 'coach.hidden', ($status === 'published' ? 'Published' : 'Hid')." coach {$coach->name()}", $coach, $coach->name(), $changes);

        return back()->with('status', $status === 'published' ? "{$coach->name()} is approved and published." : "{$coach->name()} is hidden from the site.");
    }

    /**
     * Publish or hide many coaches at once: the ticked ones, or every one matching the filters.
     * Publishing approves them the same way as one at a time (see approve()), so staff skip
     * anyone who hasn't said yes, and a Platform admin skips only those who said no.
     */
    public function bulkStatus(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['published', 'hidden'])],
            'ids' => ['required_without:all', 'array', 'max:1000'],
            'ids.*' => ['string'],
            'all' => ['nullable', 'boolean'],
        ], ['ids.required_without' => 'Tick at least one coach first.']);

        $coaches = $request->boolean('all') ? $this->filtered($this->filters($request)) : Coach::query()->whereKey($data['ids']);
        $count = fn (int $number, string $noun = 'coach') => number_format($number).' '.Str::plural($noun, $number);

        $changed = 0;
        $skipped = 0;
        $coaches->where('status', '!=', $data['status'])->eachById(function (Coach $coach) use ($data, $request, &$changed, &$skipped) {
            if ($data['status'] === 'published' && ! $this->approve($coach, $request)) {
                $skipped++;

                return;
            }
            $coach->status = $data['status'];
            $coach->save();
            $changed++;
        });

        $verb = $data['status'] === 'published' ? 'Published' : 'Hid';
        $message = $changed ? "{$verb} {$count($changed)}." : 'Nothing changed.';
        if ($skipped) {
            $message .= $this->isPlatformAdmin($request)
                ? " Skipped {$count($skipped)} who said no to being listed. If that’s changed, set their consent on their profile first."
                : " Skipped {$count($skipped)} who ".($skipped === 1 ? 'hasn’t' : 'haven’t').' said yes to being listed. Set their consent once they agree, or ask a Platform admin to publish them.';
        }
        if ($changed) {
            ActivityLog::record($data['status'] === 'published' ? 'coach.published' : 'coach.hidden', "{$verb} {$count($changed)} at once");
        }

        return back()->with('status', $message);
    }

    /**
     * Ready a coach to go live: their details count as checked by you (if nobody had yet).
     * Staff need the coach's yes on record. A Platform admin can publish anyone who hasn't
     * said no: their go-ahead is recorded as the yes, dated today, so the profile stays live
     * when it's edited later. Returns false when the coach can't go live.
     */
    private function approve(Coach $coach, Request $request): bool
    {
        if ($coach->consent !== 'yes') {
            if ($coach->consent === 'no' || ! $this->isPlatformAdmin($request)) {
                return false;
            }
            $coach->forceFill(['consent' => 'yes', 'consent_at' => today()]);
        }
        $coach->forceFill([
            'record_status' => 'checked',
            'checked_at' => $coach->record_status === 'checked' ? $coach->checked_at : today(),
            'checked_by' => $coach->record_status === 'checked' ? $coach->checked_by : $request->user()->name,
            'status' => 'published',
        ]);

        return true;
    }

    private function isPlatformAdmin(Request $request): bool
    {
        return (bool) $request->user()?->hasRole(Role::SUPER_ADMIN);
    }

    /**
     * A coach who signed up is someone we'd already imported: move their account, consent and
     * their own words onto the imported profile (it keeps its ID and our checks), then remove the sign-up.
     */
    public function merge(Coach $coach, Coach $into): RedirectResponse
    {
        abort_unless($coach->user_id && $coach->status !== 'published' && ! $into->user_id && $coach->isNot($into), 422, 'Only a sign-up that isn’t live can be merged, into a profile nobody runs yet.');

        DB::transaction(function () use ($coach, $into) {
            $theirs = collect($coach->only(array_keys(CoachRequest::profileFields())))
                ->reject(fn ($value) => $value === null || $value === [] || $value === '')
                ->all();

            $userId = $coach->user_id;
            $venues = $coach->venues()->pluck('venues.id');
            $photo = $coach->photo;

            // Gone for good before the other profile takes the account: one profile per account.
            // The sign-up was never live, so nothing links to its address.
            $coach->forceDelete();

            $into->fill([
                ...$theirs,
                'user_id' => $userId,
                'photo' => $photo ?: $into->photo,
                'consent' => $coach->consent,
                'consent_at' => $coach->consent_at,
                // Waiting for our look again, now the coach has had their say.
                'status' => $into->status === 'published' ? 'published' : 'pending',
            ])->save();
            $into->venues()->syncWithoutDetaching($venues);
        });

        ActivityLog::record('coach.merged', "Merged {$coach->name()}’s sign-up into {$into->ref}", $into, $into->name());

        return redirect()->route('admin.coaches.show', $into)->with('status', "Merged. {$into->name()} ({$into->ref}) now runs this profile from their coach dashboard.");
    }

    public function import(Request $request, CoachSheet $sheet): RedirectResponse
    {
        $request->validateWithBag('import', [
            'file' => ['required', 'file', 'max:10240', 'extensions:xlsx,csv'],
        ], ['file.extensions' => 'Upload an .xlsx or .csv file.', 'file.required' => 'Choose a file to import.']);

        $file = $request->file('file');

        try {
            $result = $sheet->import($file->getRealPath(), strtolower($file->getClientOriginalExtension()));
        } catch (RuntimeException $error) {
            return redirect()->route('admin.coaches.index')->withErrors(['file' => $error->getMessage()], 'import');
        }

        $summary = collect([
            "{$result['created']} added",
            "{$result['updated']} updated",
            $result['duplicates'] ? count($result['duplicates']).' duplicates skipped' : null,
            $result['errors'] ? count($result['errors']).' with problems' : null,
        ])->filter()->implode(', ');
        ActivityLog::record('coaches.imported', "Imported coaches from {$file->getClientOriginalName()}: {$summary}", succeeded: ! $result['errors']);

        // The lists ride in the session, so cap them.
        $cap = fn (array $lines) => count($lines) > 200 ? [...array_slice($lines, 0, 200), 'And '.(count($lines) - 200).' more.'] : $lines;

        return redirect()->route('admin.coaches.index')->with([
            'status' => "Coaches imported: {$summary}.",
            'import' => [
                'file' => $file->getClientOriginalName(),
                'created' => $result['created'],
                'updated' => $result['updated'],
                ...collect(['duplicates', 'errors', 'notes'])->mapWithKeys(fn (string $list) => [$list => $cap($result[$list]), "{$list}_count" => count($result[$list])])->all(),
            ],
        ]);
    }

    public function template(Request $request): StreamedResponse
    {
        $format = $request->query('format') === 'csv' ? 'csv' : 'xlsx';

        return response()->streamDownload(fn () => CoachSheet::template($format), "coaches-template.{$format}", ImportController::contentType($format));
    }

    public function export(Request $request, CoachSheet $sheet): StreamedResponse
    {
        $format = $request->query('format') === 'csv' ? 'csv' : 'xlsx';
        $coaches = $this->filtered($this->filters($request));

        ActivityLog::record('coaches.exported', 'Exported '.number_format($coaches->count()).' coaches as '.strtoupper($format));

        return response()->streamDownload(fn () => $sheet->export($coaches, $format), 'coaches-'.now()->format('Y-m-d').".{$format}", ImportController::contentType($format));
    }

    /** An uploaded photo replaces the old one (and the link field). */
    private function savePhoto(Request $request, Coach $coach): bool
    {
        $file = $request->file('photo_file');
        if (! $file instanceof UploadedFile) {
            return false;
        }
        $request->validate(['photo_file' => ['image', 'mimes:png,jpg,jpeg,webp', 'max:8192']], [], ['photo_file' => 'Photo']);

        try {
            $path = CoachPhotos::store($file, CoachPhotos::PREFIX);
        } catch (RuntimeException $error) {
            throw ValidationException::withMessages(['photo_file' => $error->getMessage()]);
        }
        CoachPhotos::isOurs($coach->photo, CoachPhotos::PREFIX) && CoachPhotos::delete($coach->photo);
        $coach->forceFill(['photo' => $path])->save();

        return true;
    }

    /** Says so when a "Published" choice was held back. */
    private function savedMessage(Coach $coach, string $done): string
    {
        return request()->input('status') === 'published' && $coach->status !== 'published'
            ? $done.' It isn’t live yet: '.lcfirst(implode(' ', $coach->publishBlockers()))
            : $done;
    }

    /** venue ids, from the refs typed on the form. */
    private function venueIds(CoachRequest $request): array
    {
        return Venue::whereIn('ref', $request->validated('venue_refs') ?? [])->pluck('id')->all();
    }

    /** @return array<string, ?string> */
    private function filters(Request $request): array
    {
        $pick = fn (string $key, array $options) => array_key_exists((string) $request->query($key), $options) ? $request->query($key) : null;

        return [
            'search' => $request->string('search')->squish()->limit(100, '')->value() ?: null,
            'state' => in_array($request->query('state'), Coach::STATES, true) ? $request->query('state') : null,
            'status' => $pick('status', Coach::STATUSES),
            'consent' => $pick('consent', Coach::CONSENTS),
            'record_status' => $pick('record_status', Coach::RECORD_STATUSES),
        ];
    }

    /** @return Builder<Coach> */
    private function filtered(array $filters): Builder
    {
        return Coach::query()
            ->search($filters['search'])
            ->when($filters['state'], fn (Builder $query, string $state) => $query->where('state', $state))
            ->when($filters['status'], fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filters['consent'], fn (Builder $query, string $consent) => $query->where('consent', $consent))
            ->when($filters['record_status'], fn (Builder $query, string $status) => $query->where('record_status', $status));
    }
}
