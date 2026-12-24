{{-- Up to three listed coaches and a call for coaches to list themselves. --}}
<section class="site-wrap py-8 sm:py-20" aria-labelledby="coaches-h">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <x-home.heading id="coaches-h" eyebrow="Learn" :title="page_text('home.coaches_title')" />
        <a href="{{ route('explore.coaches') }}" class="site-link inline-flex items-center gap-1.5">See coaches near you <x-icon name="arrow-right" class="size-4" /></a>
    </div>

    <ul class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ($coaches as $coach)
            <li class="site-card group relative flex flex-col p-5 transition hover:shadow-[0_12px_32px_rgb(15_27_45/0.14)]">
                {{-- Their photo, or initials on a court until they add one. --}}
                <div class="relative grid h-40 place-items-center overflow-hidden rounded-xl bg-court-soft" aria-hidden="true">
                    <div class="absolute inset-x-0 top-1/2 border-t-2 border-white"></div>
                    <div class="absolute inset-y-0 left-1/2 border-l-2 border-white"></div>
                    @if ($coach->photoUrl())
                        <img src="{{ $coach->photoUrl() }}" alt="" loading="lazy" class="relative size-28 rounded-full object-cover shadow">
                    @else
                        <span class="relative grid size-20 place-items-center rounded-full bg-white font-display text-2xl font-bold text-court shadow sm:text-3xl">{{ $coach->initials() }}</span>
                    @endif
                </div>
                <h3 class="mt-4 font-display text-xl leading-[23px] font-semibold sm:text-2xl sm:leading-7">
                    <a href="{{ route('explore.coach', $coach) }}" class="text-court no-underline after:absolute after:inset-0 group-hover:underline">{{ $coach->name() }}</a>
                </h3>
                <p class="mt-1 text-muted">{{ $coach->location() ?: 'Australia' }}</p>
                <div class="mt-3 flex flex-wrap gap-1.5">
                    @foreach ($coach->levels ?? [] as $level)
                        <x-site.level :level="$level" class="min-h-7 px-2.5 text-sm" />
                    @endforeach
                </div>
                <div class="mt-auto pt-4">
                    @if ($coach->showsJuniors())
                        <p class="flex items-center gap-1.5 font-bold text-gum-text"><x-icon name="shield-check" class="size-5" /> WWCC checked</p>
                    @endif
                    @if ($from = $coach->fromPrice())
                        <p class="mt-1.5 font-bold text-court">From {{ \App\Models\ClubSession::dollars($from['cents']) }} {{ $from['unit'] === 'hr' ? 'an hour' : 'a person' }}</p>
                    @endif
                </div>
            </li>
        @endforeach

        <li class="flex flex-col rounded-xl bg-court p-6 text-white">
            <h3 class="font-display text-[26px] leading-[29px] font-bold sm:text-[32px] sm:leading-9">{{ page_text('home.coach_box_title') }}</h3>
            <p class="mt-3 text-base leading-[25px] text-white/90 sm:text-lg sm:leading-7">{{ page_text('home.coach_box_text') }}</p>
            <a href="{{ route('coaches.join') }}" class="site-btn mt-6 border-white bg-white text-court hover:bg-court-soft lg:mt-auto">List yourself as a coach</a>
        </li>
    </ul>
</section>
