@php
    use App\Models\Venue;

    $yesNo = fn (?bool $value) => $value === null ? 'Unknown' : ($value ? 'Yes' : 'No');
    $details = fn (array $rows) => array_filter($rows, fn ($value) => filled($value));
@endphp

<x-admin.layout :title="$venue->name" :breadcrumb="['Venues', $venue->name]">
    <a href="{{ route('admin.venues.index') }}" class="inline-flex items-center gap-1 text-sm text-muted hover:text-ink-950">
        <x-icon name="chevron-left" class="size-4" /> Venues
    </a>

    <div class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <x-admin.form-heading icon="map-pin">
            <h1 class="font-display text-2xl leading-7 font-bold sm:text-[28px] sm:leading-8">{{ $venue->name }}</h1>
            <p class="flex flex-wrap items-center gap-2 text-sm text-muted">
                <span class="font-mono">{{ $venue->ref }}</span>
                <span class="{{ $venue->statusBadge() }}">{{ $venue->label('status') }}</span>
                <span class="{{ $venue->recordStatusBadge() }}">{{ $venue->label('record_status') }}</span>
                @if ($venue->name_needs_confirming)
                    <span class="badge-pending" title="The map only gave the club’s name for this venue">Name to confirm</span>
                @endif
                @if ($venue->venue_type) <span>{{ $venue->label('venue_type') }}</span> @endif
            </p>
        </x-admin.form-heading>

        <div class="flex items-center gap-2">
            <x-admin.publish-toggle type="venues" :listing="$venue" labelled />
            @can('venues.delete')
                <form method="POST" action="{{ route('admin.venues.destroy', $venue) }}" @submit="confirm(@js("Delete {$venue->name}?")) || $event.preventDefault()">
                    @csrf
                    @method('DELETE')
                    <button class="btn-outline text-red-600 hover:bg-red-50">
                        <x-icon name="trash" class="size-4" />
                        Delete
                    </button>
                </form>
            @endcan
            @can('venues.update')
                <a href="{{ route('admin.venues.edit', $venue) }}" class="btn-gold">
                    <x-icon name="pencil" class="size-4" />
                    Edit
                </a>
            @endcan
        </div>
    </div>

    <div class="mt-4 grid gap-3 xl:grid-cols-3">
        <div class="space-y-3 xl:col-span-2">
            <section class="card p-3 sm:p-4">
                <div class="mb-3 flex items-center justify-between gap-3">
                    <h2 class="font-display text-lg leading-6 font-bold">Location</h2>
                    @if ($venue->mapUrl())
                        <a href="{{ $venue->mapUrl() }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-xs font-medium text-brand-600 hover:underline">
                            Open in Google Maps <x-icon name="external-link" class="size-3.5" />
                        </a>
                    @endif
                </div>
                <p class="text-sm">{{ $venue->fullAddress() ?: 'No address yet.' }}</p>
                <dl class="mt-3 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                    @foreach ($details([
                        'Council (LGA)' => $venue->council,
                        'City or region' => $venue->city,
                        'Coordinates' => $venue->latitude !== null ? "{$venue->latitude}, {$venue->longitude}" : null,
                        'Google place ID' => $venue->google_place_id,
                    ]) as $label => $text)
                        <div class="flex justify-between gap-3 border-b border-line pb-2">
                            <dt class="text-muted">{{ $label }}</dt>
                            <dd class="truncate text-right">{{ $text }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>

            <x-admin.location-pages :listing="$venue" />

            <section class="card p-3 sm:p-4">
                <h2 class="mb-3 font-display text-lg leading-6 font-bold">Courts & facilities</h2>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    @foreach (['Courts' => $venue->court_count, 'Indoor/outdoor' => $venue->label('indoor_outdoor'), 'Surface' => $venue->label('surface'), 'Court lines' => $venue->label('court_lines')] as $label => $text)
                        <div class="rounded-lg bg-surface p-3">
                            <p class="text-xs text-muted">{{ $label }}</p>
                            <p class="mt-0.5 text-sm font-semibold">{{ $text ?? '—' }}</p>
                        </div>
                    @endforeach
                </div>

                <ul class="mt-3 flex flex-wrap gap-1.5">
                    @foreach (Venue::FACILITIES as $key => $label)
                        @php($has = $venue->getAttribute($key))
                        <li @class([
                            'inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-medium ring-1',
                            'bg-emerald-50 text-emerald-700 ring-emerald-200' => $has === true,
                            'bg-red-50 text-red-600 ring-red-200 line-through' => $has === false,
                            'bg-white text-muted ring-slate-200' => $has === null,
                        ]) title="{{ $label }}: {{ $yesNo($has) }}">
                            @if ($has === true) <x-icon name="check" class="size-3" /> @endif
                            {{ $label }}{{ $has === null ? '?' : '' }}
                        </li>
                    @endforeach
                </ul>
            </section>

            <section class="card p-3 sm:p-4">
                <h2 class="mb-3 font-display text-lg leading-6 font-bold">Booking & contact</h2>
                <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                    @php($links = ['Website' => $venue->website, 'Booking link' => $venue->booking_url])
                    @forelse ($details([
                        'Court hire per hour' => $venue->money('court_hire_cents'),
                        'Price notes' => $venue->price_notes,
                        'Opening hours' => $venue->opening_hours_text,
                        'Phone' => $venue->phone,
                        ...$links,
                    ]) as $label => $text)
                        <div class="flex justify-between gap-3 border-b border-line pb-2">
                            <dt class="shrink-0 text-muted">{{ $label }}</dt>
                            <dd class="min-w-0 text-right">
                                @if (isset($links[$label]))
                                    <a href="{{ $text }}" target="_blank" rel="noopener" class="block truncate text-brand-600 hover:underline">{{ preg_replace('~^https?://(www\.)?~', '', rtrim($text, '/')) }}</a>
                                @elseif ($label === 'Phone')
                                    <a href="tel:{{ preg_replace('/[^\d+]/', '', $text) }}" class="hover:underline">{{ $text }}</a>
                                @else
                                    {{ $text }}
                                @endif
                            </dd>
                        </div>
                    @empty
                        <p class="text-muted">No booking or contact details yet.</p>
                    @endforelse
                </dl>
            </section>

            <section class="card p-3 sm:p-4">
                <h2 class="mb-3 font-display text-lg leading-6 font-bold">Clubs that play here</h2>
                @forelse ($venue->clubs as $club)
                    <div class="flex items-center justify-between gap-3 border-b border-line py-2 text-sm last:border-0">
                        <div class="min-w-0">
                            @can('clubs.view')
                                <a href="{{ route('admin.clubs.show', $club) }}" class="font-medium hover:underline">{{ $club->name }}</a>
                            @else
                                <span class="font-medium">{{ $club->name }}</span>
                            @endcan
                            <span class="ml-1 font-mono text-xs text-muted">{{ $club->ref }}</span>
                        </div>
                        @if ($club->pivot->is_primary)
                            <span class="badge-success shrink-0">Main venue</span>
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-muted">No clubs linked yet. Import club_venue.csv, or add this venue on a club.</p>
                @endforelse
            </section>
        </div>

        <div class="space-y-3 self-start">
        <x-admin.listing-managers :listing="$venue" />

        <section class="card p-3 sm:p-4">
            <h2 class="mb-3 font-display text-lg leading-6 font-bold">Verification</h2>
            <dl class="space-y-2 text-sm">
                @foreach ([
                    'Record status' => $venue->label('record_status'),
                    'Claim status' => $venue->label('claim_status'),
                    'Profile tier' => $venue->profile_tier,
                    'Source' => $venue->source_type,
                    'Date checked' => $venue->checked_at?->format('j M Y'),
                    'Checked by' => $venue->checked_by,
                    'Date enriched' => $venue->enriched_at?->format('j M Y'),
                    'Last updated' => $venue->updated_at?->diffForHumans(),
                ] as $label => $text)
                    <div class="flex justify-between gap-3 border-b border-line pb-2">
                        <dt class="shrink-0 text-muted">{{ $label }}</dt>
                        <dd class="text-right">{{ $text ?? '—' }}</dd>
                    </div>
                @endforeach
            </dl>
            @if (str_starts_with((string) $venue->source_url, 'http'))
                <a href="{{ $venue->source_url }}" target="_blank" rel="noopener" class="mt-3 inline-flex items-center gap-1 text-xs font-medium text-brand-600 hover:underline">
                    View source <x-icon name="external-link" class="size-3.5" />
                </a>
            @elseif ($venue->source_url)
                <p class="mt-3 text-xs text-muted">Source: {{ $venue->source_url }}</p>
            @endif
            @if ($venue->notes)
                <p class="mt-3 rounded-lg bg-amber-50 p-3 text-xs break-words whitespace-pre-line text-amber-900">{{ $venue->notes }}</p>
            @endif
        </section>
        </div>
    </div>
</x-admin.layout>
