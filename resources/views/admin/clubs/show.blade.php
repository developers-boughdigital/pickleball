@php
    use App\Models\Club;

    $yesNo = fn (?bool $value) => $value === null ? 'Unknown' : ($value ? 'Yes' : 'No');
    $details = fn (array $rows) => array_filter($rows, fn ($value) => filled($value));
    $short = fn (string $url) => preg_replace('~^https?://(www\.)?~', '', rtrim($url, '/'));
@endphp

<x-admin.layout :title="$club->name" :breadcrumb="['Clubs', $club->name]">
    <a href="{{ route('admin.clubs.index') }}" class="inline-flex items-center gap-1 text-sm text-muted hover:text-ink-950">
        <x-icon name="chevron-left" class="size-4" /> Clubs
    </a>

    <div class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <x-admin.form-heading icon="users">
            <h1 class="font-display text-2xl leading-7 font-bold sm:text-[28px] sm:leading-8">{{ $club->name }}</h1>
            <p class="flex flex-wrap items-center gap-2 text-sm text-muted">
                <span class="font-mono">{{ $club->ref }}</span>
                <span class="{{ $club->statusBadge() }}">{{ $club->label('status') }}</span>
                <span class="{{ $club->recordStatusBadge() }}">{{ $club->label('record_status') }}</span>
                @if ($club->location()) <span>{{ $club->location() }}</span> @endif
            </p>
        </x-admin.form-heading>

        <div class="flex items-center gap-2">
            <x-admin.publish-toggle type="clubs" :listing="$club" labelled />
            @can('clubs.delete')
                <form method="POST" action="{{ route('admin.clubs.destroy', $club) }}" @submit="confirm(@js("Delete {$club->name}?")) || $event.preventDefault()">
                    @csrf
                    @method('DELETE')
                    <button class="btn-outline text-red-600 hover:bg-red-50">
                        <x-icon name="trash" class="size-4" />
                        Delete
                    </button>
                </form>
            @endcan
            @can('clubs.update')
                <a href="{{ route('admin.clubs.edit', $club) }}" class="btn-gold">
                    <x-icon name="pencil" class="size-4" />
                    Edit
                </a>
            @endcan
        </div>
    </div>

    <div class="mt-4 grid gap-3 xl:grid-cols-3">
        <div class="space-y-3 xl:col-span-2">
            @if ($club->short_description || $club->description)
                <section class="card space-y-2 p-4 text-sm sm:p-5">
                    @if ($club->short_description) <p class="font-medium">{{ $club->short_description }}</p> @endif
                    @if ($club->description) <p class="whitespace-pre-line text-muted">{{ $club->description }}</p> @endif
                </section>
            @endif

            <x-admin.location-pages :listing="$club" />

            <section class="card p-3 sm:p-4">
                <h2 class="mb-3 font-display text-lg leading-6 font-bold">Where they play</h2>
                @forelse ($club->venues as $venue)
                    <div class="flex items-center justify-between gap-3 border-b border-line py-2 text-sm last:border-0">
                        <div class="min-w-0">
                            @can('venues.view')
                                <a href="{{ route('admin.venues.show', $venue) }}" class="font-medium hover:underline">{{ $venue->name }}</a>
                            @else
                                <span class="font-medium">{{ $venue->name }}</span>
                            @endcan
                            <span class="ml-1 font-mono text-xs text-muted">{{ $venue->ref }}</span>
                            <p class="truncate text-xs text-muted">{{ $venue->fullAddress() }}</p>
                        </div>
                        @if ($venue->pivot->is_primary)
                            <span class="badge-success shrink-0">Main venue</span>
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-muted">No venues linked yet. Import club_venue.csv, or add venue refs when editing the club.</p>
                @endforelse
            </section>

            {{-- Weekly sessions: the venue pages build their schedules from these. --}}
            <section id="sessions" class="card scroll-mt-4 p-3 sm:p-4" x-data="{ adding: @js(old('session_form') === 'new') }">
                <div class="mb-3 flex items-center justify-between gap-3">
                    <h2 class="font-display text-lg leading-6 font-bold">Weekly sessions <span class="font-normal text-muted">({{ $club->sessions->count() }})</span></h2>
                    @can('clubs.update')
                        @if ($club->venues->isNotEmpty())
                            <button type="button" class="btn-gold" @click="adding = ! adding" x-show="! adding"><x-icon name="plus" class="size-4" /> Add session</button>
                        @endif
                    @endcan
                </div>

                @can('clubs.update')
                    <form method="POST" action="{{ route('admin.clubs.sessions.store', $club) }}" x-show="adding" x-cloak class="mb-4 rounded-lg border border-brand-300 bg-brand-50/40 p-3 sm:p-4">
                        @csrf
                        <p class="mb-3 text-sm font-semibold">New session</p>
                        @include('admin.clubs.partials.session-fields', ['club' => $club, 'session' => null])
                        <div class="mt-3 flex gap-2">
                            <button class="btn-gold">Save session</button>
                            <button type="button" class="btn-outline" @click="adding = false">Cancel</button>
                        </div>
                    </form>
                @endcan

                @if ($errors->any() && old('session_form'))
                    <div class="mb-3 rounded-lg bg-red-50 p-3 text-sm text-red-700">
                        @foreach ($errors->all() as $error) <p>{{ $error }}</p> @endforeach
                    </div>
                @endif

                @forelse ($club->sessions as $session)
                    <div class="border-b border-line py-2.5 text-sm last:border-0" x-data="{ editing: @js(old('session_form') === $session->id) }">
                        <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                            <div class="min-w-0">
                                <p class="font-medium">
                                    {{ \App\Models\ClubSession::WEEKDAYS[$session->weekday] }}, {{ $session->timeRange() }}
                                    @if ($session->name) <span class="text-muted">· {{ $session->name }}</span> @endif
                                    @if ($session->frequency !== 'weekly') <span class="text-muted">· {{ $session->frequencyLabel() }}</span> @endif
                                    @unless ($session->is_active) <span class="badge-muted ml-1">On a break</span> @endunless
                                    @can('sessions.view')
                                        <a href="{{ route('admin.sessions.show', $session) }}" class="ml-1 text-xs font-medium text-brand-600 hover:underline">Bookings</a>
                                    @endcan
                                </p>
                                <p class="text-xs text-muted">
                                    {{ $session->venue?->name }}
                                    @if ($session->setting) · {{ \App\Models\ClubSession::SETTINGS[$session->setting] }} @endif
                                    · {{ $session->levelLabel() }}
                                    @if ($session->casual_cents !== null) · {{ \App\Models\ClubSession::dollars($session->casual_cents) }} casual @endif
                                    @if ($session->member_cents !== null) · {{ \App\Models\ClubSession::dollars($session->member_cents) }} members @endif
                                    @if ($session->capacity) · {{ $session->capacity }} places @endif
                                </p>
                            </div>
                            @can('clubs.update')
                                <div class="flex items-center">
                                    <button type="button" class="icon-btn-edit" @click="editing = ! editing" title="Edit"><x-icon name="pencil" class="size-4" /><span class="sr-only">Edit</span></button>
                                    <form method="POST" action="{{ route('admin.clubs.sessions.destroy', [$club, $session]) }}" @submit="confirm('Delete this session?') || $event.preventDefault()">
                                        @csrf
                                        @method('DELETE')
                                        <button class="icon-btn-delete" title="Delete"><x-icon name="trash" class="size-4" /><span class="sr-only">Delete</span></button>
                                    </form>
                                </div>
                            @endcan
                        </div>
                        @can('clubs.update')
                            <form method="POST" action="{{ route('admin.clubs.sessions.update', [$club, $session]) }}" x-show="editing" x-cloak class="mt-2.5 rounded-lg border border-line bg-surface p-3 sm:p-4">
                                @csrf
                                @method('PUT')
                                @include('admin.clubs.partials.session-fields', ['club' => $club, 'session' => $session])
                                <div class="mt-3 flex gap-2">
                                    <button class="btn-gold">Save changes</button>
                                    <button type="button" class="btn-outline" @click="editing = false">Cancel</button>
                                </div>
                            </form>
                        @endcan
                    </div>
                @empty
                    <p class="text-sm text-muted">
                        @if ($club->venues->isEmpty())
                            Link a venue to the club first; each session is at one of its venues.
                        @else
                            No sessions yet. Add the club’s regular weekly sessions and they appear on its venue pages as “Next sessions” and “Week at a glance”.
                        @endif
                    </p>
                @endforelse
            </section>

            <section class="card p-3 sm:p-4">
                <h2 class="mb-3 font-display text-lg leading-6 font-bold">Play</h2>
                <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                    @foreach ($details([
                        'Levels' => $club->levelNames(),
                        'Session types' => implode(', ', $club->session_types ?? []),
                        'Leagues' => $club->leagues_text,
                        'Coaches' => $club->coach_names_text,
                        'State affiliation' => $club->state_affiliation,
                    ]) as $label => $text)
                        <div class="flex justify-between gap-3 border-b border-line pb-2">
                            <dt class="shrink-0 text-muted">{{ $label }}</dt>
                            <dd class="text-right">{{ $text }}</dd>
                        </div>
                    @endforeach
                </dl>
                @if ($club->session_times_text)
                    <p class="mt-3 rounded-lg bg-surface p-3 text-sm whitespace-pre-line">{{ $club->session_times_text }}</p>
                @endif

                <ul class="mt-3 flex flex-wrap gap-1.5">
                    @foreach (Club::FEATURES as $key => $label)
                        @php($has = $club->getAttribute($key))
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
                <h2 class="mb-3 font-display text-lg leading-6 font-bold">Fees & booking</h2>
                <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                    @forelse ($details([
                        'Membership (per year)' => $club->money('membership_fee_cents'),
                        'Casual (per session)' => $club->money('casual_fee_cents'),
                        'Court hire (per hour)' => $club->money('court_hire_cents'),
                        'Booking' => $club->label('booking_method'),
                    ]) as $label => $text)
                        <div class="flex justify-between gap-3 border-b border-line pb-2">
                            <dt class="shrink-0 text-muted">{{ $label }}</dt>
                            <dd class="text-right">{{ $text }}</dd>
                        </div>
                    @empty
                        <p class="text-muted">No fees or booking details yet.</p>
                    @endforelse
                </dl>
                @if ($club->membership_notes)
                    <p class="mt-3 text-sm text-muted">{{ $club->membership_notes }}</p>
                @endif
                <div class="mt-3 flex flex-wrap gap-3 text-xs font-medium">
                    @foreach ($details(['Book a session' => $club->booking_url, 'Calendar' => $club->calendar_url]) as $label => $url)
                        <a href="{{ $url }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-brand-600 hover:underline">{{ $label }} <x-icon name="external-link" class="size-3.5" /></a>
                    @endforeach
                </div>
            </section>
        </div>

        <div class="space-y-3">
            <section class="card p-3 sm:p-4">
                <h2 class="mb-3 font-display text-lg leading-6 font-bold">Contact</h2>
                <dl class="space-y-2 text-sm">
                    @forelse ($details([
                        'Email' => $club->email,
                        'Phone' => $club->phone,
                        ...array_combine(Club::SOCIALS, array_map(fn ($key) => $club->getAttribute($key), array_keys(Club::SOCIALS))),
                        'Founded' => $club->year_established,
                        'Members' => $club->member_count ? number_format($club->member_count) : null,
                    ]) as $label => $text)
                        <div class="flex justify-between gap-3 border-b border-line pb-2">
                            <dt class="shrink-0 text-muted">{{ $label }}</dt>
                            <dd class="min-w-0 text-right">
                                @if (in_array($label, Club::SOCIALS))
                                    <a href="{{ $text }}" target="_blank" rel="noopener" class="block truncate text-brand-600 hover:underline">{{ $short($text) }}</a>
                                @elseif ($label === 'Email')
                                    <a href="mailto:{{ $text }}" class="block truncate hover:underline">{{ $text }}</a>
                                @elseif ($label === 'Phone')
                                    <a href="tel:{{ preg_replace('/[^\d+]/', '', $text) }}" class="hover:underline">{{ $text }}</a>
                                @else
                                    {{ $text }}
                                @endif
                            </dd>
                        </div>
                    @empty
                        <p class="text-muted">No contact details yet.</p>
                    @endforelse
                </dl>
            </section>

            <x-admin.listing-managers :listing="$club" />

            <section class="card p-3 sm:p-4">
                <h2 class="mb-3 font-display text-lg leading-6 font-bold">Verification</h2>
                <dl class="space-y-2 text-sm">
                    @foreach ([
                        'Record status' => $club->label('record_status'),
                        'Claim status' => $club->label('claim_status'),
                        'Profile tier' => $club->profile_tier,
                        'Source' => $club->source_type,
                        'Date checked' => $club->checked_at?->format('j M Y'),
                        'Checked by' => $club->checked_by,
                        'Date enriched' => $club->enriched_at?->format('j M Y'),
                        'Last updated' => $club->updated_at?->diffForHumans(),
                    ] as $label => $text)
                        <div class="flex justify-between gap-3 border-b border-line pb-2">
                            <dt class="shrink-0 text-muted">{{ $label }}</dt>
                            <dd class="text-right">{{ $text ?? '—' }}</dd>
                        </div>
                    @endforeach
                </dl>
                @if (str_starts_with((string) $club->source_url, 'http'))
                    <a href="{{ $club->source_url }}" target="_blank" rel="noopener" class="mt-3 inline-flex items-center gap-1 text-xs font-medium text-brand-600 hover:underline">
                        View source <x-icon name="external-link" class="size-3.5" />
                    </a>
                @elseif ($club->source_url)
                    <p class="mt-3 text-xs text-muted">Source: {{ $club->source_url }}</p>
                @endif
                @if ($club->enrichment_evidence)
                    <details class="mt-3 text-xs">
                        <summary class="cursor-pointer font-medium text-muted">Enrichment evidence (admin only)</summary>
                        <p class="mt-2 rounded-lg bg-surface p-3 break-words whitespace-pre-line text-muted">{{ $club->enrichment_evidence }}</p>
                    </details>
                @endif
                @if ($club->notes)
                    <p class="mt-3 rounded-lg bg-amber-50 p-3 text-xs break-words whitespace-pre-line text-amber-900">{{ $club->notes }}</p>
                @endif
            </section>
        </div>
    </div>
</x-admin.layout>
