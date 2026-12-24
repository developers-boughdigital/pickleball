{{--
    Coaches (design PUB-29, "Coaches in Victoria, coach index with filters"): results header with the
    suburb box and state tabs, the filter rail (a full-screen sheet on phones), coach rows, and the
    "Know a coach we've missed?" band. Wording is in Content > Pages > Coaches. The coaches are the
    published ones in Coaches in the admin (see CoachDirectory); the filtering is App\Support\CoachSearch.
--}}
@php
    use App\Models\Club;
    use App\Models\Coach;
    use App\Models\Locality;
    use App\Models\Venue;
    use App\Support\CoachSearch;

    $state = $filters['state'];
    $placeName = $state ? Venue::STATE_NAMES[$state] : 'Australia';
    $results = $sure->concat($unsure);
    $total = $results->count();
    $coachWord = fn (int $count) => $count === 1 ? 'coach' : 'coaches';
    $keep = array_filter(['drafts' => $drafts ? 1 : null]);
    // What's in the box: the suburb we found, as "Thornbury 3071", or the words as typed.
    $nearLabel = $place ? trim(Locality::suburbName($place->suburb).' '.$place->postcode) : $filters['near'];
    $fromName = $place ? Locality::suburbName($place->suburb) : 'you';

    // The tabs keep the filters but not the suburb, which belongs to one state.
    $filterQuery = array_filter([
        'levels' => $filters['levels'], 'types' => $filters['types'], 'accreditation' => $filters['accreditation'],
        'wwcc' => $filters['wwcc'] ? 1 : null, 'unknown' => $filters['unknown'] ? null : 0, 'sort' => $filters['sort'] === 'price' ? 'price' : null,
    ], fn ($value) => $value !== null && $value !== []);
    $tabUrl = fn (?string $code) => route('explore.coaches', [...$filterQuery, ...array_filter(['state' => $code]), ...$keep]);
    $clearUrl = route('explore.coaches', array_filter(['state' => $state, 'near' => $filters['near'], ...$keep]));

    $used = count($filters['levels']) + count($filters['types']) + count($filters['accreditation']) + (int) $filters['wwcc'] + (int) (bool) $filters['distance'];
    $filtered = $used || $filters['near'] || $near || $filters['sort'] === 'price' || ! $filters['unknown'];
    $noindex = $filtered || $total === 0;

    $accreditations = array_map(fn (string $label) => $label === 'International accreditation' ? 'International' : $label, CoachSearch::accreditations());
    $legend = 'mb-2 p-0 font-display text-lg leading-6 font-bold sm:text-xl';
    $option = 'flex min-h-9 cursor-pointer items-center gap-2.5';
    $box = 'size-5 shrink-0 accent-court';
    $count = 'ml-auto text-sm text-muted tabular-nums';
    $blank = 'rounded-[3px] bg-ball-soft px-[3px] text-navy shadow-[inset_0_-1.5px_0_#b45309]';
@endphp

