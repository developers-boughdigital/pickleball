{{-- Home page. Kept simple for now; the location and explore pages hold the content. --}}
<x-site title="Pickleball clubs, courts and coaches in Australia" description="Find a pickleball club to join, a court near you or a coach to lift your game. Venues, sessions, levels and fees across Australia." :canonical="route('home')">
    <section class="border-b border-line bg-white">
        <div class="site-wrap flex flex-wrap items-end gap-10 py-12 sm:py-16">
            <div class="min-w-0 flex-[1_1_520px]">
                <p class="font-bold text-gum-text">Pickleball across Australia</p>
                <h1 class="mt-2 font-display text-[40px] leading-[44px] font-bold sm:text-5xl sm:leading-[52px]">Your home for pickleball.</h1>
                <p class="mt-4 max-w-[640px] text-lg leading-7 text-muted">Find a club to play with, a court near you, or a coach to lift your game.</p>
            </div>

            <form method="GET" action="{{ route('play.find') }}" x-data="nearMe" class="flex min-w-0 flex-[1_1_380px] flex-col gap-3 rounded-[20px] bg-white p-6 shadow-[0_12px_32px_rgb(15_27_45/0.14)]">
                <input type="hidden" name="lat" x-ref="lat" disabled>
                <input type="hidden" name="lng" x-ref="lng" disabled>
                <label for="q" class="site-h3">Find a game near you</label>
                <input id="q" name="q" type="search" placeholder="Suburb, postcode or club name" class="site-field">
                <div class="flex flex-wrap gap-3">
                    <button type="button" class="site-btn-outline min-h-14 flex-[1_1_160px]" @click="locate()" :disabled="locating">
                        <span x-text="locating ? 'Finding you…' : 'Use my location'">Use my location</span>
                    </button>
                    <button class="site-btn-ball min-h-14 flex-[1_1_160px] text-lg">Search</button>
                </div>
                <p x-show="problem" x-text="problem" x-cloak class="text-[#b42318]"></p>
            </form>
        </div>
    </section>

    <section class="site-wrap py-16">
        <div class="grid grid-cols-[repeat(auto-fill,minmax(min(260px,100%),1fr))] gap-6">
            @foreach ([
                ['play', 'map-pin', 'Play near you', 'Courts, clubs and sessions by state and suburb.'],
                ['explore.clubs', 'users', 'Clubs', 'Social play, coaching and competition for every level.'],
                ['explore.venues', 'layout-grid', 'Courts and venues', 'Indoor halls and outdoor courts, and how to book.'],
                ['explore.coaches', 'user', 'Coaches', 'Private lessons, small groups and clinics.'],
            ] as [$route, $icon, $label, $text])
                <a href="{{ route($route) }}" class="site-card flex flex-col gap-2 p-6 text-navy no-underline transition hover:shadow-[0_12px_32px_rgb(15_27_45/0.14)]">
                    <span class="grid size-12 place-items-center rounded-xl bg-court-soft text-court"><x-icon :name="$icon" class="size-6" /></span>
                    <span class="site-h3 mt-2 text-court">{{ $label }}</span>
                    <span class="text-muted">{{ $text }}</span>
                </a>
            @endforeach
        </div>
    </section>

    <section class="site-wrap pb-16">
        <div class="flex flex-wrap items-baseline justify-between gap-3">
            <h2 class="site-h2">Popular locations</h2>
            <a href="{{ route('play') }}" class="site-link">All states</a>
        </div>
        <ul class="mt-4 grid grid-cols-[repeat(auto-fill,minmax(min(200px,100%),1fr))] gap-3">
            @forelse ($popular as $row)
                <li>
                    <a href="{{ $row->area->url() }}" class="site-card block px-4 py-3.5 text-navy no-underline transition hover:shadow-[0_12px_32px_rgb(15_27_45/0.14)]">
                        <span class="site-h3 block text-court">Pickleball in {{ $row->area->name() }}</span>
                        <span class="text-muted">{{ $row->area->state }} · {{ $row->venues }} {{ str('venue')->plural($row->venues) }}</span>
                    </a>
                </li>
            @empty
                @foreach (\App\Models\Venue::STATE_NAMES as $code => $name)
                    <li>
                        <a href="{{ \App\Support\Area::make($code)->url() }}" class="site-card block px-4 py-3.5 text-navy no-underline transition hover:shadow-[0_12px_32px_rgb(15_27_45/0.14)]">
                            <span class="site-h3 block text-court">{{ $name }}</span>
                        </a>
                    </li>
                @endforeach
            @endforelse
        </ul>
    </section>

    {{-- For club committees and venue staff: find your listing, then "Claim this listing" on its page. --}}
    <section id="for-clubs" class="site-wrap pb-16">
        <div class="flex flex-wrap items-center justify-between gap-6 rounded-[20px] bg-navy p-8 text-white sm:p-10">
            <div class="max-w-[620px]">
                <h2 class="font-display text-4xl leading-[42px] font-bold">Run a club or a venue?</h2>
                <p class="mt-3 text-lg leading-7 text-[#c9d3e3]">
                    Your club or courts may already be listed. Claim the listing for free to keep your sessions, fees, prices and contacts up to date.
                    Our team checks every claim by hand.
                </p>
            </div>
            <div class="flex flex-wrap gap-3">
                <a href="{{ route('explore.clubs') }}" class="site-btn-ball min-h-14 px-6 text-lg">Find your club</a>
                <a href="{{ route('explore.venues') }}" class="site-btn min-h-14 border-2 border-white px-6 text-lg text-white hover:bg-white/10">Find your venue</a>
            </div>
        </div>
    </section>
</x-site>
