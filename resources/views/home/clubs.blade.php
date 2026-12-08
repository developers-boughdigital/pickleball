{{-- For club volunteers. The "For clubs" link in the header jumps here. --}}
@php
    $steps = [
        ['Check in', 'Players scan the door QR code.'],
        ['Fill the courts', 'Games set up by level, rotated fairly.'],
        ['Enter scores', 'Big buttons, made for a noisy hall.'],
        ['Close the night', 'Attendance and takings in one summary.'],
    ];
    // An example night for the court board picture: court, level, and the pairs with their scores.
    $courts = [
        ['Court 1', 'intermediate', [['Ann and Raj', 9], ['Lee and Mo', 7]]],
        ['Court 2', 'intermediate', [['Jo and Sue', 4], ['Tom and Bec', 6]]],
        ['Court 3', 'beginner', [['Kim and Pat', 2], ['Al and Viv', 3]]],
        ['Court 4', 'new', [['Come and try group', null], ['Coach on court', null]]],
    ];
@endphp

<section id="for-clubs" class="scroll-mt-24 bg-court-soft" aria-labelledby="for-clubs-h">
    <div class="site-wrap grid items-center gap-10 py-14 sm:py-20 lg:grid-cols-2 lg:gap-14">
        <div>
            <x-home.heading id="for-clubs-h" :eyebrow="page_text('home.owners_eyebrow')" :title="page_text('home.owners_title')" :intro="page_text('home.owners_text')" />

            <ol class="mt-6 grid gap-3 sm:grid-cols-2">
                @foreach ($steps as [$step, $what])
                    <li class="flex gap-4 rounded-xl bg-white p-4 sm:p-5">
                        <b class="font-display text-[28px] leading-7 text-court">{{ $loop->iteration }}</b>
                        <span><b class="block">{{ $step }}</b><span class="text-muted">{{ $what }}</span></span>
                    </li>
                @endforeach
            </ol>

            <div class="mt-6 flex flex-wrap gap-3">
                <a href="{{ route('explore.clubs') }}" class="site-btn-primary min-h-12 px-6">{{ page_text('home.owners_club_button') }}</a>
                <a href="{{ route('explore.venues') }}" class="site-btn-outline min-h-12 px-6">{{ page_text('home.owners_venue_button') }}</a>
            </div>
            <p class="mt-3 text-muted">Find your listing, then choose “Claim this listing” on its page. We check every claim by hand.</p>
        </div>

        {{-- An iPad showing the court board. A picture of the idea, so screen readers get one line. --}}
        <figure class="rounded-[28px] bg-navy p-3 shadow-[0_20px_48px_rgb(15_27_45/0.25)] sm:p-4" role="img" aria-label="Example: a club night court board on an iPad, with scores for each court">
            <div class="rounded-[18px] bg-surface p-4 sm:p-5" aria-hidden="true">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <b class="font-display text-xl leading-6 sm:text-[22px]">Tuesday social · Court board</b>
                    <span class="rounded-full bg-gum px-3 py-0.5 font-bold text-navy">32 checked in</span>
                </div>
                <div class="mt-4 grid grid-cols-2 gap-2.5">
                    @foreach ($courts as [$court, $level, $pairs])
                        <div class="bg-level-{{ $level }} rounded-xl p-3 text-white">
                            <b class="block text-sm sm:text-base">{{ $court }} · {{ \App\Models\Club::LEVELS[$level] }}</b>
                            @foreach ($pairs as [$pair, $score])
                                <div class="mt-2 flex items-center justify-between gap-2 text-sm font-bold sm:text-base">
                                    <span>{{ $pair }}</span>
                                    @if ($score !== null) <span class="font-display text-[26px] leading-7">{{ $score }}</span> @endif
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
                <b class="mt-4 block">Next up</b>
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach (['Di', 'Hamish', 'Ngaio', 'Craig', 'Wen'] as $name)
                        <span class="rounded-full bg-gum-soft px-3 py-1 font-bold text-gum-text">{{ $name }}</span>
                    @endforeach
                </div>
            </div>
        </figure>
    </div>
</section>
