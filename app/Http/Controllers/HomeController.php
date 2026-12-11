<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\Club;
use App\Models\ClubSession;
use App\Models\Venue;
use App\Support\Area;
use App\Support\SampleCoaches;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(): View
    {
        // Most clubs are on the east coast, so "today" follows Sydney.
        $now = CarbonImmutable::now(Venue::timezoneFor('NSW'));

        $week = $this->thisWeek($now);

        return view('home', [
            'today' => $now,
            'week' => $week,
            // The hero's court map shows the first three, one per day where possible.
            'pins' => $week->unique(fn (object $row) => $row->day)->take(3)->values(),
            'counts' => ['venues' => Venue::query()->visible()->count(), 'clubs' => Club::query()->visible()->count()],
            'states' => $this->states(),
            'articles' => Article::query()->live()->text()->with('category')->latest('published_at')->limit(5)->get(),
            // The "Getting started" guides, or the articles home while that category is missing or off.
            'beginnerGuide' => ($guides = ArticleCategory::firstWhere('slug', 'getting-started'))?->isOn() ? $guides->url() : route('university'),
            // Sample coaches until coaches can list themselves, the same ones as the coaches page.
            'coaches' => SampleCoaches::all()->where('wwcc', true)->take(3)->values(),
        ]);
    }

    /**
     * The next seven days of sessions across Australia, soonest first.
     *
     * @return Collection<int, object{session: ClubSession, date: CarbonImmutable, day: int, past: bool}>
     */
    private function thisWeek(CarbonImmutable $now): Collection
    {
        $sessions = ClubSession::query()->active()
            ->whereHas('club', fn (Builder $query) => $query->visible())
            ->whereHas('venue', fn (Builder $query) => $query->visible())
            ->with(['club:id,slug,name,casual_fee_cents,equipment_provided', 'venue:id,slug,name,suburb,state'])
            ->limit(500)
            ->get();

        return ClubSession::occurrences($sessions, $now, 7)->where('past', false)->take(12)->values();
    }

    /**
     * Every state for the tile map, with its venue count and busiest cities.
     *
     * @return Collection<string, object{code: string, name: string, area: Area, venues: int, cities: Collection}>
     */
    private function states(): Collection
    {
        $venues = Venue::query()->visible()->groupBy('state')->selectRaw('state, count(*) as total')->toBase()->pluck('total', 'state');

        $cities = Venue::query()->visible()->whereNotNull('city')
            ->groupBy('state', 'city')
            ->selectRaw('state, city, count(*) as total')
            ->orderByDesc('total')->orderBy('city')
            ->toBase()->get()
            ->groupBy('state');

        return collect(Venue::STATE_NAMES)->map(fn (string $name, string $code) => (object) [
            'code' => $code,
            'name' => $name,
            'area' => Area::make($code),
            'venues' => (int) ($venues[$code] ?? 0),
            'cities' => collect($cities[$code] ?? [])->take(6)
                ->map(fn (object $row) => (object) ['area' => Area::make($code, $row->city), 'venues' => (int) $row->total])
                ->values(),
        ]);
    }
}
