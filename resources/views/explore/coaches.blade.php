@php
    use App\Models\Club;
    use App\Models\Coach;

    $dollars = fn (int $cents) => '$'.number_format($cents / 100, $cents % 100 ? 2 : 0);
    // Accreditations worth filtering on: "Not accredited" isn't something a player looks for.
    $accreditations = array_diff_key(Coach::ACCREDITATIONS, ['unaccredited' => 1]);
    // Same page with one filter value taken out, for the "applied" chips.
    $without = function (string $key, ?string $value = null) {
        $query = request()->query();
        if ($value === null) {
            unset($query[$key]);
        } else {
            $query[$key] = array_values(array_diff((array) ($query[$key] ?? []), [$value]));
        }

        return route('explore.coaches', $query);
    };
    $applied = array_filter([
        ...($near ? [['Within '.$filters['distance'].' km', $without('distance')]] : []),
        ...array_map(fn ($key) => [Club::LEVELS[$key], $without('levels', $key)], $filters['levels']),
        ...array_map(fn ($key) => [Coach::LESSON_KINDS[$key][0], $without('types', $key)], $filters['types']),
        ...($filters['price'] ? [[Coach::PRICES[$filters['price']][0], $without('price')]] : []),
        ...array_map(fn ($key) => [Coach::ACCREDITATIONS[$key], $without('accreditation', $key)], $filters['accreditation']),
        ...($filters['wwcc'] ? [['Coaches juniors', $without('wwcc')]] : []),
    ]);
    // Filtered and searched versions stay out of search results; the plain list is indexed.
    $filtered = $near || $applied || $filters['where'] || $filters['sort'] !== 'best';
    // An empty list is a thin page: it stays out of search until coaches are listed.
    $noindex = $filtered || $coaches->isEmpty();
@endphp

