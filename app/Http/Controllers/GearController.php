<?php

namespace App\Http\Controllers;

use App\Models\Paddle;
use App\Models\PaddleBrand;
use App\Models\PaddleShop;
use App\Models\Setting;
use App\Support\Gear\PaddleFinder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** /gear: the Paddle Finder, its results, side-by-side comparisons and how we score. */
class GearController extends Controller
{
    /** Setting key for the "Players matched" count. */
    private const RUNS = 'paddle_finder_runs';

    public function index(Request $request): View
    {
        $finder = PaddleFinder::fromRequest($request);
        $paddles = $this->paddles();
        $live = fn (Builder $query) => $query->published();

        return view('gear.index', [
            'finder' => $finder,
            'matching' => $finder->rank($paddles)->count(),
            'stats' => [
                'paddles' => $paddles->count(),
                'brands' => $paddles->pluck('brand_id')->unique()->count(),
                'shops' => $paddles->flatMap->prices->pluck('shop_id')->unique()->count(),
                'runs' => (int) Setting::find(self::RUNS)?->value,
            ],
            'brands' => PaddleBrand::whereHas('paddles', $live)->withCount(['paddles' => $live])
                ->orderByDesc('paddles_count')->orderBy('name')->get(),
            'shops' => PaddleShop::whereHas('prices.paddle', $live)->withCount('prices')
                ->orderByDesc('prices_count')->orderBy('name')->get(),
            'brandOptions' => PaddleBrand::whereHas('paddles', $live)->orderBy('name')->pluck('name', 'slug'),
            'shopOptions' => PaddleShop::whereHas('prices.paddle', $live)->orderBy('name')->pluck('name', 'slug'),
        ]);
    }

    /** The live "38 paddles match" bar on /gear asks here as the answers change. */
    public function count(Request $request): JsonResponse
    {
        $finder = PaddleFinder::fromRequest($request);

        return response()->json([
            'count' => $finder->rank($this->paddles())->count(),
            'heard' => $finder->heard(),
        ]);
    }

    public function results(Request $request): View
    {
        $finder = PaddleFinder::fromRequest($request);
        $ranked = $finder->rank($this->paddles());

        // Counted once a visit, so refreshing the page doesn't inflate "Players matched".
        if ($ranked->isNotEmpty() && ! $request->session()->get('paddle_finder_counted')) {
            $request->session()->put('paddle_finder_counted', true);
            Setting::updateOrCreate(['key' => self::RUNS], ['value' => (string) ((int) Setting::find(self::RUNS)?->value + 1)]);
        }

        $top = $ranked->take(3);
        $best = $top->first();

        return view('gear.results', [
            'finder' => $finder,
            'top' => $top,
            'next' => $request->boolean('next') ? $ranked->slice(3, 5)->values() : collect(),
            'total' => $ranked->count(),
            'checked' => $top->flatMap(fn (object $row) => $row->paddle->prices)->max('checked_at'),
            // "More power please" and "Cheaper": change one thing and run it again.
            'tweaks' => array_filter([
                'Show next 5' => $ranked->count() > 3 && ! $request->boolean('next') ? $finder->query(['next' => 1]) : null,
                'More power please' => in_array('power', $finder->answers['more'], true) ? null
                    : $finder->query(['more' => array_slice([...array_slice($finder->answers['more'], 0, 1), 'power'], 0, 2)]),
                'Cheaper' => $best?->price ? $finder->query(['max' => max(0, $best->price->price_cents - 1), 'budget' => null]) : null,
            ]),
        ]);
    }

    /** Up to four paddles side by side, picked with "Add to compare". */
    public function compare(Request $request): View
    {
        $slugs = array_slice(array_filter((array) $request->query('p', []), 'is_string'), 0, 4);
        $paddles = $this->paddles()->whereIn('slug', $slugs)->sortBy(fn (Paddle $paddle) => array_search($paddle->slug, $slugs))->values();

        return view('gear.compare', [
            'rows' => $paddles->map(fn (Paddle $paddle) => (object) ['paddle' => $paddle, 'match' => null, 'price' => $paddle->bestPrice()]),
        ]);
    }

    public function scoring(): View
    {
        return view('gear.scoring');
    }

    /** @return Collection<int, Paddle> every published paddle, with what the finder needs */
    private function paddles(): Collection
    {
        return Paddle::published()->with(['brand', 'prices.shop'])->get();
    }
}
