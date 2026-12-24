{{-- For club volunteers, with a way through to the full For clubs page. --}}
@php
    $steps = [
        ['Check in', 'Players scan the door QR code.'],
        ['Fill the courts', 'Games set up by level, rotated fairly.'],
        ['Enter scores', 'Big buttons, made for a noisy hall.'],
        ['Close the night', 'Attendance and takings in one summary.'],
    ];
@endphp

<section id="for-clubs" class="scroll-mt-24 bg-court-soft" aria-labelledby="for-clubs-h">
    <div class="site-wrap grid items-center gap-8 py-8 sm:gap-10 sm:py-20 lg:grid-cols-2 lg:gap-14">
        <div>
            <x-home.heading id="for-clubs-h" :eyebrow="page_text('home.owners_eyebrow')" :title="page_text('home.owners_title')" :intro="page_text('home.owners_text')" />

            <ol class="mt-6 grid gap-3 sm:grid-cols-2">
                @foreach ($steps as [$step, $what])
                    <li class="flex gap-4 rounded-xl bg-white p-4 sm:p-5">
                        <b class="font-display text-[24px] leading-[24px] text-court sm:text-[28px] sm:leading-7">{{ $loop->iteration }}</b>
                        <span><b class="block">{{ $step }}</b><span class="text-muted">{{ $what }}</span></span>
                    </li>
                @endforeach
            </ol>

            <div class="mt-6 flex flex-wrap gap-3">
                <a href="{{ route('explore.clubs') }}" class="site-btn-primary min-h-12 px-6">{{ page_text('home.owners_club_button') }}</a>
                <a href="{{ route('explore.venues') }}" class="site-btn-outline min-h-12 px-6">{{ page_text('home.owners_venue_button') }}</a>
            </div>
            <p class="mt-3 text-muted">Find your listing, then choose “Claim this listing” on its page. We check every claim by hand.</p>
            <p class="mt-2"><a href="{{ route('clubs.home') }}" class="site-link">More for clubs and venues →</a></p>
        </div>

        @include('home.partials.court-board')
    </div>
</section>
