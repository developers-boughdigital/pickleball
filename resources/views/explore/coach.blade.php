{{-- A coach's profile: who they are, what they teach, and their lesson calendar to book from. --}}
@php
    $url = route('explore.coach', $coach);
    $back = route('explore.coaches', $drafts ? ['drafts' => 1] : []);
    $lessons = collect([$coach->lesson_types, $coach->specialties])->filter()->join(' · ');
    $accredited = $coach->accreditation && $coach->accreditation !== 'unaccredited';
    $website = $coach->website && preg_match('~^https?://~i', $coach->website) ? $coach->website : null;
    $live = $coach->status === 'published';
    $prices = array_filter([
        'Private lesson' => $coach->rate_cents > 0 ? $coach::dollars($coach->rate_cents).' /hr' : null,
        'Small group' => $coach->group_rate_cents > 0 ? $coach::dollars($coach->group_rate_cents).' /person' : null,
    ]);
    $crumbs = [['Home', route('home')], ['Coaches', route('explore.coaches')], [$coach->name(), $url]];
    $schema = [array_filter([
        '@type' => 'Person',
        '@id' => $url.'#coach',
        'name' => $coach->name(),
        'jobTitle' => 'Pickleball coach',
        'url' => $url,
        'image' => $coach->photoUrl(),
        'description' => $coach->bio ? \Illuminate\Support\Str::limit($coach->bio, 300) : null,
        'address' => $coach->suburb ? ['@type' => 'PostalAddress', 'addressLocality' => $coach->suburb, 'addressRegion' => $coach->state, 'addressCountry' => 'AU'] : null,
    ])];
@endphp

<x-site :title="$coach->name().', pickleball coach'.($coach->suburb ? ' in '.$coach->suburb : '')"
    :description="'Book a pickleball lesson with '.$coach->name().($coach->location() ? ' in '.$coach->location() : '').'. '.($coach->levelNames() ? 'Teaches '.\Illuminate\Support\Str::lower($coach->levelNames()).'. ' : '').'Pick a time in their calendar.'"
    :canonical="$url" :noindex="! $live" page-type="ProfilePage" :breadcrumbs="$crumbs" :schema="$schema">
    <section class="border-b border-line bg-white">
        <div class="site-wrap pt-6 pb-8">
            <nav aria-label="Breadcrumb" class="flex flex-wrap gap-2 text-muted">
                <a href="{{ route('home') }}" class="site-link font-normal">Home</a><span aria-hidden="true">›</span>
                <a href="{{ $back }}" class="site-link font-normal">Coaches</a><span aria-hidden="true">›</span>
                <span class="font-bold text-navy" aria-current="page">{{ $coach->name() }}</span>
            </nav>

            @unless ($live)
                <p class="mt-4 rounded-xl bg-ball-soft px-4 py-3 font-bold">
                    {{ $own ? 'This is how players will see your profile once it’s approved.' : 'Not on the site: '.(\App\Models\Coach::STATUSES[$coach->status] ?? $coach->status).'.' }}
                    Bookings open when it goes live.
                </p>
            @endunless

            <div class="mt-5 flex flex-wrap items-center gap-6">
                @if ($coach->photoUrl())
                    <img src="{{ $coach->photoUrl() }}" alt="{{ $coach->name() }}" class="size-28 shrink-0 rounded-full object-cover ring-4 ring-court-soft sm:size-36">
                @else
                    <div aria-hidden="true" class="grid size-28 shrink-0 place-items-center rounded-full bg-court-soft font-display text-[30px] font-bold text-court-deep sm:size-36 sm:text-[40px]">{{ $coach->initials() }}</div>
                @endif
                <div class="min-w-0 flex-[1_1_320px]">
                    <p class="font-bold text-gum-text">Pickleball coach</p>
                    <h1 class="mt-1 font-display text-[30px] leading-[33px] font-bold sm:text-5xl sm:leading-[52px]">{{ $coach->name() }}</h1>
                    <p class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-base text-muted sm:text-lg">
                        @if ($coach->location()) <span class="inline-flex items-center gap-1"><x-icon name="map-pin" class="size-4" />{{ $coach->location() }}</span> @endif
                        @if ($accredited) <span class="site-tag bg-court-soft text-court-deep">{{ $coach->accreditationLabel() }}</span> @endif
                        @if ($coach->showsJuniors()) <span class="inline-flex items-center gap-1.5 font-bold text-gum-text"><x-icon name="check" class="size-5" />Coaches juniors · WWCC sighted</span> @endif
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    @if ($calendar->isNotEmpty())
                        <a href="#book" class="site-btn-ball min-h-14 px-7 text-base sm:text-lg">Book a lesson</a>
                    @endif
                    @if ($website)
                        <a href="{{ $website }}" target="_blank" rel="noopener" class="site-btn-outline min-h-14">Website <x-icon name="external-link" class="size-4" /></a>
                    @endif
                </div>
            </div>
        </div>
    </section>

    <div class="site-wrap flex flex-wrap items-start gap-8 pt-8 pb-10 sm:pb-16">
        {{-- About --}}
        <div class="flex min-w-0 flex-[999_1_480px] flex-col gap-5">
            @if ($coach->bio)
                <section class="site-card p-6" aria-labelledby="about-h">
                    <h2 id="about-h" class="site-h2">About {{ $coach->first_name }}</h2>
                    <div class="mt-3 space-y-3 text-base leading-[25px] sm:text-lg sm:leading-7">
                        @foreach (preg_split('/\R{2,}/', trim($coach->bio)) as $paragraph)
                            <p>{!! nl2br(e($paragraph)) !!}</p>
                        @endforeach
                    </div>
                </section>
            @endif

            <section class="site-card p-6" aria-labelledby="lessons-h">
                <h2 id="lessons-h" class="site-h2">Lessons</h2>
                <dl class="mt-4 grid gap-x-6 gap-y-5 sm:grid-cols-2">
                    @if ($coach->levels)
                        <div class="sm:col-span-2">
                            <dt class="text-muted">Teaches</dt>
                            <dd class="mt-1 flex flex-wrap gap-2">@foreach ($coach->levels as $level)<x-site.level :level="$level" />@endforeach</dd>
                        </div>
                    @endif
                    @if ($lessons)
                        <div class="sm:col-span-2">
                            <dt class="text-muted">Lesson types</dt>
                            <dd class="font-bold">{{ $lessons }}</dd>
                        </div>
                    @endif
                    <div>
                        <dt class="text-muted">Prices</dt>
                        @forelse ($prices as $label => $price)
                            <dd><span class="font-bold">{{ $price }}</span> <span class="text-muted">{{ \Illuminate\Support\Str::lower($label) }}</span></dd>
                        @empty
                            <dd class="font-bold">Ask the coach</dd>
                        @endforelse
                    </div>
                    <div>
                        <dt class="text-muted">One lesson</dt>
                        <dd class="font-bold">{{ \App\Models\Coach::LESSON_LENGTHS[$coach->lesson_minutes] ?? $coach->lesson_minutes.' minutes' }}</dd>
                    </div>
                    @if ($coach->areas)
                        <div class="sm:col-span-2">
                            <dt class="text-muted">Covers</dt>
                            <dd class="font-bold">{{ $coach->areas }}</dd>
                        </div>
                    @endif
                    @if ($coach->venues->isNotEmpty())
                        <div class="sm:col-span-2">
                            <dt class="text-muted">Coaches at</dt>
                            <dd>@foreach ($coach->venues as $venue)<a href="{{ route('explore.venue', $venue) }}" class="site-link">{{ $venue->name }}</a>@unless ($loop->last), @endunless @endforeach</dd>
                        </div>
                    @endif
                </dl>
            </section>

            @if ($coach->availabilities->isNotEmpty())
                <section class="site-card p-6" aria-labelledby="week-h">
                    <h2 id="week-h" class="site-h2">When {{ $coach->first_name }} teaches</h2>
                    <ul class="mt-3 divide-y divide-line">
                        @foreach ($coach->availabilities as $time)
                            <li class="flex flex-wrap justify-between gap-x-4 py-2.5">
                                <span class="font-bold">{{ $time->label() }}</span>
                                <span class="text-muted">{{ $time->venue?->name ?? 'Place to arrange' }}</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>

        {{-- Booking --}}
        <aside id="book" aria-labelledby="book-h" class="max-w-full min-w-0 flex-[1_1_360px] scroll-mt-24">
            <div class="site-card p-6">
                <h2 id="book-h" class="site-h2">Book a lesson</h2>

                @if (session('status'))
                    <p role="status" class="mt-4 rounded-xl bg-gum-soft px-4 py-3 font-bold text-gum-text">{{ session('status') }}</p>
                @endif
                @if ($errors->hasAny(['time', 'booking']))
                    <p role="alert" class="mt-4 rounded-xl bg-[#fde8e6] px-4 py-3 font-bold text-[#b42318]">{{ $errors->first('time') ?: $errors->first('booking') }}</p>
                @endif

                @if ($mine->isNotEmpty())
                    <div class="mt-4 rounded-xl bg-court-soft p-4">
                        <p class="font-bold">Your lessons with {{ $coach->first_name }}</p>
                        <ul class="mt-2 space-y-3">
                            @foreach ($mine as $booking)
                                <li class="flex flex-wrap items-center justify-between gap-2">
                                    <span>{{ $booking->when() }}<span class="block text-muted">{{ $booking->lessonLabel() }}@if ($booking->venue) · {{ $booking->venue->name }}@endif</span></span>
                                    <form method="POST" action="{{ route('lessons.cancel', $booking) }}" @submit="confirm('Cancel this lesson?') || $event.preventDefault()">
                                        @csrf
                                        @method('DELETE')
                                        <button class="site-link">Cancel</button>
                                    </form>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($calendar->isEmpty())
                    <p class="mt-3 text-muted">
                        {{ $coach->availabilities->isEmpty() ? $coach->first_name.' hasn’t put lesson times online yet.' : 'No free times in the next '.\App\Models\Coach::BOOKING_DAYS.' days.' }}
                        @if ($website) Ask about lessons on <a href="{{ $website }}" target="_blank" rel="noopener" class="site-link">their website</a>. @endif
                    </p>
                    @if ($own)
                        <a href="{{ route('coach.dashboard') }}#lesson-times" class="site-btn-primary mt-4">Set your lesson times</a>
                    @endif
                @else
                    <div x-data="coachCalendar(@js(['days' => $calendar, 'today' => $today, 'picked' => $picked, 'time' => $pickedTime]))" class="mt-3">
                        <p class="text-muted">Pick a day, then a time. You pay {{ $coach->first_name }} directly.</p>

                        {{-- Month --}}
                        <div class="mt-4 flex items-center justify-between">
                            <button type="button" @click="move(-1)" :disabled="! canGoBack" class="grid size-11 place-items-center rounded-full hover:bg-court-soft disabled:opacity-30" aria-label="Previous month">
                                <x-icon name="chevron-left" class="size-5" />
                            </button>
                            <p class="font-display text-lg font-bold sm:text-xl" x-text="title" aria-live="polite"></p>
                            <button type="button" @click="move(1)" :disabled="! canGoOn" class="grid size-11 place-items-center rounded-full hover:bg-court-soft disabled:opacity-30" aria-label="Next month">
                                <x-icon name="chevron-right" class="size-5" />
                            </button>
                        </div>
                        <div class="mt-2 grid grid-cols-7 gap-1 text-center" role="grid">
                            @foreach (['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'] as $weekday)
                                <span class="py-1 text-sm font-bold text-muted" aria-hidden="true">{{ $weekday }}</span>
                            @endforeach
                            <template x-for="cell in cells" :key="cell.key">
                                <div>
                                    <template x-if="! cell.blank">
                                        <button type="button" @click="pick(cell)" :disabled="! cell.free"
                                            :aria-pressed="date === cell.date"
                                            :aria-label="cell.date + (cell.free ? ', ' + cell.free + ' free' : ', no free times')"
                                            :class="date === cell.date ? 'bg-court text-white' : (cell.free ? 'bg-ball-soft font-bold text-navy hover:bg-ball' : 'text-muted/60')"
                                            class="grid aspect-square w-full min-h-10 place-items-center rounded-lg transition disabled:cursor-default"
                                            x-text="cell.day"></button>
                                    </template>
                                </div>
                            </template>
                        </div>
                        <p class="mt-2 flex items-center gap-2 text-sm text-muted"><span class="inline-block size-3 rounded bg-ball-soft"></span>Days with free times</p>

                        {{-- Times --}}
                        <div x-show="date" x-cloak class="mt-5 border-t border-line pt-5">
                            <p class="font-bold" x-text="dayLabel"></p>
                            <div class="mt-2 grid grid-cols-[repeat(auto-fill,minmax(96px,1fr))] gap-2" role="radiogroup" aria-label="Times">
                                <template x-for="slot in slots" :key="slot.time">
                                    <button type="button" role="radio" @click="time = slot.time" :aria-checked="time === slot.time"
                                        :class="time === slot.time ? 'border-court bg-court text-white' : 'border-line-strong bg-white hover:border-court'"
                                        class="min-h-11 rounded-lg border-2 px-2 font-bold transition" x-text="slot.label"></button>
                                </template>
                            </div>
                            <p x-show="slot" class="mt-2 text-muted">
                                <span x-text="slot ? slot.label + ' to ' + slot.until : ''"></span><span x-text="slot && slot.venue ? ' · ' + slot.venue : ' · Place to arrange with the coach'"></span>
                            </p>
                        </div>

                        @if (! $live || $own)
                            <p class="mt-5 text-muted">{{ $own ? 'Players book here. You can’t book your own calendar.' : 'Bookings open when the profile goes live.' }}</p>
                        @elseif (auth()->check())
                            <form method="POST" action="{{ route('coaches.book', $coach) }}" class="mt-5 flex flex-col gap-4" x-show="time" x-cloak>
                                @csrf
                                <input type="hidden" name="date" :value="date">
                                <input type="hidden" name="time" :value="time">

                                <fieldset x-data="{ lesson: @js(old('lesson', 'private')) }">
                                    <legend class="font-bold">Lesson</legend>
                                    <div class="mt-1 flex flex-wrap gap-x-5">
                                        @foreach ($lessonsOffered as $value => $label)
                                            <label class="flex min-h-11 cursor-pointer items-center gap-2"><input type="radio" name="lesson" value="{{ $value }}" x-model="lesson" class="size-5 accent-court">{{ $label }}</label>
                                        @endforeach
                                    </div>
                                    @if (isset($lessonsOffered['group']))
                                        <label x-show="lesson === 'group'" class="mt-2 flex items-center gap-3">
                                            <span>Players</span>
                                            <select name="players" class="site-field w-24">
                                                @foreach (range(2, \App\Models\CoachBooking::MAX_PLAYERS) as $count)
                                                    <option value="{{ $count }}" @selected((int) old('players', 2) === $count)>{{ $count }}</option>
                                                @endforeach
                                            </select>
                                        </label>
                                    @endif
                                    @error('lesson') <p class="mt-1 font-bold text-[#b42318]">{{ $message }}</p> @enderror
                                </fieldset>

                                <div class="flex flex-col gap-1.5">
                                    <label for="message" class="font-bold">Note for {{ $coach->first_name }} <span class="font-normal text-muted">(optional)</span></label>
                                    <textarea id="message" name="message" rows="3" maxlength="1000" class="site-field h-auto py-2" placeholder="Your level, what you’d like to work on">{{ old('message') }}</textarea>
                                    @error('message') <p class="font-bold text-[#b42318]">{{ $message }}</p> @enderror
                                </div>

                                <button class="site-btn-ball min-h-14 text-base sm:text-lg" x-text="slot ? 'Book ' + shortDay + ', ' + slot.label : 'Book'">Book</button>
                                <p class="text-sm text-muted">Booking as {{ auth()->user()->name }}. You can cancel here or on your account page.</p>
                            </form>
                        @else
                            <div class="mt-5 flex flex-col gap-2" x-show="time" x-cloak>
                                <a :href="signInUrl(@js(route('coaches.book.sign-in', $coach)))" href="{{ route('coaches.book.sign-in', $coach) }}" data-no-prefetch data-reload class="site-btn-ball min-h-14 text-base sm:text-lg">Sign in to book</a>
                                <span class="text-muted">New here? <a href="{{ route('register') }}" class="site-link">Create a free account</a>, then book.</span>
                            </div>
                        @endif
                    </div>
                @endif
            </div>
        </aside>
    </div>
</x-site>
