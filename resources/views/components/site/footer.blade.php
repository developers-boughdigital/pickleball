{{--
    The public site footer (TDC013 in the Narrandjeri venue page design), shared by
    every public page. A page that isn't built yet links to its "Coming soon" page.
--}}
@php
    $soon = fn (string $page) => route('soon', $page);
    // rescue: the footer is on every public page, so a database that isn't migrated yet mustn't break it.
    $guides = rescue(fn () => \App\Models\Article::live()->exists(), false, report: false) ? route('university') : $soon('guides');

    $columns = [
        'Play' => [
            'Courts' => route('explore.venues'),
            'Sessions' => $soon('sessions'),
            'Calendar' => $soon('calendar'),
            'Find my level' => $soon('find-my-level'),
        ],
        'Clubs and coaches' => [
            'Clubs' => route('explore.clubs'),
            'Coaches' => route('explore.coaches'),
            // Find the club or venue, then "Claim your page" on its page.
            'Claim your page' => route('home').'#for-clubs',
        ],
        'Learn and gear' => [
            'Guides' => $guides,
            'Rules' => $soon('rules'),
            'Gear' => $soon('gear'),
        ],
        'Help' => [
            'Contact' => $soon('contact'),
            // The "Know a court we're missing?" form on the play page.
            'Report a mistake' => route('play').'#tell-us',
            'Privacy' => $soon('privacy'),
            'Terms' => $soon('terms'),
        ],
    ];
@endphp

<footer class="bg-navy pt-14 pb-8 text-[#d5dde8]">
    <div class="site-wrap">
        <div class="grid grid-cols-2 gap-8 lg:grid-cols-[minmax(0,4fr)_repeat(4,minmax(0,2fr))]">
            <div class="col-span-2 lg:col-span-1">
                <x-site.logo dark />
                <p class="mt-4 font-display text-[22px] leading-7 font-bold text-white">Your home for pickleball.</p>
                <p class="mt-1.5 text-sm">Built in Melbourne by people who play.</p>
            </div>
            @foreach ($columns as $heading => $links)
                <nav aria-label="{{ $heading }}">
                    <h2 class="mb-2.5 font-display text-[15px] font-semibold tracking-[.09em] text-[#9fb3d1] uppercase">{{ $heading }}</h2>
                    <ul class="grid gap-1.5">
                        @foreach ($links as $label => $href)
                            <li><a href="{{ $href }}" class="text-white no-underline hover:underline">{{ $label }}</a></li>
                        @endforeach
                    </ul>
                </nav>
            @endforeach
        </div>
        <div class="mt-10 flex flex-wrap justify-between gap-3 border-t border-[#2a3a55] pt-5 text-sm text-[#9fb3d1]">
            <span>&copy; {{ date('Y') }} {{ config('app.name') }}</span>
            <span>Venue data from Pickleball Australia’s places to play list and club websites, checked by our team.</span>
        </div>
    </div>
</footer>
