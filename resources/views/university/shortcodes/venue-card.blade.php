{{-- [venue-card id="..."]: one venue from the directory. --}}
<a href="{{ route('explore.venue', $venue) }}" class="not-prose site-card my-8 flex flex-col gap-1 p-6 text-navy no-underline transition hover:shadow-[0_12px_32px_rgb(15_27_45/0.14)]">
    <span class="font-bold text-gum-text">Venue</span>
    <span class="site-h3 text-court">{{ $venue->name }}</span>
    <span class="text-muted">{{ $venue->fullAddress() ?: collect([$venue->suburb, $venue->state])->filter()->implode(', ') }}</span>
    @if ($venue->court_count || $venue->indoor_outdoor)
        <span class="text-muted">{{ collect([$venue->court_count ? $venue->court_count.' '.str('court')->plural($venue->court_count) : null, \App\Models\Venue::SETTINGS[$venue->indoor_outdoor] ?? null])->filter()->implode(' · ') }}</span>
    @endif
</a>
