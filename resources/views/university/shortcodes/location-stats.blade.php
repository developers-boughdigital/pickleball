{{-- [location-stats suburb="briar-hill"]: live counts from the directory. --}}
<aside class="not-prose my-8 rounded-[20px] bg-court-soft p-6" aria-label="Pickleball in {{ $name }}">
    <p class="font-bold text-court-deep">Pickleball in {{ $name }} today</p>
    <dl class="mt-3 flex flex-wrap gap-8">
        @foreach (['venues' => 'Venues', 'clubs' => 'Clubs'] as $key => $label)
            <div>
                <dd class="font-display text-[44px] leading-none font-bold text-court-deep">{{ number_format($counts[$key]) }}</dd>
                <dt class="mt-1 text-court-deep">{{ $counts[$key] === 1 ? rtrim($label, 's') : $label }}</dt>
            </div>
        @endforeach
    </dl>
    <p class="mt-3 text-sm text-court-deep">From The Dink Circle directory.</p>
</aside>
