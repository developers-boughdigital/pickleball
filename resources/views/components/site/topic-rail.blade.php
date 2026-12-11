{{-- A single row of topics that scrolls sideways instead of wrapping onto several lines.
     Arrows and faded edges show only when there's more to see; the current topic starts in view.
     $items: list of [label, url, current]. --}}
@props(['items', 'label' => 'Topics'])

<nav aria-label="{{ $label }}" {{ $attributes->class('relative') }}
    x-data="{
        start: false,
        end: false,
        update() {
            const rail = this.$refs.rail;
            this.start = rail.scrollLeft > 4;
            this.end = rail.scrollLeft + rail.clientWidth < rail.scrollWidth - 4;
        },
        go(direction) {
            this.$refs.rail.scrollBy({ left: direction * this.$refs.rail.clientWidth * 0.7, behavior: 'smooth' });
        },
        // Centre the current topic. Again once the web font is in, as the chips grow wider.
        place() {
            const rail = this.$refs.rail;
            const current = rail.querySelector('[aria-current]');
            if (current) rail.scrollLeft = current.offsetLeft - (rail.clientWidth - current.offsetWidth) / 2;
            this.update();
        },
    }"
    x-init="place(); document.fonts?.ready.then(() => place())"
    @resize.window.debounce.150ms="update()">
    <ul x-ref="rail" @scroll.debounce.50ms="update()"
        class="relative -mx-4 flex gap-2 overflow-x-auto px-4 py-1 [scrollbar-width:none] sm:mx-0 sm:px-0.5 [&::-webkit-scrollbar]:hidden">
        @foreach ($items as [$text, $url, $current])
            <li class="shrink-0">
                <a href="{{ $url }}" @if ($current) aria-current="page" @endif @class([
                    'inline-flex h-10 items-center rounded-full px-4 text-[15px] font-semibold whitespace-nowrap no-underline transition',
                    'bg-navy text-white shadow-sm' => $current,
                    'bg-white text-navy ring-1 ring-line hover:text-court-deep hover:ring-court' => ! $current,
                ])>{{ $text }}</a>
            </li>
        @endforeach
    </ul>

    {{-- Faded edges, each with an arrow on bigger screens. Phones swipe. --}}
    <div x-show="start" x-transition.opacity style="display: none"
        class="pointer-events-none absolute inset-y-0 -left-4 flex w-20 items-center bg-gradient-to-r from-surface via-surface/90 to-transparent sm:left-0">
        <button type="button" @click="go(-1)" class="pointer-events-auto hidden size-9 place-items-center rounded-full bg-white text-navy shadow-md ring-1 ring-line hover:text-court sm:grid">
            <x-icon name="chevron-left" class="size-5" /><span class="sr-only">Earlier topics</span>
        </button>
    </div>
    <div x-show="end" x-transition.opacity style="display: none"
        class="pointer-events-none absolute inset-y-0 -right-4 flex w-20 items-center justify-end bg-gradient-to-l from-surface via-surface/90 to-transparent sm:right-0">
        <button type="button" @click="go(1)" class="pointer-events-auto hidden size-9 place-items-center rounded-full bg-white text-navy shadow-md ring-1 ring-line hover:text-court sm:grid">
            <x-icon name="chevron-right" class="size-5" /><span class="sr-only">More topics</span>
        </button>
    </div>
</nav>
