@php
    use App\Http\Controllers\Admin\PaddleController;
    use App\Models\Club;
    use App\Models\Paddle;

    $editing = $paddle->exists;
    $value = fn (string $field) => old($field, $paddle->getAttribute($field));
    $lines = fn (string $field) => old($field, implode("\n", $paddle->getAttribute($field) ?? []));
    $levels = old('levels', $paddle->levels ?? []);
    $rrp = old('rrp', $paddle->rrp_cents === null ? null : number_format($paddle->rrp_cents / 100, 2, '.', ''));
    $canPublish = auth()->user()->can('gear.publish');
    $textarea = 'field h-auto w-full py-2';
@endphp

<x-admin.layout :title="$editing ? 'Edit '.$paddle->fullName() : 'Add paddle'" :breadcrumb="['Gear', 'Paddles', $editing ? $paddle->fullName() : 'Add paddle']">
    <a href="{{ route('admin.gear.paddles') }}" class="inline-flex items-center gap-1 text-sm text-muted hover:text-ink-950">
        <x-icon name="chevron-left" class="size-4" /> Paddles
    </a>

    @if ($brands === [])
        <div class="card mt-3 p-4">
            <p class="font-bold">Add the brand first.</p>
            <p class="mt-1 text-muted">Every paddle belongs to a brand. <a href="{{ route('admin.gear.brands') }}" class="font-bold text-court underline">Go to Brands and shops</a>.</p>
        </div>
    @else
    <form method="POST" enctype="multipart/form-data"
        action="{{ $editing ? route('admin.gear.paddles.update', $paddle) : route('admin.gear.paddles.store') }}"
        x-data="{ dirty: false, name: @js($value('name') ?? '') }" @input="dirty = true" @change="dirty = true" class="mt-3 space-y-3">
        @csrf
        @if ($editing) @method('PUT') @endif

        <x-admin.form-heading icon="target">
            <h1 class="truncate font-display text-2xl leading-7 font-bold sm:text-[28px] sm:leading-8" x-text="name || 'New paddle'">{{ $paddle->name ?: 'New paddle' }}</h1>
            <p class="truncate text-sm text-muted">
                @if ($editing)
                    <a href="{{ $paddle->url() }}" target="_blank" class="font-mono hover:underline">/gear/paddles/{{ $paddle->slug }}</a>
                    · {{ $paddle->isPublished() ? 'Published' : 'Draft: only the gear team can open it' }}
                @else
                    New paddles start as drafts. Save it, then add where it’s sold.
                @endif
            </p>
        </x-admin.form-heading>

        <section class="card p-3 sm:p-4">
            <h2 class="mb-3 font-display text-lg leading-6 font-bold">Paddle</h2>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <x-admin.field-select name="brand_id" label="Brand" :options="$brands" :selected="$value('brand_id')" placeholder="Choose" required />
                <x-admin.input name="name" label="Name (without the brand)" :value="$value('name')" x-model="name" required maxlength="120" placeholder="The model name only" />
                <x-admin.input name="slug" label="Web address" :value="$value('slug')" maxlength="140" class="font-mono" :hint="$editing ? 'Changing it breaks old links.' : 'Leave blank to make one from the name.'" optional />
                <div>
                    <x-admin.field-select name="status" label="Status" :options="Paddle::STATUSES" :selected="$value('status')" :placeholder="false" :disabled="! $canPublish" />
                    @unless ($canPublish)
                        <input type="hidden" name="status" value="{{ $value('status') }}">
                        <p class="mt-1 text-xs text-muted">Someone with publish rights puts it live.</p>
                    @endunless
                </div>
                <div class="sm:col-span-2 xl:col-span-4">
                    <x-admin.input name="summary" label="One-line summary" :value="$value('summary')" maxlength="255" placeholder="A light, forgiving paddle with soft touch at the kitchen." hint="Shown in results and lists." />
                </div>
                <div class="sm:col-span-2 xl:col-span-4">
                    <label for="intro" class="mb-1 block text-sm font-bold text-navy">Intro</label>
                    <textarea id="intro" name="intro" rows="3" maxlength="1000" class="{{ $textarea }}" placeholder="Two or three sentences at the top of the review.">{{ $value('intro') }}</textarea>
                    @error('intro') <p class="mt-1 text-xs font-bold text-[#b42318]">{{ $message }}</p> @enderror
                </div>
                <fieldset class="sm:col-span-2 xl:col-span-4">
                    <legend class="mb-1 text-sm font-bold text-navy">Levels it suits</legend>
                    <div class="flex flex-wrap gap-2">
                        @foreach (Club::LEVELS as $key => $label)
                            <label class="flex items-center gap-2 rounded-md border border-line-strong bg-white px-2.5 py-1.5 text-sm">
                                <input type="checkbox" name="levels[]" value="{{ $key }}" @checked(in_array($key, $levels)) class="accent-brand-500"> {{ $label }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            </div>
        </section>

        <section class="card p-3 sm:p-4">
            <h2 class="mb-3 font-display text-lg leading-6 font-bold">Specs</h2>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <x-admin.field-select name="shape" label="Shape" :options="collect(Paddle::SHAPES)->map(fn ($s) => $s[0])->all()" :selected="$value('shape')" />
                <x-admin.field-select name="face" label="Face" :options="Paddle::FACES" :selected="$value('face')" />
                <x-admin.field-select name="core_type" label="Core type" :options="Paddle::CORE_TYPES" :selected="$value('core_type')" />
                <x-admin.input name="core_mm" label="Core thickness (mm)" type="number" step="0.1" :value="$value('core_mm')" placeholder="16" />
                <x-admin.input name="weight_g" label="Weight (g)" type="number" :value="$value('weight_g')" placeholder="224" />
                <x-admin.input name="weight_tolerance_g" label="Weight ± (g)" type="number" :value="$value('weight_tolerance_g')" placeholder="7" optional />
                <x-admin.input name="swing_weight" label="Swing weight" type="number" :value="$value('swing_weight')" placeholder="112" optional />
                <x-admin.input name="twist_weight" label="Twist weight" type="number" step="0.01" :value="$value('twist_weight')" placeholder="6.4" optional />
                <x-admin.input name="length_in" label="Length (in)" type="number" step="0.01" :value="$value('length_in')" placeholder="16.5" />
                <x-admin.input name="width_in" label="Width (in)" type="number" step="0.01" :value="$value('width_in')" placeholder="7.5" />
                <x-admin.input name="handle_in" label="Handle length (in)" type="number" step="0.01" :value="$value('handle_in')" placeholder="5.25" />
                <x-admin.input name="grip_in" label="Grip size (in)" type="number" step="0.01" :value="$value('grip_in')" placeholder="4.25" />
                <x-admin.input name="core_detail" label="Core, in the brand’s words" :value="$value('core_detail')" maxlength="120" placeholder="Reactive honeycomb polymer" optional />
                <x-admin.input name="face_detail" label="Face, in the brand’s words" :value="$value('face_detail')" maxlength="120" placeholder="Carbon friction surface" optional />
                <x-admin.input name="approvals" label="Approval" :value="$value('approvals')" maxlength="255" placeholder="USAP approved" optional />
                <x-admin.input name="colours" label="Colours" :value="$value('colours')" maxlength="255" placeholder="Black, blue" optional />
                <x-admin.input name="rrp" label="RRP (AUD, inc GST)" type="number" step="0.01" :value="$rrp" placeholder="99.99" />
            </div>
            <div class="mt-3 grid gap-2 sm:grid-cols-3">
                @foreach (['usap_approved' => 'USA Pickleball approved', 'elbow_friendly' => 'Easy on the elbow (finder filter)'] as $field => $label)
                    <label class="flex min-h-9 items-center gap-2 rounded-md border border-line-strong bg-white px-2.5 text-sm font-bold">
                        <input type="hidden" name="{{ $field }}" value="0">
                        <input type="checkbox" name="{{ $field }}" value="1" @checked(old($field, $paddle->getAttribute($field))) class="accent-brand-500"> {{ $label }}
                    </label>
                @endforeach
                <x-admin.yes-no name="cover_included" label="Cover included" :value="old('cover_included', $paddle->cover_included)" />
            </div>
        </section>

        <section class="card p-3 sm:p-4">
            <h2 class="font-display text-lg leading-6 font-bold">Scores out of 10</h2>
            <p class="mb-3 text-sm text-muted">Leave a score blank to use the one worked out from the specs (shown under each box once the specs are saved). Change it after playing the paddle.</p>
            <div class="grid gap-3 sm:grid-cols-3 xl:grid-cols-5">
                @foreach (Paddle::SCORES as $key => [$label])
                    <x-admin.input :name="'score_'.$key" :label="$label" type="number" step="0.5" min="1" max="10" :value="$value('score_'.$key)"
                        :hint="$suggested[$key] !== null ? 'From the specs: '.Paddle::score($suggested[$key]) : null" />
                @endforeach
            </div>
        </section>

        <section class="card p-3 sm:p-4">
            <h2 class="font-display text-lg leading-6 font-bold">Review</h2>
            <p class="mb-3 text-sm text-muted">One item per line in the lists. A blank line in the review starts a new paragraph.</p>
            <div class="grid gap-3 md:grid-cols-2">
                @foreach (PaddleController::LISTS as $field => $label)
                    <div>
                        <label for="{{ $field }}" class="mb-1 block text-sm font-bold text-navy">{{ $label }}</label>
                        <textarea id="{{ $field }}" name="{{ $field }}" rows="4" maxlength="3000" class="{{ $textarea }}">{{ $lines($field) }}</textarea>
                        @error($field) <p class="mt-1 text-xs font-bold text-[#b42318]">{{ $message }}</p> @enderror
                    </div>
                @endforeach
                <div class="md:col-span-2">
                    <label for="review" class="mb-1 block text-sm font-bold text-navy">Our review</label>
                    <textarea id="review" name="review" rows="10" maxlength="20000" class="{{ $textarea }}">{{ $value('review') }}</textarea>
                    @error('review') <p class="mt-1 text-xs font-bold text-[#b42318]">{{ $message }}</p> @enderror
                </div>
                <div class="md:col-span-2">
                    <label for="who_uses" class="mb-1 block text-sm font-bold text-navy">Who uses it <span class="font-normal text-muted">(pros, coaches, clubs)</span></label>
                    <textarea id="who_uses" name="who_uses" rows="3" maxlength="5000" class="{{ $textarea }}">{{ $value('who_uses') }}</textarea>
                </div>
                <div class="md:col-span-2">
                    <label for="faqs" class="mb-1 block text-sm font-bold text-navy">Questions and answers</label>
                    <textarea id="faqs" name="faqs" rows="6" maxlength="10000" class="{{ $textarea }}" placeholder="Is it good for beginners?&#10;Yes. It’s light and forgiving…&#10;&#10;Does it come with a cover?&#10;No.">{{ old('faqs', PaddleController::faqText($paddle->faqs)) }}</textarea>
                    <p class="mt-1 text-xs text-muted">Question on the first line, answer under it, a blank line between each. Players’ answered questions are added below these.</p>
                </div>
            </div>
        </section>

        <section class="card p-3 sm:p-4">
            <h2 class="mb-3 font-display text-lg leading-6 font-bold">Photos</h2>
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <p class="mb-1 text-sm font-bold text-navy">Main photo</p>
                    @if ($paddle->image)
                        <div class="mb-2 flex items-center gap-3">
                            <img src="{{ asset($paddle->image) }}" alt="" class="h-24 w-20 rounded-md bg-surface object-contain">
                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="remove_image" value="1" class="accent-red-600"> Remove</label>
                        </div>
                    @endif
                    <input type="file" name="image" accept="image/png,image/jpeg,image/webp" class="text-sm">
                    <p class="mt-1 text-xs text-muted">A cut-out on white or transparent works best. Saved as WebP.</p>
                    @error('image') <p class="mt-1 text-xs font-bold text-[#b42318]">{{ $message }}</p> @enderror
                </div>
                <div>
                    <p class="mb-1 text-sm font-bold text-navy">More photos</p>
                    @if ($paddle->gallery)
                        <div class="mb-2 flex flex-wrap gap-3">
                            @foreach ($paddle->gallery as $path)
                                <label class="flex flex-col items-center gap-1 text-xs">
                                    <img src="{{ asset($path) }}" alt="" class="h-20 w-16 rounded-md bg-surface object-contain">
                                    <span><input type="checkbox" name="gallery_remove[]" value="{{ $path }}" class="accent-red-600"> Remove</span>
                                </label>
                            @endforeach
                        </div>
                    @endif
                    <input type="file" name="gallery_add[]" multiple accept="image/png,image/jpeg,image/webp" class="text-sm">
                    @error('gallery_add.*') <p class="mt-1 text-xs font-bold text-[#b42318]">{{ $message }}</p> @enderror
                </div>
            </div>
        </section>

        <x-admin.form-actions>
            <a href="{{ route('admin.gear.paddles') }}" class="btn-outline">Cancel</a>
            <button class="btn-gold"><x-icon name="check" class="size-4" /> {{ $editing ? 'Save changes' : 'Add paddle' }}</button>
        </x-admin.form-actions>
    </form>
    @endif

    @if ($editing)
        @php($priceError = fn (string $field) => $errors->price->first($field))
        <section id="prices" class="card mt-3 scroll-mt-20 p-3 sm:p-4">
            <h2 class="font-display text-lg leading-6 font-bold">Where it’s sold</h2>
            <p class="mb-3 text-sm text-muted">Australian shops and brand stores only, prices in AUD with GST. The cheapest in-stock price shows first; on a tie the brand’s own store wins.</p>
            @if ($errors->price->any())
                <p class="mb-3 rounded-md bg-red-50 px-3 py-2 text-sm font-bold text-[#b42318]">{{ $errors->price->first() }}</p>
            @endif

            @if ($shops->isEmpty())
                <p class="text-muted">No shops yet. <a href="{{ route('admin.gear.brands') }}#shops" class="font-bold text-court underline">Add a shop</a> first.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[860px] text-left text-sm">
                        <thead class="text-muted">
                            <tr><th class="py-1.5 pr-2">Shop</th><th class="px-2">Price</th><th class="px-2">Link to the paddle</th><th class="px-2">In stock</th><th class="px-2">On sale</th><th class="px-2">Checked</th><th></th></tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($paddle->prices as $price)
                                <tr>
                                    <td class="py-2 pr-2 font-bold">{{ $price->shop->name }}
                                        @if ($price->isBrandStore()) <span class="badge-gold ml-1">Brand store</span> @endif
                                    </td>
                                    <td colspan="5" class="px-2">
                                        <form id="price-{{ $price->id }}" method="POST" action="{{ route('admin.gear.paddles.prices.update', [$paddle, $price]) }}" class="grid grid-cols-[7rem_minmax(0,1fr)_5rem_5rem_9rem] items-center gap-2">
                                            @csrf
                                            @method('PUT')
                                            <input type="hidden" name="shop_id" value="{{ $price->shop_id }}">
                                            <input name="price" type="number" step="0.01" min="1" value="{{ number_format($price->price_cents / 100, 2, '.', '') }}" class="field w-full" aria-label="Price">
                                            <input name="url" type="url" value="{{ $price->url }}" class="field w-full" aria-label="Link">
                                            <label class="flex items-center gap-1.5"><input type="hidden" name="in_stock" value="0"><input type="checkbox" name="in_stock" value="1" @checked($price->in_stock) class="accent-brand-500"> Yes</label>
                                            <label class="flex items-center gap-1.5"><input type="hidden" name="on_sale" value="0"><input type="checkbox" name="on_sale" value="1" @checked($price->on_sale) class="accent-brand-500"> Yes</label>
                                            <input name="checked_at" type="date" value="{{ $price->checked_at?->format('Y-m-d') }}" class="field w-full" aria-label="Date checked">
                                        </form>
                                    </td>
                                    <td class="py-2 pl-2">
                                        <div class="flex justify-end gap-1.5">
                                            <button form="price-{{ $price->id }}" class="btn-outline">Save</button>
                                            <form method="POST" action="{{ route('admin.gear.paddles.prices.destroy', [$paddle, $price]) }}" @submit="confirm('Remove this price?') || $event.preventDefault()">
                                                @csrf
                                                @method('DELETE')
                                                <button class="icon-btn-delete" title="Remove"><x-icon name="trash" class="size-4" /><span class="sr-only">Remove {{ $price->shop->name }} price</span></button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <form method="POST" action="{{ route('admin.gear.paddles.prices.store', $paddle) }}" class="mt-3 grid items-end gap-2 rounded-lg bg-surface p-3 sm:grid-cols-2 xl:grid-cols-[12rem_7rem_minmax(0,1fr)_auto_auto_9rem_auto]">
                    @csrf
                    <x-admin.field-select name="shop_id" label="Shop" :options="$shops->pluck('name', 'id')->all()" :selected="old('shop_id')" placeholder="Choose" />
                    <div><label for="new-price" class="mb-1 block text-sm font-bold text-navy">Price</label><input id="new-price" name="price" type="number" step="0.01" min="1" value="{{ old('price') }}" class="field w-full" placeholder="99.99"></div>
                    <div><label for="new-url" class="mb-1 block text-sm font-bold text-navy">Link to the paddle</label><input id="new-url" name="url" type="url" value="{{ old('url') }}" class="field w-full" placeholder="https://"></div>
                    <label class="flex h-9 items-center gap-1.5 text-sm"><input type="checkbox" name="in_stock" value="1" checked class="accent-brand-500"> In stock</label>
                    <label class="flex h-9 items-center gap-1.5 text-sm"><input type="checkbox" name="on_sale" value="1" class="accent-brand-500"> On sale</label>
                    <div><label for="new-checked" class="mb-1 block text-sm font-bold text-navy">Checked</label><input id="new-checked" name="checked_at" type="date" value="{{ old('checked_at', now()->format('Y-m-d')) }}" class="field w-full"></div>
                    <button class="btn-gold"><x-icon name="plus" class="size-4" /> Add price</button>
                </form>
            @endif
        </section>
    @endif
</x-admin.layout>
