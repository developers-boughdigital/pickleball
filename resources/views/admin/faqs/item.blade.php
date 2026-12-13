{{--
    One question in a list, with its edit form. Needs $faq, $context ("section", "pages" or "search"),
    $scope (what up/down moves it among; null for no arrows), $first, $last and $groupName (pages => their name).
--}}
@php
    use App\Models\Faq;

    $id = "{$context}-faq-{$faq->id}";
    $prefix = "{$id}-";
    $others = array_values(array_diff($faq->pages ?? [], [Faq::FAQ_PAGE]));
    $section = $faq->topic ? Faq::topicName($faq->topic) : (in_array(Faq::FAQ_PAGE, $faq->pages ?? [], true) ? Faq::topicName(null) : null);
    $mode = $context === 'pages' || ($context === 'search' && ! $section) ? 'pages' : 'section';
@endphp

<li id="{{ $id }}" x-data="{ editing: @js(old('form') === $prefix) }" class="scroll-mt-24 px-4 py-3">
    <div x-show="! editing" class="flex items-start gap-3">
        @can('faqs.update')
            @if ($scope)
                <div class="flex shrink-0 flex-col pt-0.5">
                    @foreach (['up', 'down'] as $direction)
                        <form method="POST" action="{{ route('admin.faqs.move', $faq) }}">
                            @csrf
                            <input type="hidden" name="direction" value="{{ $direction }}">
                            <input type="hidden" name="scope" value="{{ $scope }}">
                            <input type="hidden" name="anchor" value="{{ $id }}">
                            <button @disabled($direction === 'up' ? $first : $last) class="grid h-4 w-6 place-items-center rounded text-muted hover:bg-surface hover:text-navy disabled:opacity-25" title="Move {{ $direction }}">
                                <span @class(['grid', 'rotate-180' => $direction === 'up'])><x-icon name="chevron-down" class="size-4" /></span>
                                <span class="sr-only">Move {{ $direction }}</span>
                            </button>
                        </form>
                    @endforeach
                </div>
            @endif
        @endcan

        <div class="min-w-0 flex-1 space-y-1">
            <p class="flex flex-wrap items-center gap-2">
                <span @class(['font-bold', 'text-muted' => ! $faq->published])>{{ $faq->question }}</span>
                @unless ($faq->published) <span class="badge-pending">Hidden</span> @endunless
                @if ($faq->isAutoFilled()) <span class="badge-muted" title="Words in {braces} are filled in by each Find play page">Auto-filled</span> @endif
            </p>
            <p class="line-clamp-2 text-sm text-muted">{{ $faq->answer }}</p>
            <p class="flex flex-wrap gap-1.5 pt-0.5 text-xs">
                @if ($section && $context !== 'section')
                    <span class="badge-success">FAQs page: {{ $section }}</span>
                @endif
                @if ($others && $context !== 'pages')
                    <span class="badge-muted" title="{{ implode(', ', $others) }}">{{ $context === 'section' ? 'Also at the bottom of' : 'Bottom of' }}: {{ $groupName(implode("\n", $others)) }}</span>
                @endif
                @if ($faq->link_url && $section)
                    <span class="badge-muted" title="{{ $faq->link_url }}"><x-icon name="link" class="size-3" /> {{ $faq->link_label ?: 'Read the full guide' }}</span>
                @endif
            </p>
        </div>

        <div class="flex shrink-0 gap-1.5">
            @can('faqs.update')
                <button type="button" @click="editing = true" class="icon-btn-edit" title="Edit">
                    <x-icon name="pencil" class="size-4" /><span class="sr-only">Edit</span>
                </button>
            @endcan
            @can('faqs.delete')
                <form method="POST" action="{{ route('admin.faqs.destroy', $faq) }}" @submit="confirm('Delete this question? It comes off every page it\'s on.') || $event.preventDefault()">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="anchor" value="{{ $anchor }}">
                    <button class="icon-btn-delete" title="Delete"><x-icon name="trash" class="size-4" /><span class="sr-only">Delete</span></button>
                </form>
            @endcan
        </div>
    </div>

    @can('faqs.update')
        <form x-show="editing" x-cloak method="POST" action="{{ route('admin.faqs.update', $faq) }}" class="space-y-3 rounded-xl bg-surface/60 p-3 ring-1 ring-line">
            @csrf
            @method('PUT')
            @include('admin.faqs.form', ['anchor' => $id])
            <div class="flex gap-2">
                <button class="btn-gold">Save</button>
                <button type="button" @click="editing = false" class="btn-outline">Cancel</button>
            </div>
        </form>
    @endcan
</li>
