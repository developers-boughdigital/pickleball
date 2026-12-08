<?php

namespace App\Http\Controllers;

use App\Models\Club;
use App\Models\ClubSession;
use App\Models\Venue;
use App\Support\Area;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * /calendar, /calendar/{state} and /calendar/{state}/{city}: club sessions day by day, or a month at a time.
 * Clubs list weekly sessions, so each one shows on its weekday. The filters live in the
 * address, so a search can be shared as a link.
 */
class CalendarController extends Controller
{
    /** Sessions repeat every week, so looking further ahead than this adds nothing. */
    private const MONTHS_AHEAD = 2;

    /** Most a casual session can cost, in dollars => label. 0 is free. */
    public const PRICES = [0 => 'Free', 10 => '$10 or less', 15 => '$15 or less', 20 => '$20 or less'];

    public function __invoke(Request $request, ?string $state = null, ?string $city = null): View|RedirectResponse
    {
        // The filter form sends the place as ?state=VIC&city=Geelong; move it into the address.
        if ($request->has('state')) {
            return $this->redirectToPlace($request);
        }

        $area = $state ? Area::fromSlugs($state, $city) : Area::australia();
        abort_unless($area, 404);

        $now = CarbonImmutable::now(Venue::timezoneFor($area->state));
        $today = $now->startOfDay();
        $last = $today->addMonthsNoOverflow(self::MONTHS_AHEAD)->endOfMonth()->startOfDay();
        $filters = $this->filters($request, $today, $last);
        $sessions = $this->sessions($area, $filters);

        return view('calendar.index', [
            'area' => $area,
            'filters' => $filters,
            'today' => $today,
            'last' => $last,
            'total' => $sessions->count(),
            'cities' => $this->cities($area),
            ...$filters['view'] === 'month'
                ? $this->month($sessions, $filters, $today, $last)
                : $this->days($sessions, $filters, $now, $last),
        ]);
    }

    /**
     * Every filter, checked. Anything unknown is dropped rather than shown as an error.
     *
     * @return array{level: ?string, setting: ?string, price: ?int, beginners: bool, view: string, when: ?string, from: ?CarbonImmutable, month: ?CarbonImmutable}
     */
    private function filters(Request $request, CarbonImmutable $today, CarbonImmutable $last): array
    {
        $price = $request->query('price');
        $month = $request->query('month');

        return [
            'level' => array_key_exists((string) $request->query('level'), Club::LEVELS) ? $request->query('level') : null,
            'setting' => array_key_exists((string) $request->query('setting'), ClubSession::SETTINGS) ? $request->query('setting') : null,
            'price' => is_string($price) && ctype_digit($price) && array_key_exists((int) $price, self::PRICES) ? (int) $price : null,
            'beginners' => $request->boolean('beginners'),
            'view' => $request->query('view') === 'month' ? 'month' : 'list',
            'when' => in_array($request->query('when'), ['today', 'weekend'], true) ? $request->query('when') : null,
            'from' => $this->date($request->query('from'), $today, $last),
            'month' => is_string($month) ? $this->date($month.'-01', $today->startOfMonth(), $last) : null,
        ];
    }

