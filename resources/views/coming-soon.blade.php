{{-- "Coming soon" for a menu page that isn't built yet (ComingSoonController). --}}
<x-site :title="$title.': coming soon'" :description="$summary" :noindex="true"
    :breadcrumbs="[['Home', route('home')], [$title, route('soon', $page)]]" layout="soon">
    <x-block name="hero" label="Coming soon heading">
    <section class="bg-court text-white" aria-labelledby="soon-h">
        <div class="site-wrap grid items-center gap-8 py-8 sm:gap-12 sm:py-16 lg:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]">
            <div>
                <p class="font-display text-[15px] font-semibold tracking-[.09em] text-[#c9d8f4] uppercase">Coming soon</p>
                <h1 id="soon-h" class="mt-2 font-display text-3xl leading-[35px] font-bold sm:text-5xl sm:leading-[52px]">{{ $title }}</h1>
                <p class="mt-4 max-w-[36em] text-base leading-[25px] text-court-soft sm:text-lg sm:leading-7">{{ $summary }}</p>
                <p class="mt-2 max-w-[36em] text-base leading-[25px] text-court-soft sm:text-lg sm:leading-7">We’re building this page now. In the meantime, these will help you get on court.</p>
                <div class="mt-6 flex flex-wrap gap-3">
                    <a href="{{ route('play') }}" class="site-btn-ball min-h-14 px-6 text-base sm:text-lg">Find play near you</a>
                    <a href="{{ route('home') }}" class="site-btn min-h-14 border-2 border-white/75 px-6 text-base text-white hover:bg-white/10 sm:text-lg">Back to home</a>
                </div>
            </div>
            <div class="hidden lg:block" aria-hidden="true">
                <svg viewBox="0 0 360 240" class="block h-auto w-full"><rect x="6" y="6" width="348" height="228" rx="20" fill="#5DC293"/><rect x="34" y="34" width="292" height="172" rx="6" fill="#163B7A"/><g stroke="#fff" stroke-width="4"><line x1="180" y1="34" x2="180" y2="206"/><line x1="138" y1="34" x2="138" y2="206"/><line x1="222" y1="34" x2="222" y2="206"/><line x1="34" y1="120" x2="138" y2="120"/><line x1="222" y1="120" x2="326" y2="120"/></g><circle cx="276" cy="78" r="12" fill="#FFC93C"/></svg>
            </div>
        </div>
    </section>
    </x-block>

    <x-block name="ready" label="Ready now links">
    <section class="site-wrap py-8 sm:py-14" aria-labelledby="meantime-h">
        <h2 id="meantime-h" class="venue-h2">Ready now</h2>
        <ul class="mt-5 grid gap-4 sm:grid-cols-3">
            @foreach ([
                [route('explore.venues'), 'Courts and venues', 'Where to play, with courts, prices and how to book.'],
                [route('explore.clubs'), 'Clubs', 'Clubs near you, their sessions, levels and fees.'],
                [route('explore.coaches'), 'Coaches', 'Coaches by area and level, for lessons and clinics.'],
            ] as [$href, $label, $text])
                <li>
                    <a href="{{ $href }}" class="block h-full rounded-xl border border-line bg-white p-5 text-navy no-underline hover:border-court">
                        <span class="font-display text-[19px] leading-[24px] font-bold text-court sm:text-[22px] sm:leading-7">{{ $label }}</span>
                        <span class="mt-1 block text-muted">{{ $text }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </section>
    </x-block>
</x-site>
