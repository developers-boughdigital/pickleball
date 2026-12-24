{{-- Coach card, row form (design module TDC029): the whole row opens the profile, where players book or enquire. --}}
@php
    use App\Models\Club;
    use App\Models\Coach;
    use App\Models\Venue;

    $dot = [
        'new' => 'before:bg-level-new', 'beginner' => 'before:bg-level-beginner', 'intermediate' => 'before:bg-level-intermediate',
        'advanced' => 'before:bg-level-advanced', 'open' => 'before:bg-level-open',
    ];
    // Lowest to highest of the levels they teach: "Beginner to Advanced".
    $levels = array_values(array_intersect(array_keys(Club::LEVELS), $coach->levels ?? []));
    $range = $levels ? array_unique([reset($levels), end($levels)]) : [];
    $kinds = collect($coach->lessonKinds())->map(fn (string $kind) => Coach::LESSON_KINDS[$kind][0]);
    $kinds = $kinds->isEmpty() ? null : $kinds->map(fn (string $label, int $i) => $i ? mb_strtolower($label) : $label)->implode(', ');
    $from = $coach->fromPrice();
    $dollars = fn (int $cents) => '$'.number_format($cents / 100, $cents % 100 ? 2 : 0);
    $accreditation = $coach->accreditation && $coach->accreditation !== 'unaccredited' ? $coach->accreditationLabel() : null;
    $where = $coach->suburb ?: (Venue::STATE_NAMES[$coach->state] ?? null);
    $ring = 'shadow-[0_0_0_3px_#fff,0_0_0_5px_var(--color-gum)]';
@endphp

<a href="{{ route('explore.coach', [$coach, ...($drafts ? ['drafts' => 1] : [])]) }}"
    class="group grid grid-cols-[52px_minmax(0,1fr)] items-start gap-3.5 border-b border-line py-[18px] text-navy no-underline sm:grid-cols-[72px_minmax(0,1fr)_auto] sm:items-center sm:gap-5">
    @if ($coach->photoUrl())
        <img src="{{ $coach->photoUrl() }}" alt="" loading="lazy" class="size-[52px] rounded-full object-cover sm:size-[72px] {{ $ring }}">
    @else
        <span aria-hidden="true" class="grid size-[52px] place-items-center rounded-full bg-court-soft font-display text-base font-bold text-court sm:size-[72px] sm:text-2xl {{ $ring }}">{{ $coach->initials() }}</span>
    @endif

    <div class="min-w-0">
        <h3 class="font-display text-[19px] leading-6 font-bold group-hover:underline group-hover:underline-offset-4 sm:text-[22px] sm:leading-7">{{ $coach->name() }}</h3>
        @if ($accreditation || $where)
            <p class="mt-0.5 text-muted">{{ collect([$accreditation, $where])->filter()->implode(' · ') }}</p>
        @endif
        <div class="mt-2 flex flex-wrap items-center gap-x-3.5 gap-y-1.5 text-sm">
            @if ($range)
                <span class="inline-flex flex-wrap items-center gap-2">
                    @foreach ($range as $level)
                        @unless ($loop->first) to @endunless
                        <span class="inline-flex items-center gap-1.5 font-bold before:size-2.5 before:rounded-full {{ $dot[$level] }}">{{ Club::LEVELS[$level] }}</span>
                    @endforeach
                </span>
            @else
                <span class="font-bold text-[#b45309]">Levels not confirmed</span>
            @endif
            @if ($kinds)
                <span>{{ $kinds }}</span>
            @endif
            @if ($coach->showsJuniors())
                <span class="font-bold text-gum-text">Juniors · WWCC sighted</span>
            @endif
        </div>
    </div>

    <div class="col-start-2 flex flex-wrap items-center gap-3 sm:col-start-auto sm:grid sm:justify-items-end sm:gap-2 sm:text-right">
        @if ($coach->km !== null)
            <span class="font-display text-[19px] leading-[24px] font-bold tabular-nums sm:text-[28px] sm:leading-7">{{ number_format($coach->km, 1) }}<small class="ml-0.5 text-base text-muted">km</small></span>
        @endif
        <span class="text-sm text-muted">
            @if ($from)
                from {{ $dollars($from['cents']) }} {{ $from['unit'] === 'hr' ? 'an hour' : 'a person' }}
            @else
                Ask for prices
            @endif
        </span>
        <span class="site-btn-primary mt-1 min-h-11 px-[18px] text-base">Send an enquiry</span>
    </div>
</a>
