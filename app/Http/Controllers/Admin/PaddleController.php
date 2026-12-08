<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Club;
use App\Models\Paddle;
use App\Models\PaddleBrand;
use App\Models\PaddlePrice;
use App\Models\PaddleShop;
use App\Support\Articles\Images;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Gear > Paddles: the review pages, their specs and scores, and where each one is sold. */
class PaddleController extends Controller implements HasMiddleware
{
    /** Plain fields saved as typed (or empty). */
    private const TEXT = ['name', 'summary', 'intro', 'review', 'who_uses', 'colours', 'core_detail', 'face_detail', 'approvals'];

    /** Text areas that hold one item per line. */
    public const LISTS = ['pros' => 'Good', 'cons' => 'Not so good', 'good_for' => 'Great for you if', 'look_elsewhere' => 'Look elsewhere if'];

    public static function middleware(): array
    {
        return [
            new Middleware('permission:gear.view', only: ['index']),
            new Middleware('permission:gear.update', only: ['create', 'store', 'edit', 'update', 'storePrice', 'updatePrice', 'destroyPrice']),
            new Middleware('permission:gear.delete', only: ['destroy']),
        ];
    }

    public function index(Request $request): View
    {
        $search = $request->string('search')->trim()->value() ?: null;
        $status = array_key_exists((string) $request->query('status'), Paddle::STATUSES) ? $request->query('status') : null;
        $brand = $request->integer('brand') ?: null;

        return view('admin.gear.paddles.index', [
            'paddles' => Paddle::with('brand')->withCount('prices')
                ->when($search, fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereLike('name', "%{$search}%")
                    ->orWhereHas('brand', fn (Builder $query) => $query->whereLike('name', "%{$search}%"))))
                ->when($status, fn (Builder $query) => $query->where('status', $status))
                ->when($brand, fn (Builder $query) => $query->where('brand_id', $brand))
                ->orderBy('name')->paginate(25)->withQueryString(),
            'filters' => compact('search', 'status', 'brand'),
            'brands' => PaddleBrand::orderBy('name')->pluck('name', 'id')->all(),
            'stats' => [
                'total' => Paddle::count(),
                'published' => Paddle::published()->count(),
                'unpriced' => Paddle::doesntHave('prices')->count(),
            ],
        ]);
    }

    public function create(): View
    {
        return view('admin.gear.paddles.form', $this->formData(new Paddle(['status' => 'draft'])));
    }

    public function store(Request $request): RedirectResponse
    {
        $paddle = new Paddle(['updated_by' => $request->user()->id]);
        $this->fill($request, $paddle);
        $paddle->save();

        ActivityLog::record('paddle.created', "Added paddle {$paddle->fullName()}", $paddle, $paddle->fullName());

        return redirect()->route('admin.gear.paddles.edit', $paddle)->with('status', 'Paddle added. Add where it’s sold below.');
    }

    public function edit(Paddle $paddle): View
    {
        $paddle->load(['brand', 'prices' => fn ($query) => $query->with('shop')->orderBy('price_cents')]);

        return view('admin.gear.paddles.form', $this->formData($paddle));
    }

    public function update(Request $request, Paddle $paddle): RedirectResponse
    {
        $this->fill($request, $paddle);
        $paddle->updated_by = $request->user()->id;
        $changes = ActivityLog::diff($paddle, ['name', 'brand_id', 'status', 'slug', 'rrp_cents', 'score_power', 'score_control', 'score_spin', 'score_hand_speed', 'score_forgiveness']);
        $dirty = $paddle->isDirty();
        $paddle->save();

        if ($dirty) {
            ActivityLog::record('paddle.updated', "Updated paddle {$paddle->fullName()}", $paddle, $paddle->fullName(), $changes ?: null);
        }

        return redirect()->route('admin.gear.paddles.edit', $paddle)->with('status', $dirty ? 'Paddle saved.' : 'Nothing to change.');
    }

    public function destroy(Paddle $paddle): RedirectResponse
    {
        $name = $paddle->fullName();
        if ($paddle->guideItems()->exists()) {
            return back()->with('error', "{$name} is in a best-paddles guide. Take it out of the guide first.");
        }

        Images::delete($paddle->image);
        foreach ($paddle->gallery ?? [] as $path) {
            Images::delete($path);
        }
        $paddle->delete();

        ActivityLog::record('paddle.deleted', "Deleted paddle {$name}", subjectLabel: $name);

        return redirect()->route('admin.gear.paddles')->with('status', "Deleted {$name}.");
    }

    public function storePrice(Request $request, Paddle $paddle): RedirectResponse
    {
        $data = $this->priceData($request, $paddle);
        $price = $paddle->prices()->create($data);

        ActivityLog::record('paddle.price', "Added {$price->shop->name} price for {$paddle->fullName()}", $paddle, $paddle->fullName());

        return redirect()->to(route('admin.gear.paddles.edit', $paddle).'#prices')->with('status', 'Price added.');
    }

    public function updatePrice(Request $request, Paddle $paddle, PaddlePrice $price): RedirectResponse
    {
        abort_unless($price->paddle_id === $paddle->id, 404);
        $price->update($this->priceData($request, $paddle, $price));

        ActivityLog::record('paddle.price', "Updated {$price->shop->name} price for {$paddle->fullName()}", $paddle, $paddle->fullName());

        return redirect()->to(route('admin.gear.paddles.edit', $paddle).'#prices')->with('status', 'Price saved.');
    }

    public function destroyPrice(Paddle $paddle, PaddlePrice $price): RedirectResponse
    {
        abort_unless($price->paddle_id === $paddle->id, 404);
        $price->delete();

        return redirect()->to(route('admin.gear.paddles.edit', $paddle).'#prices')->with('status', 'Price removed.');
    }

    private function formData(Paddle $paddle): array
    {
        return [
            'paddle' => $paddle,
            'brands' => PaddleBrand::orderBy('name')->pluck('name', 'id')->all(),
            'shops' => PaddleShop::orderBy('name')->get(),
            'suggested' => $paddle->suggestedScores(),
        ];
    }

    private function fill(Request $request, Paddle $paddle): void
    {
        $data = $request->validate([
            'brand_id' => ['required', 'exists:paddle_brands,id'],
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:140', 'alpha_dash', Rule::unique('paddles', 'slug')->ignore($paddle->id)],
            'status' => ['required', Rule::in(array_keys(Paddle::STATUSES))],
            'summary' => ['nullable', 'string', 'max:255'],
            'intro' => ['nullable', 'string', 'max:1000'],
            'levels' => ['nullable', 'array'],
            'levels.*' => [Rule::in(array_keys(Club::LEVELS))],
            'shape' => ['nullable', Rule::in(array_keys(Paddle::SHAPES))],
            'core_type' => ['nullable', Rule::in(array_keys(Paddle::CORE_TYPES))],
            'face' => ['nullable', Rule::in(array_keys(Paddle::FACES))],
            'weight_g' => ['nullable', 'integer', 'between:150,320'],
            'weight_tolerance_g' => ['nullable', 'integer', 'between:0,30'],
            'core_mm' => ['nullable', 'numeric', 'between:8,25'],
            'length_in' => ['nullable', 'numeric', 'between:12,18'],
            'width_in' => ['nullable', 'numeric', 'between:6,9'],
            'handle_in' => ['nullable', 'numeric', 'between:3,7'],
            'grip_in' => ['nullable', 'numeric', 'between:3,5'],
            'swing_weight' => ['nullable', 'integer', 'between:80,150'],
            'twist_weight' => ['nullable', 'numeric', 'between:3,10'],
            'rrp' => ['nullable', 'numeric', 'min:0', 'max:2000'],
            'usap_approved' => ['nullable', 'boolean'],
            'cover_included' => ['nullable', 'boolean'],
            'elbow_friendly' => ['nullable', 'boolean'],
            'colours' => ['nullable', 'string', 'max:255'],
            'core_detail' => ['nullable', 'string', 'max:120'],
            'face_detail' => ['nullable', 'string', 'max:120'],
            'approvals' => ['nullable', 'string', 'max:255'],
            'review' => ['nullable', 'string', 'max:20000'],
            'who_uses' => ['nullable', 'string', 'max:5000'],
            'faqs' => ['nullable', 'string', 'max:10000'],
            ...collect(self::LISTS)->mapWithKeys(fn ($label, $field) => [$field => ['nullable', 'string', 'max:3000']])->all(),
            ...collect(Paddle::SCORES)->mapWithKeys(fn ($names, $key) => ["score_{$key}" => ['nullable', 'numeric', 'between:1,10']])->all(),
            'image' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:8192'],
            'remove_image' => ['nullable', 'boolean'],
            'gallery_add' => ['nullable', 'array', 'max:6'],
            'gallery_add.*' => ['image', 'mimes:png,jpg,jpeg,webp', 'max:8192'],
            'gallery_remove' => ['nullable', 'array'],
        ]);

        // Only someone who can publish may put a paddle live or take it down.
        if ($data['status'] !== ($paddle->status ?? 'draft') && ! $request->user()->can('gear.publish')) {
            abort(403, 'You can’t publish or unpublish paddles.');
        }

        foreach (self::TEXT as $field) {
            $paddle->{$field} = $data[$field] ?? null;
        }
        foreach (['brand_id', 'status', 'shape', 'core_type', 'face', 'weight_g', 'weight_tolerance_g', 'core_mm', 'length_in', 'width_in', 'handle_in', 'grip_in', 'swing_weight', 'twist_weight'] as $field) {
            $paddle->{$field} = $data[$field] ?? null;
        }
        // Approval and elbow are yes/no filters in the finder; the cover can be unknown.
        $paddle->usap_approved = (bool) ($data['usap_approved'] ?? false);
        $paddle->elbow_friendly = (bool) ($data['elbow_friendly'] ?? false);
        $paddle->cover_included = isset($data['cover_included']) ? (bool) $data['cover_included'] : null;
        // Left blank, a new paddle gets one from its name and an existing one keeps its address.
        if (! empty($data['slug'])) {
            $paddle->slug = $data['slug'];
        }
        $paddle->levels = array_values($data['levels'] ?? []);
        $paddle->rrp_cents = isset($data['rrp']) ? (int) round($data['rrp'] * 100) : null;
        foreach (self::LISTS as $field => $label) {
            $paddle->{$field} = self::lines($data[$field] ?? null);
        }
        $paddle->faqs = self::faqs($data['faqs'] ?? null);

        // A score left blank takes the one worked out from the specs.
        $suggested = $paddle->suggestedScores();
        foreach (Paddle::SCORES as $key => $names) {
            $paddle->{"score_{$key}"} = $data["score_{$key}"] ?? $suggested[$key];
        }

        if ($paddle->status === 'published' && ! $paddle->published_at) {
            $paddle->published_at = now();
        }

        $this->saveImages($request, $paddle);
    }

    private function saveImages(Request $request, Paddle $paddle): void
    {
        if ($request->boolean('remove_image') || $request->hasFile('image')) {
            Images::delete($paddle->image);
            $paddle->image = null;
        }
        if ($request->hasFile('image')) {
            $paddle->image = Images::store($request->file('image'), 'paddle');
        }

        $remove = (array) $request->input('gallery_remove', []);
        $gallery = array_values(array_filter($paddle->gallery ?? [], function (string $path) use ($remove) {
            if (in_array($path, $remove, true)) {
                Images::delete($path);

                return false;
            }

            return true;
        }));
        foreach ($request->file('gallery_add', []) as $file) {
            $gallery[] = Images::store($file, 'paddle');
        }
        $paddle->gallery = $gallery ?: null;
    }

    private function priceData(Request $request, Paddle $paddle, ?PaddlePrice $price = null): array
    {
        $data = $request->validateWithBag('price', [
            'shop_id' => ['required', 'exists:paddle_shops,id', Rule::unique('paddle_prices')->where('paddle_id', $paddle->id)->ignore($price?->id)],
            'price' => ['required', 'numeric', 'min:1', 'max:2000'],
            'url' => ['required', 'url', 'max:500'],
            'in_stock' => ['nullable', 'boolean'],
            'on_sale' => ['nullable', 'boolean'],
            'checked_at' => ['nullable', 'date'],
        ], ['shop_id.unique' => 'This paddle already has a price from that shop. Change that one instead.']);

        return [
            'shop_id' => $data['shop_id'],
            'price_cents' => (int) round($data['price'] * 100),
            'url' => $data['url'],
            'in_stock' => (bool) ($data['in_stock'] ?? false),
            'on_sale' => (bool) ($data['on_sale'] ?? false),
            'checked_at' => $data['checked_at'] ?? now()->toDateString(),
        ];
    }

    /** One item per line; blank lines dropped. */
    public static function lines(?string $text): ?array
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $text))));

        return $lines ?: null;
    }

    /** Question on the first line, answer below it, a blank line between each pair. */
    public static function faqs(?string $text): ?array
    {
        $faqs = [];
        foreach (preg_split('/\R\s*\R/', trim((string) $text)) as $block) {
            $lines = array_map('trim', preg_split('/\R/', trim($block)));
            $question = array_shift($lines);
            $answer = trim(implode("\n", $lines));
            if ($question && $answer) {
                $faqs[] = ['question' => $question, 'answer' => $answer];
            }
        }

        return $faqs ?: null;
    }

    /** The reverse of faqs(), to put back in the text area. */
    public static function faqText(?array $faqs): string
    {
        return collect($faqs ?? [])->map(fn (array $faq) => $faq['question']."\n".$faq['answer'])->implode("\n\n");
    }
}
