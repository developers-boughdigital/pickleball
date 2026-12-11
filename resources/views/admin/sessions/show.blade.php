@php
    use App\Models\ClubSession;

    $title = ($session->name ?: 'Session').' · '.ClubSession::WEEKDAYS[$session->weekday].' '.$session->timeRange();
@endphp

<x-admin.layout :title="$title" :breadcrumb="['Directory', 'Sessions', $session->club?->name]">
    <x-admin.page-header :title="$title" :subtitle="$session->club?->name.' at '.$session->venue?->name">
        @if ($onSite && $dates->isNotEmpty())
            <a href="{{ $session->bookingUrl($dates->first()->date) }}" target="_blank" class="btn-outline">
                <x-icon name="external-link" class="size-4" /> Booking page
            </a>
        @endif
        @can('sessions.update')
            <a href="{{ route('admin.sessions.edit', $session) }}" class="btn-gold"><x-icon name="pencil" class="size-4" /> Edit</a>
        @endcan
    </x-admin.page-header>

    @unless ($onSite)
        <p class="mt-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">
            Players can’t see or book this session:
            {{ collect([
                ! $session->is_active ? 'it’s paused' : null,
                $session->club?->status !== 'published' ? 'the club isn’t published' : null,
                $session->venue?->status !== 'published' ? 'the venue isn’t published' : null,
            ])->filter()->implode(', and ') }}.
        </p>
    @endunless

    <div class="mt-4 grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <section class="card p-4" aria-labelledby="dates-h">
            <h2 id="dates-h" class="font-display text-lg font-bold">Coming dates</h2>
            <p class="text-sm text-muted">{{ $session->capacity ? $session->capacity.' places a date. When one frees up, the first person waiting gets it.' : 'No limit on places, so nobody waits.' }}</p>

            @forelse ($dates as $day)
                <div class="mt-4 border-t border-line pt-3">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <h3 class="font-bold">{{ $day->date->format('l j F') }}</h3>
                        <span class="text-sm text-muted">
                            {{ $day->booked->count() }}{{ $session->capacity ? ' of '.$session->capacity : '' }} booked
                            @if ($day->waiting->isNotEmpty()) · {{ $day->waiting->count() }} waiting @endif
                        </span>
                    </div>
                    @if ($day->booked->isEmpty() && $day->waiting->isEmpty())
                        <p class="mt-1 text-sm text-muted">No bookings yet.</p>
                    @else
                        <ul class="mt-2 divide-y divide-line text-sm">
                            @foreach ([...$day->booked, ...$day->waiting] as $booking)
                                <li class="flex flex-wrap items-center justify-between gap-2 py-1.5">
                                    <span class="min-w-0">
                                        <span class="font-medium">{{ $booking->user?->name }}</span>
                                        <span class="text-muted">· {{ $booking->user?->email }}</span>
                                        @if ($booking->isWaiting()) <span class="badge-pending ml-1">Waiting {{ $loop->iteration - $day->booked->count() }}</span> @endif
                                    </span>
                                    <span class="flex items-center gap-2 text-xs text-muted">
                                        {{ $booking->isWaiting() ? 'Joined' : 'Booked' }} {{ ($booking->queued_at ?? $booking->created_at)?->timezone($session->timezone())->format('j M, g:ia') }}
                                        @can('sessions.update')
                                            <form method="POST" action="{{ route('admin.sessions.bookings.cancel', [$session, $booking]) }}" @submit="confirm(@js('Cancel '.$booking->user?->name.'’s '.($booking->isWaiting() ? 'place on the waitlist' : 'booking').'?')) || $event.preventDefault()">
                                                @csrf
                                                @method('DELETE')
                                                <button class="font-medium text-red-600 hover:underline">Cancel</button>
                                            </form>
                                        @endcan
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @empty
                <p class="mt-3 text-sm text-muted">No dates coming up: the session is outside its season or has no dates in the next {{ ClubSession::BOOKING_DAYS }} days.</p>
            @endforelse
        </section>

        <aside class="card p-4 text-sm">
            <h2 class="font-display text-lg font-bold">Details</h2>
            <dl class="mt-2 space-y-2">
                @foreach ([
                    'Session ID' => $session->ref,
                    'Club' => $session->club?->name,
                    'Venue' => collect([$session->venue?->name, $session->venue?->suburb, $session->venue?->state])->filter()->unique()->implode(', '),
                    'How often' => $session->frequencyLabel(),
                    'Season' => $session->seasonLabel(),
                    'Level' => $session->levelLabel(),
                    'Courts' => $session->setting ? ClubSession::SETTINGS[$session->setting] : null,
                    'Price' => collect([ClubSession::dollars($session->casual_cents) ? ClubSession::dollars($session->casual_cents).' casual' : null, ClubSession::dollars($session->member_cents) ? ClubSession::dollars($session->member_cents).' members' : null])->filter()->implode(', '),
                    'Who can book' => $session->members_only ? 'Members only' : 'Anyone',
                    'Notes' => $session->notes,
                    'Checked' => collect([$session->checked_on?->format('j M Y'), $session->checked_by])->filter()->implode(' by '),
                ] as $label => $text)
                    @if (filled($text))
                        <div>
                            <dt class="text-muted">{{ $label }}</dt>
                            <dd>{{ $text }}</dd>
                        </div>
                    @endif
                @endforeach
                @if ($session->source_url)
                    <div>
                        <dt class="text-muted">Source</dt>
                        <dd class="truncate"><a href="{{ $session->source_url }}" target="_blank" rel="noopener" class="text-brand-600 hover:underline">{{ $session->source_url }}</a></dd>
                    </div>
                @endif
            </dl>
            <a href="{{ route('admin.clubs.show', $session->club) }}#sessions" class="mt-3 inline-block font-medium text-brand-600 hover:underline">All of the club’s sessions</a>
        </aside>
    </div>
</x-admin.layout>
