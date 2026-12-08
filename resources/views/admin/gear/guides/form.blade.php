@php
    use App\Http\Controllers\Admin\PaddleController;
    use App\Models\Paddle;

    $editing = $guide->exists;
    $value = fn (string $field) => old($field, $guide->getAttribute($field));
    $canPublish = auth()->user()->can('gear.publish');
    $textarea = 'field h-auto w-full py-2';
    $areas = [
        'standfirst' => ['Standfirst', 2, 500, 'One or two sentences under the title.'],
        'intro' => ['Introduction', 6, 10000, 'Who the list is for and what “budget” means here. 150 to 250 words.'],
        'method' => ['How we picked and scored these', 4, 5000, 'Leave blank to use the standard text.'],
        'closing' => ['Closing section', 6, 10000, 'Buying tips, 200 to 300 words.'],
    ];
@endphp

<x-admin.layout :title="$editing ? 'Edit '.$guide->short_title : 'Add guide'" :breadcrumb="['Gear', 'Best paddles', $editing ? $guide->short_title : 'Add guide']">
    <a href="{{ route('admin.gear.guides') }}" class="inline-flex items-center gap-1 text-sm text-muted hover:text-ink-950">
        <x-icon name="chevron-left" class="size-4" /> Best paddles
    </a>

    <form method="POST" action="{{ $editing ? route('admin.gear.guides.update', $guide) : route('admin.gear.guides.store') }}"
        x-data="{ dirty: false, title: @js($value('title') ?? '') }" @input="dirty = true" @change="dirty = true" class="mt-3 space-y-3">
        @csrf
        @if ($editing) @method('PUT') @endif

        <x-admin.form-heading icon="star">
            <h1 class="truncate font-display text-2xl leading-7 font-bold sm:text-[28px] sm:leading-8" x-text="title || 'New guide'">{{ $guide->title ?: 'New guide' }}</h1>
            <p class="truncate text-sm text-muted">
                @if ($editing)
                    <a href="{{ $guide->url() }}" target="_blank" class="font-mono hover:underline">/gear/best/{{ $guide->slug }}</a> · {{ $guide->status === 'published' ? 'Published' : 'Draft' }}
                @else
                    Save it, then add its paddles in order.
                @endif
            </p>
        </x-admin.form-heading>

        <section class="card p-3 sm:p-4">
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <div class="sm:col-span-2">
                    <x-admin.input name="title" label="Title" :value="$value('title')" x-model="title" required maxlength="255" placeholder="Top 8 paddles for a beginner pickleball player on a budget" />
                </div>
                <x-admin.input name="short_title" label="Short title" :value="$value('short_title')" required maxlength="80" placeholder="Beginners on a budget" hint="For the breadcrumb and web address." />
                <div>
                    <x-admin.field-select name="status" label="Status" :options="Paddle::STATUSES" :selected="$value('status')" :placeholder="false" :disabled="! $canPublish" />
                    @unless ($canPublish) <input type="hidden" name="status" value="{{ $value('status') }}"> @endunless
                </div>
                <x-admin.input name="slug" label="Web address" :value="$value('slug')" maxlength="140" class="font-mono" :hint="$editing ? 'Changing it breaks old links.' : 'Leave blank to make one from the short title.'" optional />
                <x-admin.input name="closing_title" label="Closing heading" :value="$value('closing_title')" maxlength="255" placeholder="Buying tips for your first proper paddle" optional />
                @foreach ($areas as $field => [$label, $rows, $max, $hint])
                    <div class="sm:col-span-2 xl:col-span-4">
                        <label for="{{ $field }}" class="mb-1 block text-sm font-bold text-navy">{{ $label }}</label>
                        <textarea id="{{ $field }}" name="{{ $field }}" rows="{{ $rows }}" maxlength="{{ $max }}" class="{{ $textarea }}">{{ $value($field) }}</textarea>
                        @error($field) <p class="mt-1 text-xs font-bold text-[#b42318]">{{ $message }}</p> @else <p class="mt-1 text-xs text-muted">{{ $hint }}</p> @enderror
                    </div>
                @endforeach
                <div class="sm:col-span-2 xl:col-span-4">
                    <label for="faqs" class="mb-1 block text-sm font-bold text-navy">Questions</label>
                    <textarea id="faqs" name="faqs" rows="6" maxlength="10000" class="{{ $textarea }}">{{ old('faqs', PaddleController::faqText($guide->faqs)) }}</textarea>
                    <p class="mt-1 text-xs text-muted">3 to 5 questions. Question on the first line, answer under it, a blank line between each.</p>
                </div>
            </div>
        </section>

        <x-admin.form-actions>
            <a href="{{ route('admin.gear.guides') }}" class="btn-outline">Cancel</a>
            <button class="btn-gold"><x-icon name="check" class="size-4" /> {{ $editing ? 'Save changes' : 'Add guide' }}</button>
        </x-admin.form-actions>
    </form>

    @if ($editing)
        <section id="items" class="card mt-3 scroll-mt-20 p-3 sm:p-4">
            <h2 class="font-display text-lg leading-6 font-bold">Paddles in this guide</h2>
            <p class="mb-3 text-sm text-muted">In order, best first. The first four show in the Quick picks table. Draft paddles only show in your preview.</p>

            <ol class="space-y-3">
                @foreach ($guide->items as $item)
                    @php($bag = $errors->getBag("item{$item->id}"))
                    <li id="item-{{ $item->id }}" class="flex scroll-mt-20 gap-3 rounded-lg border border-line p-3">
                        <div class="flex shrink-0 flex-col items-center gap-1">
                            <span class="grid size-8 place-items-center rounded-full bg-navy font-bold text-white">{{ $loop->iteration }}</span>
                            @foreach (['up', 'down'] as $direction)
                                <form method="POST" action="{{ route('admin.gear.guides.items.move', [$guide, $item]) }}">
                                    @csrf
                                    <input type="hidden" name="direction" value="{{ $direction }}">
                                    <button @disabled($direction === 'up' ? $loop->parent->first : $loop->parent->last) class="grid h-5 w-7 place-items-center rounded text-muted hover:bg-surface disabled:opacity-25" title="Move {{ $direction }}">
                                        <span @class(['grid', 'rotate-180' => $direction === 'up'])><x-icon name="chevron-down" class="size-4" /></span><span class="sr-only">Move {{ $direction }}</span>
                                    </button>
                                </form>
                            @endforeach
                        </div>
                        <form method="POST" action="{{ route('admin.gear.guides.items.update', [$guide, $item]) }}" class="grid min-w-0 flex-1 gap-2 md:grid-cols-2">
                            @csrf @method('PUT')
                            @include('admin.gear.partials.guide-item-fields', ['item' => $item, 'bag' => $bag, 'key' => "item{$item->id}"])
                            <div class="flex gap-2 md:col-span-2">
                                <button class="btn-outline">Save</button>
                                <button form="remove-{{ $item->id }}" class="btn-quiet text-[#b42318]">Take out</button>
                            </div>
                        </form>
                        <form id="remove-{{ $item->id }}" method="POST" action="{{ route('admin.gear.guides.items.destroy', [$guide, $item]) }}" @submit="confirm('Take this paddle out of the guide?') || $event.preventDefault()" class="hidden">
                            @csrf @method('DELETE')
                        </form>
                    </li>
                @endforeach
            </ol>

            <form method="POST" action="{{ route('admin.gear.guides.items.store', $guide) }}" class="mt-3 grid gap-2 rounded-lg bg-surface p-3 md:grid-cols-2">
                @csrf
                <h3 class="font-bold md:col-span-2">Add a paddle</h3>
                @include('admin.gear.partials.guide-item-fields', ['item' => null, 'bag' => $errors->getBag('newItem'), 'key' => 'newItem'])
                <div class="md:col-span-2"><button class="btn-gold"><x-icon name="plus" class="size-4" /> Add to the guide</button></div>
            </form>
        </section>
    @endif
</x-admin.layout>