{{-- The coaches are the published ones in Coaches in the admin (see CoachDirectory). --}}
<x-site title="Find a pickleball coach" description="Private lessons, small groups and clinics near you, filtered by your level."
    :canonical="route('explore.coaches')" :noindex="$noindex" page-type="CollectionPage" layout="coaches"
    :breadcrumbs="[['Home', route('home')], ['Play', route('play')], ['Coaches', route('explore.coaches')]]"
    :schema="[\App\Support\Seo\Schema::itemList('Pickleball clubs that offer coaching', $coachingClubs->map(fn ($club) => ['name' => $club->name, 'url' => route('explore.club', $club)]))]">
    <form method="GET" action="{{ route('explore.coaches') }}"
        x-data="nearMe('Try a suburb instead.')"
        @change="$event.target.type !== 'text' && $el.requestSubmit()"
    >
        <input type="hidden" name="lat" x-ref="lat" value="{{ $near['lat'] ?? '' }}">
        <input type="hidden" name="lng" x-ref="lng" value="{{ $near['lng'] ?? '' }}">

        {{-- Hero --}}
        <section class="border-b border-line bg-white">
            <div class="site-wrap pt-6 pb-8">
                <nav aria-label="Breadcrumb" class="flex flex-wrap gap-2 text-muted">
                    <a href="{{ route('home') }}" class="site-link font-normal">Home</a><span aria-hidden="true">›</span>
                    <a href="{{ route('play') }}" class="site-link font-normal">Play</a><span aria-hidden="true">›</span>
                    <span class="font-bold text-navy">Coaches</span>
                </nav>
                <div class="mt-5 flex flex-wrap items-end gap-8">
                    <div class="min-w-0 flex-[1_1_480px]">
                        <h1 class="font-display text-[40px] leading-[44px] font-bold sm:text-5xl sm:leading-[52px]">{{ page_text('coaches.title') }}</h1>
                        <p class="mt-3.5 max-w-[620px] text-lg leading-7 text-muted">{{ page_text('coaches.intro') }}</p>
                    </div>
                    <div class="flex min-w-0 flex-[1_1_420px] flex-wrap items-end gap-3">
                        <div class="flex flex-[1_1_240px] flex-col gap-1.5">
                            <label for="where" class="font-bold">Where do you want lessons?</label>
                            <input id="where" type="text" name="where" value="{{ $filters['where'] }}" placeholder="Suburb or state" class="site-field">
                        </div>
                        <button type="button" @click="locate()" :disabled="locating" class="site-btn-outline min-h-14">
                            <x-icon name="map-pin" class="size-5" />
                            <span x-text="locating ? 'Finding you…' : 'Near me'">Near me</span>
                        </button>
                        <button class="site-btn-ball min-h-14 px-7 text-lg">Find a coach</button>
                    </div>
                </div>
                <p x-show="problem" x-text="problem" x-cloak class="mt-2 text-[#b42318]"></p>
            </div>
        </section>

        <div class="site-wrap flex flex-wrap items-start gap-8 pt-8 pb-16">
            {{-- Filters --}}
            <aside aria-label="Filters" class="max-w-full min-w-0 flex-[1_1_280px]">
                <div class="site-card px-6 pt-1 pb-5">
                    <div class="flex items-center justify-between pt-4">
                        <h2 class="site-h2">Filters</h2>
                        <a href="{{ route('explore.coaches') }}" class="site-link inline-flex min-h-11 items-center px-2">Clear all</a>
                    </div>

                    @php
                        $legend = 'mb-2.5 font-display text-[22px] leading-7 font-semibold';
                        $option = 'flex min-h-11 cursor-pointer items-center gap-3';
                        $box = 'size-6 shrink-0 accent-court';
                    @endphp

                    <fieldset class="border-b border-line py-5" @disabled(! $near)>
                        <legend class="{{ $legend }}">Distance</legend>
                        @foreach ([5, 10, 25, 50] as $km)
                            <label class="{{ $option }} {{ $near ? '' : 'opacity-50' }}"><input type="radio" name="distance" value="{{ $km }}" @checked($filters['distance'] === $km) class="{{ $box }}">Within {{ $km }} km</label>
                        @endforeach
                        @unless ($near)
                            <p class="mt-1 text-muted">Use “Near me” to search by distance.</p>
                        @endunless
                    </fieldset>

                    <fieldset class="border-b border-line py-5">
                        <legend class="{{ $legend }}">Your level</legend>
                        @foreach (Club::LEVELS as $key => $label)
                            <label class="{{ $option }}"><input type="checkbox" name="levels[]" value="{{ $key }}" @checked(in_array($key, $filters['levels'])) class="{{ $box }}"><x-site.level :level="$key" /></label>
                        @endforeach
                    </fieldset>

                    <fieldset class="border-b border-line py-5">
                        <legend class="{{ $legend }}">Lesson type</legend>
                        @foreach (Coach::LESSON_KINDS as $key => [$label])
                            <label class="{{ $option }}"><input type="checkbox" name="types[]" value="{{ $key }}" @checked(in_array($key, $filters['types'])) class="{{ $box }}">{{ $label }}</label>
                        @endforeach
                    </fieldset>

                    <fieldset class="border-b border-line py-5">
                        <legend class="{{ $legend }}">Price a lesson</legend>
                        <p class="mb-1 text-muted">Their lowest price: private by the hour, or groups by the person.</p>
                        <label class="{{ $option }}"><input type="radio" name="price" value="" @checked(! $filters['price']) class="{{ $box }}">Any price</label>
                        @foreach (Coach::PRICES as $key => [$label])
                            <label class="{{ $option }}"><input type="radio" name="price" value="{{ $key }}" @checked($filters['price'] === $key) class="{{ $box }}">{{ $label }}</label>
                        @endforeach
                    </fieldset>

                    <fieldset class="border-b border-line py-5">
                        <legend class="{{ $legend }}">Accreditation</legend>
                        @foreach ($accreditations as $key => $label)
                            <label class="{{ $option }}"><input type="checkbox" name="accreditation[]" value="{{ $key }}" @checked(in_array($key, $filters['accreditation'])) class="{{ $box }}">{{ $label }}</label>
                        @endforeach
                    </fieldset>

                    <fieldset class="py-5">
                        <legend class="{{ $legend }}">Coaching juniors</legend>
                        <label class="{{ $option }}"><input type="checkbox" name="wwcc" value="1" @checked($filters['wwcc']) class="{{ $box }}">Coaches juniors, with a Working With Children Check we’ve sighted</label>
                    </fieldset>

                    <button class="site-btn-primary min-h-14 w-full text-lg">Show {{ $coaches->count() }} {{ str('coach')->plural($coaches->count()) }}</button>
                </div>
            </aside>

            {{-- Results --}}
            <div class="flex min-w-0 flex-[999_1_560px] flex-col gap-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p class="text-lg leading-7">
                        <span class="font-display text-[28px] font-bold">{{ $coaches->count() }} {{ str('coach')->plural($coaches->count()) }}</span>
                        @if ($near)
                            <span class="text-muted">within {{ $filters['distance'] }} km of you</span>
                        @elseif ($filters['where'])
                            <span class="text-muted">in {{ $filters['where'] }}</span>
                        @endif
                    </p>
                    <div class="flex flex-wrap items-center gap-3">
                        <label for="sort" class="font-bold">Sort by</label>
                        <select id="sort" name="sort" class="min-h-11 rounded-md border-2 border-line-strong bg-white pr-10 pl-3">
                            @foreach (['best' => 'Best match', 'nearest' => 'Nearest', 'price' => 'Lowest price'] as $value => $label)
                                <option value="{{ $value }}" @selected($filters['sort'] === $value) @disabled($value === 'nearest' && ! $near)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                @if ($applied)
                    <div role="group" aria-label="Filters applied" class="flex flex-wrap items-center gap-2">
                        @foreach ($applied as [$label, $link])
                            <a href="{{ $link }}" class="site-chip site-chip-on">{{ $label }} <span aria-hidden="true">×</span><span class="sr-only">Remove</span></a>
                        @endforeach
                    </div>
                @endif

                @forelse ($coaches as $coach)
                    @php
                        $from = $coach->fromPrice();
                        $lessons = collect([$coach->lesson_types, $coach->specialties])->filter()->join(' · ');
                    @endphp
                    {{-- The whole card opens the profile (the name's link stretches over it); links inside sit above it. --}}
                    <article class="site-card group relative flex flex-wrap gap-6 p-6 transition hover:shadow-[0_12px_32px_rgb(15_27_45/0.14)]">
                        @if ($coach->photoUrl())
                            <img src="{{ $coach->photoUrl() }}" alt="" loading="lazy" class="size-24 shrink-0 rounded-full object-cover">
                        @else
                            <div aria-hidden="true" class="grid size-24 shrink-0 place-items-center rounded-full font-display text-[32px] font-bold {{ ['bg-court-soft text-court-deep', 'bg-gum-soft text-gum-text', 'bg-ball-soft text-navy'][$loop->index % 3] }}">{{ $coach->initials() }}</div>
                        @endif
                        <div class="flex min-w-0 flex-[1_1_300px] flex-col gap-2.5">
                            <div class="flex flex-wrap items-baseline gap-x-4 gap-y-2">
                                <h2 class="site-h2"><a href="{{ route('explore.coach', [$coach, ...($drafts ? ['drafts' => 1] : [])]) }}" class="text-navy no-underline after:absolute after:inset-0 after:rounded-[inherit] group-hover:text-court group-hover:underline">{{ $coach->name() }}</a></h2>
                                <span class="text-muted">{{ $coach->location() ?: 'Australia' }}@if ($coach->km !== null) · {{ number_format($coach->km, 1) }} km @endif</span>
                            </div>
                            @if (($coach->accreditation && $coach->accreditation !== 'unaccredited') || $coach->showsJuniors())
                                <div class="flex flex-wrap gap-2">
                                    @if ($coach->accreditation && $coach->accreditation !== 'unaccredited')
                                        <span class="site-tag bg-court-soft text-court-deep">{{ str($coach->accreditationLabel())->replace('Pickleball Australia', 'PA') }}</span>
                                    @endif
                                    @if ($coach->showsJuniors())
                                        <span class="inline-flex items-center gap-1.5 font-bold text-gum-text"><x-icon name="check" class="size-5" />Coaches juniors · WWCC sighted</span>
                                    @endif
                                </div>
                            @endif
                            @if ($coach->levels)
                                <div class="flex flex-wrap items-center gap-2"><span class="text-muted">Teaches</span>@foreach ($coach->levels as $level)<x-site.level :level="$level" />@endforeach</div>
                            @endif
                            @if ($coach->bio)
                                <p class="line-clamp-4">{{ $coach->bio }}</p>
                            @endif
                            @if ($lessons)
                                <p class="text-muted">{{ $lessons }}</p>
                            @endif
                            @if ($coach->areas)
                                <p class="text-muted"><span class="font-bold text-navy">Covers</span> {{ $coach->areas }}</p>
                            @endif
                            @if ($coach->venues->isNotEmpty())
                                <p class="text-muted"><span class="font-bold text-navy">Coaches at</span>
                                    @foreach ($coach->venues as $venue)<a href="{{ route('explore.venue', $venue) }}" class="site-link relative z-10 font-normal">{{ $venue->name }}</a>@unless ($loop->last), @endunless @endforeach
                                </p>
                            @endif
                        </div>
                        <div class="flex flex-[0_1_220px] flex-col gap-2.5">
                            @if ($from)
                                <div>
                                    <span class="text-muted">{{ $from['unit'] === 'hr' ? 'Private from' : 'Groups from' }}</span>
                                    <p class="font-display text-[32px] leading-9 font-bold">{{ $dollars($from['cents']) }}<span class="text-lg font-semibold"> /{{ $from['unit'] }}</span></p>
                                </div>
                            @else
                                <p class="text-muted">Ask for prices</p>
                            @endif
                            {{-- Above the stretched link, so it works the same as clicking the card. --}}
                            <a href="{{ route('explore.coach', [$coach, ...($drafts ? ['drafts' => 1] : [])]) }}{{ $coach->availabilities_exists ? '#book' : '' }}" class="{{ $coach->availabilities_exists ? 'site-btn-ball' : 'site-btn-primary' }} relative z-10">
                                {{ $coach->availabilities_exists ? 'Book a lesson' : 'View profile' }}
                            </a>
                            @if ($coach->website && preg_match('~^https?://~i', $coach->website))
                                <a href="{{ $coach->website }}" target="_blank" rel="noopener" class="site-btn-outline relative z-10">Visit their website <x-icon name="external-link" class="size-4" /></a>
                            @endif
                        </div>
                    </article>
                @empty
                    <div class="site-card px-6 py-14 text-center">
                        @if ($filtered)
                            <p class="site-h3">No coaches match those filters.</p>
                            <p class="mt-1 text-muted">Try a bigger distance or fewer filters.</p>
                            <a href="{{ route('explore.coaches') }}" class="site-btn-outline mt-4">Clear all filters</a>
                        @else
                            <p class="site-h3">No coaches listed yet.</p>
                            <p class="mt-1 text-muted">Coaches are joining now. In the meantime, the clubs below run lessons.</p>
                        @endif
                    </div>
                @endforelse

                @if ($coachingClubs->isNotEmpty())
                    <section class="pt-6">
                        <h2 class="site-h2">Clubs that offer coaching</h2>
                        <p class="mt-1 text-muted">Many clubs run lessons and clinics for their players.</p>
                        <div class="mt-4 grid grid-cols-[repeat(auto-fill,minmax(min(300px,100%),1fr))] gap-4">
                            @foreach ($coachingClubs as $club)
                                <a href="{{ route('explore.club', [$club, ...($drafts ? ['drafts' => 1] : [])]) }}" class="site-card flex flex-col gap-1.5 p-5 text-navy no-underline transition hover:shadow-[0_12px_32px_rgb(15_27_45/0.14)]">
                                    <span class="site-h3">{{ $club->name }}</span>
                                    <span class="text-muted">{{ $club->location() ?: 'Australia' }}</span>
                                    @if ($club->coach_names_text)
                                        <span class="line-clamp-2">{{ $club->coach_names_text }}</span>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                    </section>
                @endif

                <div id="list-yourself" class="mt-4 flex flex-wrap items-center justify-between gap-6 rounded-[20px] bg-gum-soft p-8">
                    <div class="min-w-0 flex-[1_1_360px]">
                        <h2 class="site-h2">Coach pickleball? Get found by the right players.</h2>
                        <p class="mt-2">Free listing. Players send enquiries with their level, goal and when they can play.</p>
                    </div>
                    <a href="{{ route('coaches.join') }}" class="site-btn-primary min-h-14 text-lg">List yourself as a coach</a>
                </div>
            </div>
        </div>
    </form>
</x-site>
