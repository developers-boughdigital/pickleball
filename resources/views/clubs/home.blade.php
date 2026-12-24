{{-- For clubs: how a club or venue finds and claims its page, what it can change once it's theirs, and Club Night to come. --}}
@php
    $steps = [
        ['Find your page', 'Search for your club or venue and open its page. Many clubs and courts are already listed.'],
        ['Choose “Claim this listing”', 'Tell us your role and how we can check it: an email at your club’s own domain, or a committee page that lists you.'],
        ['We check it by hand', 'A real person looks at every claim. We email you once it’s decided.'],
        ['Keep it up to date', 'Edit your page from your account whenever things change. Your changes go live as soon as you save.'],
    ];
    $changes = [
        'Clubs' => [
            ['pencil', 'About your club', 'A short description for search results and a longer one for your page.'],
            ['clock', 'Session times', 'When and where you play, as players will read it.'],
            ['dollar-sign', 'Fees', 'Casual and membership fees, concessions and trial sessions.'],
            ['users', 'Who it suits', 'The levels you cater for, and whether beginners, juniors, seniors and come-and-try players are welcome.'],
            ['mail', 'Contact details', 'Email, phone, website, Facebook and Instagram.'],
        ],
        'Venues' => [
            ['layout-grid', 'Your courts', 'How many, indoor or outdoor, the surface and the court lines.'],
            ['dollar-sign', 'Prices and hours', 'Court hire, peak and off-peak rates and your opening hours.'],
            ['check', 'Facilities', 'Lights, cover, nets, toilets, parking, paddle hire and more, so players know what to expect.'],
            ['phone', 'Contact details', 'Phone and website.'],
        ],
    ];
@endphp

{{-- faqs-in-page: the questions sit above the closing panel, not in the layout's own block at the foot. --}}
<x-site title="For clubs and venues" description="Run a pickleball club or venue? Claim your page for free and keep your session times, fees and contact details right for players."
    :canonical="route('clubs.home')" :faqs-in-page="true">

    <section class="bg-court text-white" aria-labelledby="for-clubs-h">
        <div class="site-wrap grid items-center gap-8 py-8 sm:gap-10 sm:py-16 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)] lg:gap-14">
            <div class="min-w-0">
                <p class="font-bold text-ball">For clubs and venues</p>
                <h1 id="for-clubs-h" class="mt-2 font-display text-[30px] leading-[33px] font-bold sm:text-[56px] sm:leading-[60px]">Run a club or venue? Make your page your own.</h1>
                <p class="mt-4 max-w-[60ch] text-base leading-[25px] text-court-soft sm:text-lg sm:leading-7">
                    Players use {{ config('app.name') }} to find somewhere to play. Claim your club or venue page so the session times, fees and contact details they see are right.
                </p>

                <div class="mt-7 flex flex-wrap items-center gap-3">
                    @if ($roles->isNotEmpty())
                        {{-- The account page, not the editor: hosts and treasurers have a role but can't edit. --}}
                        <a href="{{ route('account') }}" class="site-btn-ball min-h-14 px-7 text-base sm:text-lg">Your listings</a>
                        <span class="text-court-soft">You look after {{ $roles->pluck('listing.name')->unique()->implode(', ') }}</span>
                    @else
                        <a href="{{ route('explore.clubs') }}" class="site-btn-ball min-h-14 px-7 text-base sm:text-lg">Claim your club</a>
                        <a href="{{ route('explore.venues') }}" class="site-btn min-h-14 border-white px-7 text-base text-white hover:bg-white hover:text-court sm:text-lg">Claim your venue</a>
                    @endif
                </div>
                @guest
                    <p class="mt-4 text-court-soft">
                        Already look after a page? <a href="{{ route('login') }}" data-reload class="font-bold text-white underline underline-offset-4 hover:text-ball">Sign in</a> to edit it.
                    </p>
                @endguest
            </div>

            {{-- Straight to the listing: the explore pages take the same "q" search. --}}
            <form method="GET" action="{{ route('explore.clubs') }}" x-data="{ kind: 'clubs' }"
                :action="kind === 'clubs' ? @js(route('explore.clubs')) : @js(route('explore.venues'))"
                class="rounded-[24px] bg-white p-5 text-navy shadow-[0_20px_48px_rgb(15_27_45/0.30)] sm:p-6" role="search" aria-labelledby="find-h">
                <h2 id="find-h" class="font-display text-xl leading-[23px] font-bold sm:text-2xl sm:leading-7">Find your page</h2>
                <fieldset class="mt-4">
                    <legend class="sr-only">What are you looking for?</legend>
                    <div class="flex flex-wrap gap-2">
                        <label class="site-chip has-checked:border-court has-checked:bg-court-soft">
                            <input type="radio" value="clubs" x-model="kind" checked class="size-5 accent-court"> A club
                        </label>
                        <label class="site-chip has-checked:border-court has-checked:bg-court-soft">
                            <input type="radio" value="venues" x-model="kind" class="size-5 accent-court"> A venue
                        </label>
                    </div>
                </fieldset>
                <label for="find-q" class="mt-4 block font-bold">Name, suburb or postcode</label>
                <div class="mt-1.5 flex flex-wrap gap-2">
                    <input id="find-q" type="search" name="q" class="site-field min-w-0 flex-[1_1_200px]" :placeholder="kind === 'clubs' ? 'Club name, suburb or postcode' : 'Venue name, suburb or postcode'">
                    <button type="submit" class="site-btn-primary min-h-12 px-6"><x-icon name="search" class="size-5" /> Search</button>
                </div>
                <p class="mt-3 text-muted">Open your page, then choose “Claim this listing”.</p>
            </form>
        </div>
    </section>

    <section class="site-wrap py-8 sm:py-16" aria-labelledby="how-h">
        <h2 id="how-h" class="font-display text-[26px] leading-[29px] font-bold sm:text-[32px] sm:leading-9">How claiming works</h2>
        <ol class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($steps as [$step, $what])
                <li class="site-card flex gap-4 p-5">
                    <b class="font-display text-[26px] leading-[26px] text-court sm:text-[32px] sm:leading-8">{{ $loop->iteration }}</b>
                    <span><b class="block text-base sm:text-lg">{{ $step }}</b><span class="text-muted">{{ $what }}</span></span>
                </li>
            @endforeach
        </ol>
    </section>

    <section class="bg-court-soft" aria-labelledby="change-h">
        <div class="site-wrap py-8 sm:py-16">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h2 id="change-h" class="font-display text-[26px] leading-[29px] font-bold sm:text-[32px] sm:leading-9">What you can change</h2>
                    <p class="mt-1 text-base text-muted sm:text-lg">Once your claim is approved, it’s all in your account under “Listings you manage”.</p>
                </div>
                @if ($roles->isNotEmpty())
                    <a href="{{ route('account') }}" class="site-btn-primary min-h-12 px-6">Your listings</a>
                @endif
            </div>
            <div class="mt-6 grid gap-6 lg:grid-cols-2">
                @foreach ($changes as $heading => $items)
                    <div>
                        <h3 class="site-h3">{{ $heading }}</h3>
                        <ul class="mt-3 grid gap-3">
                            @foreach ($items as [$icon, $title, $text])
                                <li class="flex gap-4 rounded-xl bg-white p-4">
                                    <span class="grid size-11 shrink-0 place-items-center rounded-full bg-court text-white"><x-icon :name="$icon" class="size-5" /></span>
                                    <span><b class="block">{{ $title }}</b><span class="text-muted">{{ $text }}</span></span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <section class="site-wrap grid items-center gap-8 py-8 sm:gap-10 sm:py-16 lg:grid-cols-2 lg:gap-14" aria-labelledby="club-night-h">
        <div>
            <p class="inline-block rounded-full bg-ball-soft px-3 py-0.5 font-bold text-navy">Coming soon</p>
            <h2 id="club-night-h" class="mt-3 font-display text-[26px] leading-[29px] font-bold sm:text-[32px] sm:leading-9">Club Night: run the whole night from one iPad</h2>
            <p class="mt-2 text-base text-muted sm:text-lg">No more whiteboards, paddle stacks and cash tins. Players check in at the door, games are set up by level and rotated fairly, and scores go in with big buttons made for a noisy hall.</p>
            <p class="mt-3 text-muted">Claim your club page now and you’ll be first in line when it’s ready.</p>
        </div>

        @include('home.partials.court-board')
    </section>

    <section class="bg-court-soft">
        <div class="site-wrap py-8 sm:py-16">
            {{-- Edited in Content > FAQs, on the page "for-clubs". --}}
            <x-site.faq-cards title="Questions clubs ask" class="mb-8 sm:mb-10" />

            @if ($roles->isEmpty())
                <div class="mt-8 sm:mt-10 flex flex-wrap items-center justify-between gap-6 rounded-[20px] bg-gum-soft p-6 sm:p-8">
                    <div class="min-w-0 flex-[1_1_360px]">
                        <h2 class="site-h2">Ready to look after your page?</h2>
                        <p class="mt-2">It’s free, and you can update it whenever things change.</p>
                    </div>
                    <div class="flex flex-wrap gap-3">
                        <a href="{{ route('explore.clubs') }}" class="site-btn-primary min-h-14 text-base sm:text-lg">Find your club</a>
                        <a href="{{ route('explore.venues') }}" class="site-btn-outline min-h-14 text-base sm:text-lg">Find your venue</a>
                    </div>
                </div>
            @endif
        </div>
    </section>
</x-site>
