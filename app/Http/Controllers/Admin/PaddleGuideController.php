<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Paddle;
use App\Models\PaddleGuide;
use App\Models\PaddleGuideItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Gear > Best paddles: the ranked "best paddles for..." guides and the paddles in each. */
class PaddleGuideController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:gear.view', only: ['index']),
            new Middleware('permission:gear.update', only: ['create', 'store', 'edit', 'update', 'storeItem', 'updateItem', 'moveItem', 'destroyItem']),
            new Middleware('permission:gear.delete', only: ['destroy']),
        ];
    }

    public function index(): View
    {
        return view('admin.gear.guides.index', [
            'guides' => PaddleGuide::withCount('items')->latest('updated_at')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.gear.guides.form', $this->formData(new PaddleGuide(['status' => 'draft'])));
    }

    public function store(Request $request): RedirectResponse
    {
        $guide = new PaddleGuide;
        $this->fill($request, $guide);
        $guide->save();

        ActivityLog::record('gear.guide.created', "Added guide {$guide->title}", $guide, $guide->short_title);

        return redirect()->route('admin.gear.guides.edit', $guide)->with('status', 'Guide added. Now add its paddles below.');
    }

    public function edit(PaddleGuide $guide): View
    {
        $guide->load('items.paddle.brand');

        return view('admin.gear.guides.form', $this->formData($guide));
    }

    public function update(Request $request, PaddleGuide $guide): RedirectResponse
    {
        $this->fill($request, $guide);
        $dirty = $guide->isDirty();
        $changes = ActivityLog::diff($guide, ['title', 'short_title', 'slug', 'status']);
        $guide->save();

        if ($dirty) {
            ActivityLog::record('gear.guide.updated', "Updated guide {$guide->title}", $guide, $guide->short_title, $changes ?: null);
        }

        return redirect()->route('admin.gear.guides.edit', $guide)->with('status', $dirty ? 'Guide saved.' : 'Nothing to change.');
    }

    public function destroy(PaddleGuide $guide): RedirectResponse
    {
        $guide->delete();
        ActivityLog::record('gear.guide.deleted', "Deleted guide {$guide->title}", subjectLabel: $guide->short_title);

        return redirect()->route('admin.gear.guides')->with('status', "Deleted {$guide->short_title}.");
    }

    public function storeItem(Request $request, PaddleGuide $guide): RedirectResponse
    {
        $data = $this->itemData($request, 'newItem', $guide);
        $guide->items()->create([...$data, 'position' => (int) $guide->items()->max('position') + 1]);
        $guide->touch();

        return redirect()->to(route('admin.gear.guides.edit', $guide).'#items')->with('status', 'Paddle added to the guide.');
    }

    public function updateItem(Request $request, PaddleGuide $guide, PaddleGuideItem $item): RedirectResponse
    {
        abort_unless($item->paddle_guide_id === $guide->id, 404);
        $item->update($this->itemData($request, "item{$item->id}", $guide, $item));
        $guide->touch();

        return redirect()->to(route('admin.gear.guides.edit', $guide).'#item-'.$item->id)->with('status', 'Saved.');
    }

    /** Swaps the paddle with the one above or below it. */
    public function moveItem(Request $request, PaddleGuide $guide, PaddleGuideItem $item): RedirectResponse
    {
        abort_unless($item->paddle_guide_id === $guide->id, 404);
        $items = $guide->items()->get()->values();
        $from = $items->search(fn ($other) => $other->is($item));
        $to = $from + ($request->input('direction') === 'up' ? -1 : 1);

        if (isset($items[$to])) {
            [$items[$from], $items[$to]] = [$items[$to], $items[$from]];
            // Renumber the lot, so positions stay 1, 2, 3... even after deletes.
            $items->each(fn ($other, $i) => $other->update(['position' => $i + 1]));
            $guide->touch();
        }

        return redirect()->to(route('admin.gear.guides.edit', $guide).'#items');
    }

    public function destroyItem(PaddleGuide $guide, PaddleGuideItem $item): RedirectResponse
    {
        abort_unless($item->paddle_guide_id === $guide->id, 404);
        $item->delete();
        $guide->touch();

        return redirect()->to(route('admin.gear.guides.edit', $guide).'#items')->with('status', 'Paddle taken out of the guide.');
    }

    private function formData(PaddleGuide $guide): array
    {
        return [
            'guide' => $guide,
            'paddles' => Paddle::with('brand')->get()
                ->mapWithKeys(fn (Paddle $paddle) => [$paddle->id => $paddle->fullName().($paddle->isPublished() ? '' : ' (draft)')])
                ->sort()->all(),
        ];
    }

    private function fill(Request $request, PaddleGuide $guide): void
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'short_title' => ['required', 'string', 'max:80'],
            'slug' => ['nullable', 'string', 'max:140', 'alpha_dash', Rule::unique('paddle_guides', 'slug')->ignore($guide->id)],
            'status' => ['required', Rule::in(array_keys(Paddle::STATUSES))],
            'standfirst' => ['nullable', 'string', 'max:500'],
            'intro' => ['nullable', 'string', 'max:10000'],
            'method' => ['nullable', 'string', 'max:5000'],
            'closing_title' => ['nullable', 'string', 'max:255'],
            'closing' => ['nullable', 'string', 'max:10000'],
            'faqs' => ['nullable', 'string', 'max:10000'],
        ]);

        if ($data['status'] !== ($guide->status ?? 'draft') && ! $request->user()->can('gear.publish')) {
            abort(403, 'You can’t publish or unpublish guides.');
        }

        $guide->fill([
            ...collect($data)->except(['slug', 'faqs'])->all(),
            'faqs' => PaddleController::faqs($data['faqs'] ?? null),
            'updated_by' => $request->user()->id,
        ]);
        if (! empty($data['slug'])) {
            $guide->slug = $data['slug'];
        }
        if ($guide->status === 'published' && ! $guide->published_at) {
            $guide->published_at = now();
        }
    }

    private function itemData(Request $request, string $bag, PaddleGuide $guide, ?PaddleGuideItem $item = null): array
    {
        return $request->validateWithBag($bag, [
            'paddle_id' => ['required', 'exists:paddles,id', Rule::unique('paddle_guide_items')->where('paddle_guide_id', $guide->id)->ignore($item?->id)],
            'label' => ['required', 'string', 'max:120'],
            'writeup' => ['nullable', 'string', 'max:5000'],
        ], ['paddle_id.unique' => 'That paddle is already in this guide.']) + ['writeup' => null];
    }
}
