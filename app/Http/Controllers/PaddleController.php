<?php

namespace App\Http\Controllers;

use App\Models\Club;
use App\Models\Paddle;
use App\Models\PaddleBrand;
use App\Models\PaddleGuide;
use App\Models\PaddleReview;
use App\Models\PaddleShop;
use App\Models\Venue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Paddle reviews, the paddle, brand and shop lists, "best paddles" guides, and what players send in. */
class PaddleController extends Controller
{
    public function index(Request $request): View
    {
        $brand = $request->filled('brand') ? PaddleBrand::where('slug', $request->query('brand'))->first() : null;

        return view('gear.paddles', [
            'brand' => $brand,
            'paddles' => Paddle::published()->with(['brand', 'prices.shop'])
                ->when($brand, fn (Builder $query) => $query->where('brand_id', $brand->id))
                ->get()->sortBy(fn (Paddle $paddle) => $paddle->fullName())->values(),
            'guides' => PaddleGuide::published()->latest('published_at')->get(),
        ]);
    }

    public function show(Request $request, Paddle $paddle): View
    {
        // Drafts open for the gear team, so they can check a page before publishing it.
        $preview = ! $paddle->isPublished();
        abort_if($preview && ! $request->user()?->can('gear.view'), 404);

        $paddle->load(['brand', 'prices.shop', 'questions' => fn ($query) => $query->where('published', true)->whereNotNull('answer')->latest(),
            'reviews' => fn ($query) => $query->where('published', true)->latest()]);

        return view('gear.paddle', [
            'paddle' => $paddle,
            'preview' => $preview,
            'prices' => $paddle->rankedPrices(),
            'similar' => $this->similar($paddle),
        ]);
    }

    public function brands(): View
    {
        $live = fn (Builder $query) => $query->published();

        return view('gear.brands', [
            'brands' => PaddleBrand::whereHas('paddles', $live)->withCount(['paddles' => $live])->orderBy('name')->get(),
            'shops' => PaddleShop::with('brand')->whereHas('prices.paddle', $live)->withCount('prices')->orderBy('name')->get(),
        ]);
    }

    public function guides(): View
    {
        return view('gear.guides', [
            'guides' => PaddleGuide::published()->withCount('items')->latest('published_at')->get(),
        ]);
    }

    public function guide(Request $request, PaddleGuide $guide): View
    {
        $preview = $guide->status !== 'published';
        abort_if($preview && ! $request->user()?->can('gear.view'), 404);

        $guide->load(['items.paddle' => fn ($query) => $query->with(['brand', 'prices.shop'])]);

        return view('gear.guide', [
            'guide' => $guide,
            'preview' => $preview,
            // A paddle taken off the site drops out of the list rather than leaving a gap.
            'items' => $guide->items->filter(fn ($item) => $item->paddle && ($preview || $item->paddle->isPublished()))->values(),
        ]);
    }

    public function ask(Request $request, Paddle $paddle): RedirectResponse
    {
        abort_unless($paddle->isPublished(), 404);
        $data = $request->validate(['question' => ['required', 'string', 'min:8', 'max:500']]);

        $paddle->questions()->create(['question' => $data['question'], 'user_id' => $request->user()->id]);

        return redirect()->to($paddle->url().'#questions')->with('gear_status', 'Thanks. Our team will answer, and the answer shows here.');
    }

    public function review(Request $request, Paddle $paddle): RedirectResponse
    {
        abort_unless($paddle->isPublished(), 404);
        $data = $request->validateWithBag('review', [
            'level' => ['required', Rule::in(array_keys(Club::LEVELS))],
            'used_for' => ['required', Rule::in(array_keys(PaddleReview::USED_FOR))],
            'state' => ['required', Rule::in(Venue::STATES)],
            'rating' => ['required', 'integer', 'between:1,5'],
            'body' => ['required', 'string', 'min:30', 'max:3000'],
        ]);

        $paddle->reviews()->create([...$data, 'user_id' => $request->user()->id]);

        return redirect()->to($paddle->url().'#reviews')->with('gear_status', 'Thanks for your review. It shows here once our team has checked it.');
    }

    /** The three published paddles whose scores are closest to this one's. */
    private function similar(Paddle $paddle): Collection
    {
        $scores = $paddle->scores();

        return Paddle::published()->whereKeyNot($paddle->id)->with(['brand', 'prices.shop'])->get()
            ->sortBy(fn (Paddle $other) => collect($other->scores())->map(fn ($score, $key) => abs(($score ?? 5) - ($scores[$key] ?? 5)))->sum()
                + ($other->shape === $paddle->shape ? 0 : 1))
            ->take(3)->values();
    }
}