    /** "2026-12-14" as a day, or null when it's malformed or outside what the calendar shows. */
    private function date(mixed $value, CarbonImmutable $first, CarbonImmutable $last): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return null;
        }
        $day = $first->setDate((int) $parts[1], (int) $parts[2], (int) $parts[3]);

        return $day->between($first, $last) ? $day : null;
    }

    /** @return Collection<int, ClubSession> */
    private function sessions(Area $area, array $filters): Collection
    {
        return ClubSession::query()->active()
            ->whereHas('club', fn (Builder $query) => $query->visible())
            ->whereHas('venue', fn (Builder $query) => $area->scope($query->visible()))
            ->with([
                'club:id,slug,name,booking_url,casual_fee_cents,beginners_welcome,come_and_try',
                'venue:id,slug,name,suburb,city,state,indoor_outdoor',
            ])
            ->limit(2000)
            ->get()
            ->filter(fn (ClubSession $session) => $this->matches($session, $filters))
            ->values();
    }

    private function matches(ClubSession $session, array $filters): bool
    {
        $price = $session->casual_cents ?? $session->club?->casual_fee_cents;
        // A venue with both kinds of court counts as either, unless the session says which.
        $setting = $session->setting ?? $session->venue?->indoor_outdoor;

        return (! $filters['level'] || in_array($filters['level'], $session->levelKeys(), true))
            && (! $filters['setting'] || in_array($setting, [$filters['setting'], 'both'], true))
            // Sessions without a price can't promise to be under it.
            && ($filters['price'] === null || ($price !== null && $price <= $filters['price'] * 100))
            && (! $filters['beginners'] || self::beginnerFriendly($session));
    }

    /** The club welcomes beginners or runs come and try, or the session is for new players. */
    public static function beginnerFriendly(ClubSession $session): bool
    {
        return $session->club?->beginners_welcome
            || $session->club?->come_and_try
            || array_intersect(['new', 'beginner'], $session->levels ?? []) !== [];
    }

    /**
     * The list: one entry per day, empty days included so the week reads as a week.
     *
     * @return array{start: CarbonImmutable, days: Collection<int, object{date: CarbonImmutable, rows: Collection}>, previous: ?CarbonImmutable, next: ?CarbonImmutable}
     */
    private function days(Collection $sessions, array $filters, CarbonImmutable $now, CarbonImmutable $last): array
    {
        $today = $now->startOfDay();
        [$start, $count] = match ($filters['when']) {
            'today' => [$today, 1],
            // Saturday and Sunday, or just Sunday once it's Sunday.
            'weekend' => $today->isWeekend() ? [$today, $today->isSunday() ? 1 : 2] : [$today->next(CarbonInterface::SATURDAY), 2],
            default => [$filters['from'] ?? $today, 7],
        };
        $count = min($count, (int) $start->diffInDays($last) + 1);

        // Today's sessions that have finished drop off; later days start at midnight.
        $rows = ClubSession::occurrences($sessions, $start->isSameDay($today) ? $now : $start, $count)
            ->where('past', false)
            ->groupBy(fn (object $row) => $row->date->toDateString());

        return [
            'start' => $start,
            'days' => collect(range(0, $count - 1))->map(fn (int $day) => (object) [
                'date' => $start->addDays($day),
                'rows' => $rows->get($start->addDays($day)->toDateString(), collect())->values(),
            ]),
            'previous' => $start->isAfter($today) ? $start->subDays(7)->max($today) : null,
            'next' => $start->addDays(7)->lte($last) ? $start->addDays(7) : null,
        ];
    }

    /**
     * The month grid, Monday first. Each day counts the sessions on its weekday.
     *
     * @return array{month: CarbonImmutable, weeks: Collection<int, Collection<int, object{date: CarbonImmutable, inMonth: bool, count: ?int}>>, previous: ?CarbonImmutable, next: ?CarbonImmutable}
     */
    private function month(Collection $sessions, array $filters, CarbonImmutable $today, CarbonImmutable $last): array
    {
        $month = $filters['month'] ?? $today->startOfMonth();
        $perWeekday = $sessions->countBy('weekday');
        $first = $month->startOfWeek(CarbonInterface::MONDAY);
        $weeks = (int) ceil(($first->diffInDays($month->endOfMonth()->endOfWeek(CarbonInterface::SUNDAY)) + 1) / 7);

        return [
            'month' => $month,
            'weeks' => collect(range(0, $weeks - 1))->map(fn (int $week) => collect(range(0, 6))->map(function (int $day) use ($first, $week, $month, $perWeekday, $today, $last) {
                $date = $first->addDays($week * 7 + $day);

                return (object) [
                    'date' => $date,
                    'inMonth' => $date->isSameMonth($month),
                    // No count for days that have gone or are past the end of the calendar.
                    'count' => $date->between($today, $last) ? (int) $perWeekday->get($date->isoWeekday(), 0) : null,
                ];
            })),
            'previous' => $month->isAfter($today->startOfMonth()) ? $month->subMonthNoOverflow() : null,
            'next' => $month->addMonthNoOverflow()->lte($last) ? $month->addMonthNoOverflow() : null,
        ];
    }

    /** Cities in the chosen state that have sessions, for the city picker. */
    private function cities(Area $area): Collection
    {
        if (! $area->state) {
            return collect();
        }

        return Venue::query()->visible()
            ->where('state', $area->state)
            ->whereNotNull('city')
            ->whereHas('sessions', fn (Builder $query) => $query->active())
            ->distinct()->orderBy('city')->pluck('city')
            ->push($area->city)->filter()->unique()->sort()->values();
    }

    private function redirectToPlace(Request $request): RedirectResponse
    {
        $state = strtolower((string) $request->query('state'));
        $city = Str::slug((string) $request->query('city'));
        // A city left over from another state is dropped rather than shown as a missing page.
        $place = match (true) {
            ! in_array(strtoupper($state), Venue::STATES, true) => [],
            $city !== '' && Area::fromSlugs($state, $city) => ['state' => $state, 'city' => $city],
            default => ['state' => $state],
        };
        $rest = array_filter($request->except(['state', 'city']), fn ($value) => filled($value));

        return redirect()->route('calendar', [...$place, ...$rest]);
    }
}
