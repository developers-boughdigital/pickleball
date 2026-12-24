{{-- $content is usually cached; the per-visit parts go in at its markers. --}}
@php
    [$top, $main] = explode('<!--preview-->', $content, 2);
    [$beforeSessions, $main] = explode('<!--sessions-->', $main, 2);
    [$afterSessions, $bottom] = explode('<!--tell-us-->', $main, 2);
    [$beforeFaq, $afterFaq] = explode('<!--faq-->', $bottom, 2);
    $level = $area->level();
    $crumbs = [['Home', route('home')], ...collect($area->trail())->map(fn ($step) => [$step->level() === 'australia' ? 'Play' : $step->name(), $step->url()])->all()];
@endphp

<x-site :title="$title" :description="$description" :canonical="$area->url()" :noindex="$drafts" page-type="CollectionPage" :breadcrumbs="$crumbs" :schema="$schema" :faqs-in-page="true" :faq-fills="$faqFills" layout="location">
    {!! $top !!}

    @if ($canPreview)
        <div class="site-wrap mb-6">
            <div @class(['flex flex-wrap items-center justify-between gap-2 rounded-xl px-4 py-3', 'bg-ball-soft ring-1 ring-ball' => $drafts, 'bg-white ring-1 ring-line' => ! $drafts])>
                <span>
                    @if ($drafts)
                        <strong>Previewing drafts.</strong> Only you can see listings that aren’t published yet.
                    @else
                        You’re signed in as an admin. Visitors see published listings only.
                    @endif
                </span>
                <a href="{{ $area->url($drafts ? [] : ['drafts' => 1]) }}" class="site-link">{{ $drafts ? 'Show only published' : 'Preview drafts' }}</a>
            </div>
        </div>
    @endif

    {!! $beforeSessions !!}

    @if ($sessions->isNotEmpty())
        @include('play.partials.sessions')
    @endif

    {!! $afterSessions !!}

    {{-- Tell us about a court --}}
    <section id="tell-us" class="site-wrap scroll-mt-24 pb-8">
        @if (session('report_sent'))
            <div class="rounded-xl bg-gum-soft p-4 sm:p-6" role="status">
                <h2 class="area-h2 text-navy">Thanks, we’ve got it.</h2>
                <p class="mt-2 text-base sm:text-lg">We check every message and add the court once we’ve confirmed it.</p>
            </div>
        @else
            <details class="rounded-xl border border-line bg-white p-4 sm:p-6" @if ($thin || $errors->any()) open @endif>
                <summary class="area-h2 cursor-pointer">Know a court we’re missing{{ $level === 'australia' ? '' : ' in '.$place }}?</summary>
                <p class="mt-2 text-muted">Tell us where it is and we’ll add it. You don’t need an account.</p>
                <form method="POST" action="{{ route('reports.store') }}" class="mt-4 grid gap-4 sm:grid-cols-2">
                    @csrf
                    <input type="hidden" name="kind" value="new_court">
                    <input type="hidden" name="state" value="{{ $area->state }}">
                    <input type="hidden" name="area" value="{{ $level === 'australia' ? '' : $place }}">
                    <div class="hidden" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
                    <div class="flex flex-col gap-1.5 sm:col-span-2">
                        <label for="details" class="font-bold">Where is the court, and what’s there?</label>
                        <textarea id="details" name="details" rows="3" required class="site-field min-h-28 py-3" placeholder="How many courts, indoor or outdoor, the park or hall, and the street">{{ old('details') }}</textarea>
                        @error('details') <p class="font-bold text-[#b42318]">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <label for="report-name" class="font-bold">Your name <span class="font-normal text-muted">(optional)</span></label>
                        <input id="report-name" name="name" value="{{ old('name') }}" autocomplete="name" class="site-field">
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <label for="report-email" class="font-bold">Email, if we can ask you about it <span class="font-normal text-muted">(optional)</span></label>
                        <input id="report-email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" class="site-field">
                        @error('email') <p class="font-bold text-[#b42318]">{{ $message }}</p> @enderror
                    </div>
                    <div class="sm:col-span-2">
                        <button class="site-btn-primary min-h-14 text-base sm:text-lg">Send to the team</button>
                    </div>
                </form>
            </details>
        @endif
    </section>

    {!! $beforeFaq !!}
    @include('play.partials.faq', ['faqs' => \App\Models\Faq::forPath(request()->path(), $faqFills)])
    {!! $afterFaq !!}
</x-site>