<x-site :title="'Pickleball coaches in '.$placeName" :description="page_text('coaches.intro')"
    :canonical="route('explore.coaches', array_filter(['state' => $state]))" :noindex="$noindex" page-type="CollectionPage" layout="coaches"
    :breadcrumbs="[['Home', route('home')], ['Coaches', route('explore.coaches')], ...($state ? [[$placeName, route('explore.coaches', ['state' => $state])]] : [])]"
    :schema="[\App\Support\Seo\Schema::itemList('Pickleball coaches in '.$placeName, $results->take(24)->map(fn ($coach) => ['name' => $coach->name(), 'url' => route('explore.coach', $coach)]))]">
    {{-- One form: the suburb box, the filters and the sort. Ticking a filter on a computer shows the results
         straight away; on a phone the sheet stays open until "Show". --}}
    <form method="GET" action="{{ route('explore.coaches') }}"
        x-data="{ open: false, changed: false }"
        x-effect="document.body.classList.toggle('overflow-hidden', open)"
        @keydown.escape.window="open = false"
        @change="if ($event.target.name === 'near') return; if (open && $event.target.closest('#filters')) { changed = true; return } $el.requestSubmit()">
        @if ($state) <input type="hidden" name="state" value="{{ $state }}"> @endif
        @if ($drafts) <input type="hidden" name="drafts" value="1"> @endif

        {{-- Results header (TDC037) --}}
        <section class="bg-court text-white">
            <div class="site-wrap pt-5 sm:pt-6">
                <a href="{{ route('home') }}" class="inline-flex min-h-11 items-center font-bold text-white no-underline hover:text-white sm:hidden">‹ Home</a>
                <nav aria-label="Breadcrumb" class="text-sm text-[#c9d8f4] max-sm:hidden">
                    <a href="{{ route('home') }}" class="border-b border-white/45 text-white no-underline hover:text-white">Home</a> ›
                    @if ($state)
                        <a href="{{ $tabUrl(null) }}" class="border-b border-white/45 text-white no-underline hover:text-white">Coaches</a> ›
                        <b aria-current="page">{{ $placeName }}</b>
                    @else
                        <b aria-current="page">Coaches</b>
                    @endif
                </nav>

                <h1 class="mt-2 font-display text-[28px] leading-[31px] font-bold text-balance text-white sm:mt-3.5 sm:text-5xl sm:leading-[52px]">
                    <span class="text-[1.25em] tabular-nums">{{ number_format($listedHere) }}</span> {{ $coachWord($listedHere) }} in {{ $placeName }}
                </h1>

                <div role="search" class="mt-[18px] flex max-w-[640px] flex-wrap gap-2">
                    <label class="flex h-14 flex-[1_1_260px] items-center gap-2.5 rounded-xl bg-white px-3.5 text-navy focus-within:outline-4 focus-within:outline-ball">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-[22px] shrink-0 text-court" aria-hidden="true"><path d="M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></svg>
                        <input type="search" name="near" value="{{ $nearLabel }}" aria-label="Near a suburb or postcode" placeholder="Near a suburb or postcode" autocomplete="off" maxlength="60"
                            class="min-w-0 flex-1 border-0 bg-transparent p-0 text-base text-navy placeholder:text-muted focus:ring-0 focus:outline-none sm:text-lg">
                    </label>
                </div>
                @if ($filters['near'] && ! $place)
                    <p class="mt-2 max-w-[640px] text-[#e6eefb]">We don’t know a suburb called “{{ $filters['near'] }}”, so these are coaches whose names, areas or venues mention it. For distances, try a suburb and postcode, like Thornbury 3071.</p>
                @endif

                <nav aria-label="States" class="mt-[22px] flex gap-1 overflow-x-auto border-b border-white/30 [scrollbar-width:none] sm:flex-wrap">
                    @foreach (Venue::STATE_TABS as $code)
                        <a href="{{ $tabUrl($code) }}" @if ($state === $code) aria-current="page" @endif
                            class="shrink-0 px-3 pt-2 pb-2.5 font-bold text-white no-underline hover:text-white aria-[current=page]:shadow-[inset_0_-4px_0_var(--color-ball)]">{{ $code }}<span class="ml-1 font-normal text-[#c9d8f4] tabular-nums">{{ $perState[$code] ?? 0 }}</span></a>
                    @endforeach
                </nav>
            </div>
        </section>

        <section class="site-wrap pt-2 pb-10 sm:pb-[72px] lg:grid lg:grid-cols-[300px_minmax(0,1fr)] lg:items-start lg:gap-10 lg:pt-8">
            {{-- Filters (TDC038): a rail on computers, a full-screen sheet on phones. --}}
            <aside id="filters" aria-label="Filters"
                class="border-t-2 border-navy max-lg:fixed max-lg:inset-0 max-lg:z-40 max-lg:hidden max-lg:overflow-auto max-lg:border-t-0 max-lg:bg-surface max-lg:px-4 max-lg:pt-4 max-lg:pb-24 lg:sticky lg:top-24"
                :class="open && 'max-lg:block!'">
                <div class="flex items-center justify-between border-b-2 border-navy pb-2 lg:hidden">
                    <b class="font-display text-xl sm:text-2xl">Filters</b>
                    <button type="button" class="site-btn-outline" @click="open = false">Close</button>
                </div>

                <fieldset class="border-b border-line py-4" @disabled(! $near)>
                    <legend class="{{ $legend }}">{{ $near ? 'How far from '.$fromName : 'How far' }}</legend>
                    <div @class(['grid grid-cols-4 overflow-hidden rounded-xl border-2 border-line-strong', 'opacity-50' => ! $near])>
                        @foreach ([5, 10, 25, null] as $km)
                            <label class="relative flex min-h-11 cursor-pointer items-center justify-center border-l border-line font-bold first:border-l-0 has-checked:bg-court has-checked:text-white has-focus-visible:outline-3 has-focus-visible:outline-ball">
                                <input type="radio" name="distance" value="{{ $km }}" @checked($filters['distance'] === $km) class="pointer-events-none absolute opacity-0">{{ $km ? $km.' km' : 'Any' }}
                            </label>
                        @endforeach
                    </div>
                    @unless ($near)
                        <p class="mt-1.5 text-sm leading-5 text-muted">Type a suburb or postcode above to choose a distance.</p>
                    @endunless
                </fieldset>

                <fieldset class="border-b border-line py-4">
                    <legend class="{{ $legend }}">Teaches</legend>
                    @foreach (Club::LEVELS as $key => $label)
                        <label class="{{ $option }}"><input type="checkbox" name="levels[]" value="{{ $key }}" @checked(in_array($key, $filters['levels'])) class="{{ $box }}"><span>{{ $label }}, {{ Club::LEVEL_DUPR[$key] }}</span><span class="{{ $count }}">{{ $counts['levels'][$key] }}</span></label>
                    @endforeach
                </fieldset>

                <fieldset class="border-b border-line py-4">
                    <legend class="{{ $legend }}">Lesson type</legend>
                    @foreach (Coach::LESSON_KINDS as $key => [$label])
                        <label class="{{ $option }}"><input type="checkbox" name="types[]" value="{{ $key }}" @checked(in_array($key, $filters['types'])) class="{{ $box }}"><span>{{ $label }}</span><span class="{{ $count }}">{{ $counts['types'][$key] }}</span></label>
                    @endforeach
                </fieldset>

                <fieldset class="border-b border-line py-4">
                    <legend class="{{ $legend }}">Accreditation</legend>
                    @foreach ($accreditations as $key => $label)
                        <label class="{{ $option }}"><input type="checkbox" name="accreditation[]" value="{{ $key }}" @checked(in_array($key, $filters['accreditation'])) class="{{ $box }}"><span>{{ $label }}</span><span class="{{ $count }}">{{ $counts['accreditation'][$key] }}</span></label>
                    @endforeach
                </fieldset>

                <fieldset class="border-b border-line py-4">
                    <legend class="{{ $legend }}">Juniors</legend>
                    <label class="{{ $option }}"><input type="checkbox" name="wwcc" value="1" @checked($filters['wwcc']) class="{{ $box }}"><span>Working With Children Check sighted</span><span class="{{ $count }}">{{ $counts['wwcc']['1'] }}</span></label>
                </fieldset>

                <fieldset class="border-b border-line py-4">
                    <legend class="{{ $legend }}">Not sure yet</legend>
                    <input type="hidden" name="unknown" value="0">
                    <label class="{{ $option }}"><input type="checkbox" name="unknown" value="1" @checked($filters['unknown']) class="{{ $box }}"><span>Include coaches who haven’t told us yet</span></label>
                    <p class="mt-1.5 text-sm leading-5 text-muted">They’re listed after the ones that have confirmed it, so you can still find them.</p>
                </fieldset>

                <a href="{{ $clearUrl }}" class="site-link mt-3 inline-flex min-h-11 items-center">Clear all filters</a>

                <div class="fixed inset-x-0 bottom-0 flex border-t border-line bg-white px-4 py-3 lg:hidden">
                    <button class="site-btn-ball min-h-14 flex-1 text-base sm:text-lg" x-text="changed ? 'Show results' : @js('Show '.$total.' '.$coachWord($total))">Show {{ $total }} {{ $coachWord($total) }}</button>
                </div>
            </aside>

            {{-- Results --}}
            <div class="min-w-0">
                <div class="sticky top-[60px] z-[5] my-2 flex items-center justify-between gap-2 bg-surface py-2 lg:hidden">
                    <button type="button" class="site-btn-outline min-h-12" @click="open = true; changed = false">Filters @if ($used) <span class="rounded-full bg-court px-2 text-sm text-white">{{ $used }}</span> @endif</button>
                    <span class="text-muted">{{ $total }} {{ $coachWord($total) }}</span>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 border-b-2 border-navy pb-3">
                    <b class="font-display text-[19px] sm:text-[22px]">{{ $total }} {{ $coachWord($total) }}{{ $listedHere === 0 ? ' listed yet' : '' }}@if ($near && $filters['distance']) <span class="font-sans text-base font-normal text-muted">within {{ $filters['distance'] }} km of {{ $fromName }}</span>@endif</b>
                    <label class="flex items-center gap-2 font-bold">Sort
                        <select name="sort" class="h-11 rounded-xl border-2 border-line-strong bg-white pr-10 pl-3 font-bold text-navy">
                            <option value="nearest" @selected($filters['sort'] === 'nearest')>{{ $near ? 'Nearest first' : 'Best match' }}</option>
                            <option value="price" @selected($filters['sort'] === 'price')>Lowest price</option>
                        </select>
                    </label>
                </div>

                @if ($listedHere === 0 && ($place || ! $filters['near']))
                    {{-- Nobody listed in this state yet: say so, and show the shape of a result. Words that
                         aren't a suburb we know fall through to "no match" instead, as they only narrowed the list. --}}
                    <div class="mt-6 rounded-2xl border-2 border-dashed border-line-strong bg-white p-5 sm:p-7">
                        <h2 class="font-display text-[24px] leading-[27px] font-bold sm:text-[28px] sm:leading-8">{{ str_replace(':place', $placeName, page_text('coaches.empty_title')) }}</h2>
                        <p class="mt-2 max-w-[34em] text-muted">{{ page_text('coaches.empty_text') }}</p>
                        <div class="mt-4 flex flex-wrap items-center gap-4">
                            <a href="{{ route('coaches.join') }}" class="site-btn-primary">{{ page_text('coaches.list_button') }}</a>
                            <a href="{{ route('reports.create', ['kind' => 'new_coach']) }}" class="site-link">{{ page_text('coaches.help_button') }}</a>
                        </div>
                    </div>
                    <p class="mt-8 font-display text-[15px] font-semibold tracking-[.09em] text-muted uppercase">{{ page_text('coaches.empty_label') }}</p>
                    <div class="border-t-2 border-navy opacity-85" aria-hidden="true">
                        @foreach ([['Pickleball Australia Level 1', 'intermediate'], ['Pickleball Australia Level 2', 'advanced'], ['Pickleball Australia Level 1', 'intermediate']] as [$level, $top])
                            <div class="grid grid-cols-[52px_minmax(0,1fr)] items-start gap-3.5 border-b border-line py-[18px] sm:grid-cols-[72px_minmax(0,1fr)_auto] sm:items-center sm:gap-5">
                                <span class="grid size-[52px] place-items-center rounded-full bg-court-soft text-sm text-court shadow-[0_0_0_3px_#fff,0_0_0_5px_var(--color-gum)] sm:size-[72px]">Photo</span>
                                <div class="min-w-0">
                                    <h3 class="font-display text-[19px] leading-6 font-bold sm:text-[22px] sm:leading-7"><span class="{{ $blank }}">[Coach name]</span></h3>
                                    <p class="mt-0.5 text-muted"><span class="{{ $blank }}">[{{ $level }}]</span> · <span class="{{ $blank }}">[Suburb]</span></p>
                                    <div class="mt-2 flex flex-wrap items-center gap-x-3.5 gap-y-1.5 text-sm">
                                        <span class="inline-flex items-center gap-2">
                                            <span class="inline-flex items-center gap-1.5 font-bold before:size-2.5 before:rounded-full before:bg-level-beginner">Beginner</span> to
                                            <span class="inline-flex items-center gap-1.5 font-bold before:size-2.5 before:rounded-full {{ $top === 'advanced' ? 'before:bg-level-advanced' : 'before:bg-level-intermediate' }}">{{ Club::LEVELS[$top] }}</span>
                                        </span>
                                        <span class="{{ $blank }}">[Private, clinic]</span>
                                    </div>
                                </div>
                                <div class="col-start-2 flex flex-col items-start gap-2 sm:col-start-auto sm:items-end sm:text-right">
                                    <span class="font-display text-[19px] leading-[24px] font-bold sm:text-[28px] sm:leading-7"><span class="{{ $blank }}">[0.0]</span><small class="ml-0.5 text-base text-muted">km</small></span>
                                    <span class="text-sm text-muted">from <span class="{{ $blank }}">$[00]</span> an hour</span>
                                    <span class="site-btn-primary mt-1 min-h-11 px-[18px] text-base">Send an enquiry</span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @elseif ($total === 0)
                    <div class="mt-6 rounded-2xl border-2 border-dashed border-line-strong bg-white p-5 sm:p-7">
                        <h2 class="font-display text-[24px] leading-[27px] font-bold sm:text-[28px] sm:leading-8">No coaches match those filters</h2>
                        <p class="mt-2 max-w-[34em] text-muted">Try a bigger distance or fewer filters{{ $filters['unknown'] ? '' : ', or include coaches who haven’t told us yet' }}.</p>
                        <a href="{{ $clearUrl }}" class="site-btn-outline mt-4">Clear all filters</a>
                    </div>
                @else
                    @foreach ($sure as $coach)
                        @include('explore.partials.coach-row', ['coach' => $coach, 'drafts' => $drafts])
                    @endforeach
                    @if ($unsure->isNotEmpty())
                        @if ($used)
                            <div class="pt-8 pb-2">
                                <p class="font-display text-[15px] font-semibold tracking-[.09em] text-muted uppercase">Haven’t told us yet</p>
                                <p class="text-muted">These coaches haven’t told us everything your filters ask about. Check their profile or ask them.</p>
                            </div>
                        @endif
                        @foreach ($unsure as $coach)
                            @include('explore.partials.coach-row', ['coach' => $coach, 'drafts' => $drafts])
                        @endforeach
                    @endif
                @endif
            </div>
        </section>
    </form>

    {{-- Help fill the gaps (TDC031) --}}
    <section class="bg-gum py-8 text-navy sm:py-10">
        <div class="site-wrap grid items-center gap-8 md:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]">
            <div>
                <h2 class="font-display text-[26px] leading-[29px] font-bold md:text-[44px] md:leading-[46px] sm:text-[32px] sm:leading-9">{{ page_text('coaches.help_title') }}</h2>
                <p class="mt-2.5 text-base leading-[25px] sm:text-lg sm:leading-7">{{ page_text('coaches.help_text') }}</p>
            </div>
            <div class="grid justify-items-start gap-3">
                <a href="{{ route('reports.create', ['kind' => 'new_coach']) }}" class="site-btn-primary min-h-14 text-base sm:text-lg">{{ page_text('coaches.help_button') }}</a>
            </div>
        </div>
    </section>
</x-site>
