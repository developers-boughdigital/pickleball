@php
    $editing = $session->exists;
    $mine = old('session_form') === ($session->id ?? 'new');
    $clubId = $mine ? old('club_id', $session->club_id) : $session->club_id;
    $venueId = $mine ? old('venue_id', $session->venue_id) : $session->venue_id;
    // club id => its venues, for the venue list that follows the club picked.
    $venuesByClub = $clubs->mapWithKeys(fn ($club) => [$club->id => $club->venues->map(fn ($venue) => ['id' => $venue->id, 'name' => $venue->name.($venue->suburb ? ', '.$venue->suburb : '')])->values()]);
    $title = $editing ? 'Edit session' : 'Add session';
@endphp

<x-admin.layout :title="$title" :breadcrumb="['Directory', 'Sessions', $title]">
    <x-admin.page-header :title="$title" :subtitle="$editing ? $session->club?->name.' · '.$session->timeRange() : 'A regular session at one of the club’s venues. Players book it on the session’s page.'">
        <a href="{{ $editing ? route('admin.sessions.show', $session) : route('admin.sessions.index') }}" class="btn-outline">Cancel</a>
    </x-admin.page-header>

    <form method="POST" action="{{ $editing ? route('admin.sessions.update', $session) : route('admin.sessions.store') }}" class="card mt-4 p-4 sm:p-5"
        x-data="{ club: @js($clubId), venue: @js($venueId), venues: @js($venuesByClub), get options() { return this.venues[this.club] ?? [] } }"
        x-init="$watch('club', () => { if (! options.some(v => v.id === venue)) venue = options[0]?.id ?? '' })">
        @csrf
        @if ($editing) @method('PUT') @endif

        @if ($errors->any())
            <div class="mb-4 rounded-lg bg-red-50 p-3 text-sm text-red-700">
                @foreach ($errors->all() as $error) <p>{{ $error }}</p> @endforeach
            </div>
        @endif

        <div class="mb-3 grid gap-3 sm:grid-cols-2">
            <label class="grid gap-1 text-sm">
                <span class="font-medium">Club</span>
                <select name="club_id" class="field" x-model="club" required>
                    <option value="">Pick a club</option>
                    @foreach ($clubs as $club)
                        <option value="{{ $club->id }}" @selected($clubId === $club->id)>{{ $club->name }}{{ $club->ref ? ' ('.$club->ref.')' : '' }}{{ $club->status !== 'published' ? ' · draft' : '' }}</option>
                    @endforeach
                </select>
            </label>
            <label class="grid gap-1 text-sm">
                <span class="font-medium">Venue</span>
                <select name="venue_id" class="field" x-model="venue" required :disabled="! options.length">
                    <template x-for="option in options" :key="option.id">
                        <option :value="option.id" x-text="option.name" :selected="option.id === venue"></option>
                    </template>
                </select>
                <span class="text-xs text-muted" x-show="club && ! options.length" x-cloak>This club isn’t linked to a venue yet. Link one on the club’s page first.</span>
            </label>
        </div>

        @include('admin.clubs.partials.session-fields', ['club' => null, 'session' => $session])

        <div class="mt-4 flex gap-2">
            <button class="btn-gold">{{ $editing ? 'Save changes' : 'Add session' }}</button>
            <a href="{{ $editing ? route('admin.sessions.show', $session) : route('admin.sessions.index') }}" class="btn-outline">Cancel</a>
        </div>
    </form>
</x-admin.layout>
