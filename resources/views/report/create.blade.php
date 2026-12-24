{{-- /report: "Report a mistake" from the footer and the Contact page. Laid out like /contact: the form on the left,
     what happens next on the right. The wording is in Content > Pages > "Report a mistake"; what people send lands in Reports. --}}
@php
    use App\Models\Venue;

    $crumbs = [['Home', route('home')], [page_text('report.title'), route('reports.create')]];
    $kind = old('kind', $kind);
    $venueName = old('venue_name', $picked);
@endphp

<x-site :title="page_text('report.title')" :description="page_text('report.intro')" :canonical="route('reports.create')" :breadcrumbs="$crumbs">
    <div class="bg-surface">
        <div class="site-wrap grid gap-8 pt-8 pb-10 sm:gap-10 sm:pb-16 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)] lg:gap-12">
            <div class="flex min-w-0 flex-col gap-6">
                <nav aria-label="Breadcrumb" class="flex flex-wrap gap-1.5 text-muted">
                    <a href="{{ route('home') }}" class="site-link font-normal">Home</a><span aria-hidden="true">›</span><span>{{ page_text('report.title') }}</span>
                </nav>
                <header class="flex flex-col gap-3">
                    <h1 class="font-display text-[28px] leading-[33px] font-bold sm:text-5xl sm:leading-[52px]">{{ page_text('report.title') }}</h1>
                    <p class="text-base leading-[25px] text-muted sm:text-lg sm:leading-7">{{ page_text('report.intro') }}</p>
                </header>

                <section id="tell-us" class="site-card scroll-mt-24 p-5 sm:p-8" aria-labelledby="report-form-h">
                    @if (session('report_sent'))
                        <div role="status">
                            <h2 id="report-form-h" class="font-display text-[24px] leading-[29px] font-bold sm:text-[28px] sm:leading-[34px]">{{ page_text('report.sent_title') }}</h2>
                            <p class="mt-2 text-base sm:text-lg">{{ page_text('report.sent_text') }}</p>
                            <p class="mt-5 flex flex-wrap gap-3">
                                <a href="{{ route('reports.create') }}" class="site-btn-outline">Tell us something else</a>
                                <a href="{{ route('play') }}" class="site-btn-primary">Back to Find play</a>
                            </p>
                        </div>
                    @else
                        <form
                            method="POST"
                            action="{{ route('reports.store') }}"
                            class="grid gap-5"
                            x-data="{ kind: @js($kind), venueName: @js($venueName ?? ''), venues: @js($venues) }"
                        >
                            @csrf
                            <div class="hidden" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

                            <fieldset class="grid gap-3">
                                <legend id="report-form-h" class="mb-3 font-display text-[19px] leading-[24px] font-bold sm:text-[22px] sm:leading-7">{{ page_text('report.choose') }}</legend>
                                <div class="grid gap-3 sm:grid-cols-2">
                                    @foreach (['incorrect_details' => ['wrong', 'pencil'], 'new_court' => ['missing', 'map-pin'], 'new_coach' => ['coach', 'user-plus']] as $value => [$text, $icon])
                                        <label @class(['flex cursor-pointer gap-3 rounded-xl border-2 border-line bg-white p-4 transition hover:border-court has-checked:border-court has-checked:bg-court-soft', 'sm:col-span-2' => $value === 'new_coach'])>
                                            <input type="radio" name="kind" value="{{ $value }}" x-model="kind" required @checked($kind === $value) class="mt-1 size-5 shrink-0 accent-court">
                                            <span class="flex flex-col gap-1">
                                                <span class="flex items-center gap-2 font-bold"><x-icon :name="$icon" class="size-5 text-court" /> {{ page_text("report.{$text}_title") }}</span>
                                                <span class="text-muted">{{ page_text("report.{$text}_text") }}</span>
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                                @error('kind') <p class="font-bold text-[#b42318]">Choose one of these first.</p> @enderror
                            </fieldset>

                            {{-- Something wrong: which venue. The list holds every venue on the site; anything else typed is kept as written. --}}
                            <div x-show="kind === 'incorrect_details'" x-cloak class="flex flex-col gap-1.5">
                                <label for="report-venue" class="font-bold">Which venue?</label>
                                <input id="report-venue" name="venue_name" list="report-venues" x-model="venueName" :disabled="kind !== 'incorrect_details'" value="{{ $venueName }}" autocomplete="off" maxlength="150" class="site-field" placeholder="Start typing its name or suburb">
                                <input type="hidden" name="venue" :value="venues[venueName] ?? ''" :disabled="kind !== 'incorrect_details'">
                                <datalist id="report-venues">
                                    @foreach ($venues as $label => $slug)
                                        <option value="{{ $label }}"></option>
                                    @endforeach
                                </datalist>
                                <p class="text-sm text-muted" x-show="venueName && ! venues[venueName]">Not in the list? That’s fine: tell us its name and suburb.</p>
                            </div>

                            {{-- A court or a coach is missing: where. --}}
                            <div x-show="kind === 'new_court' || kind === 'new_coach'" x-cloak class="grid gap-4 sm:grid-cols-[10rem_minmax(0,1fr)]">
                                <div class="flex flex-col gap-1.5">
                                    <label for="report-state" class="font-bold">State</label>
                                    <select id="report-state" name="state" class="site-field" :disabled="kind !== 'new_court' && kind !== 'new_coach'">
                                        <option value="">Choose</option>
                                        @foreach (Venue::STATES as $state)
                                            <option value="{{ $state }}" @selected(old('state') === $state)>{{ $state }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="flex flex-col gap-1.5">
                                    <label for="report-area" class="font-bold" x-text="kind === 'new_coach' ? 'Suburb or area they coach in' : 'Suburb or town'">Suburb or town</label>
                                    <input id="report-area" name="area" value="{{ old('area') }}" maxlength="150" class="site-field" :disabled="kind !== 'new_court' && kind !== 'new_coach'">
                                </div>
                            </div>

                            <div x-show="kind" x-cloak class="grid gap-5">
                                <div class="flex flex-col gap-1.5">
                                    <label for="details" class="font-bold" x-text="{ new_court: 'Where is the court, and what’s there?', new_coach: 'Who is the coach, and how can we reach them?' }[kind] ?? 'What should we change?'">What should we change?</label>
                                    <textarea id="details" name="details" rows="4" required class="site-field min-h-32 py-3"
                                        :placeholder="{ new_court: 'How many courts, indoor or outdoor, the park or hall, and the street', new_coach: 'Their name, the club or venues they coach at, and a website, email or phone if you know it' }[kind] ?? 'What’s wrong or missing, and what it should say'">{{ old('details') }}</textarea>
                                    @error('details') <p class="font-bold text-[#b42318]">{{ $message }}</p> @enderror
                                </div>
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <div class="flex flex-col gap-1.5">
                                        <label for="report-name" class="font-bold">Your name <span class="font-normal text-muted">(optional)</span></label>
                                        <input id="report-name" name="name" value="{{ old('name') }}" autocomplete="name" maxlength="100" class="site-field">
                                    </div>
                                    <div class="flex flex-col gap-1.5">
                                        <label for="report-email" class="font-bold">Email, if we can ask you about it <span class="font-normal text-muted">(optional)</span></label>
                                        <input id="report-email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" class="site-field">
                                        @error('email') <p class="font-bold text-[#b42318]">{{ $message }}</p> @enderror
                                    </div>
                                </div>
                                <div>
                                    <button class="site-btn-primary min-h-14 text-base sm:text-lg">Send to the team</button>
                                </div>
                            </div>
                        </form>
                    @endif
                </section>
            </div>

            <aside class="flex flex-col gap-6 lg:pt-12" aria-labelledby="next-h">
                <div class="site-card flex flex-col gap-4 p-6">
                    <h2 id="next-h" class="font-display text-[24px] leading-[29px] font-bold sm:text-[28px] sm:leading-[34px]">{{ page_text('report.next_title') }}</h2>
                    <ol class="flex flex-col gap-3">
                        @foreach ([1, 2, 3] as $step)
                            <li class="flex gap-3">
                                <span class="grid size-8 shrink-0 place-items-center rounded-full bg-court-soft font-bold text-court">{{ $step }}</span>
                                <span class="pt-1">{{ page_text("report.next_{$step}") }}</span>
                            </li>
                        @endforeach
                    </ol>
                </div>
                <a href="{{ route('clubs.home') }}" class="site-card group flex flex-col gap-1 p-6 text-navy no-underline transition hover:shadow-[0_12px_32px_rgb(15_27_45/0.15)]">
                    <span class="flex items-center justify-between gap-3 font-display text-[19px] leading-[24px] font-semibold group-hover:text-court sm:text-[22px] sm:leading-7">
                        {{ page_text('report.club_title') }} <x-icon name="chevron-right" class="size-5 shrink-0 text-court" />
                    </span>
                    <span class="text-muted">{{ page_text('report.club_text') }}</span>
                </a>
            </aside>
        </div>
    </div>
</x-site>
