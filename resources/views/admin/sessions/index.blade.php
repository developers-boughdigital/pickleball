@php
    use App\Models\Club;
    use App\Models\ClubSession;

    $exportQuery = array_filter($filters);
    $result = session('import');
    $importFailed = $errors->import->any();
@endphp

<x-admin.layout title="Sessions" :breadcrumb="['Directory', 'Sessions']">
    <x-admin.page-header title="Sessions" subtitle="Every club’s timetable, and who has booked. Players book on this site.">
        @can('sessions.export')
            <div x-data="{ open: false }" class="relative">
                <button type="button" @click="open = ! open" class="btn-outline">
                    <x-icon name="download" class="size-4" />
                    Export
                    <x-icon name="chevron-down" class="size-3.5 text-muted" />
                </button>
                <div x-show="open" x-transition.origin.top.right x-cloak @click.outside="open = false" class="card absolute right-0 z-20 mt-2 w-60 p-1.5">
                    @foreach (['xlsx' => 'Excel (.xlsx)', 'csv' => 'CSV (.csv)'] as $format => $label)
                        <a href="{{ route('admin.sessions.export', [...$exportQuery, 'format' => $format]) }}" download @click="open = false" class="flex items-center gap-2 rounded-lg px-2.5 py-2 text-sm hover:bg-surface">
                            <x-icon name="file-spreadsheet" class="size-4 text-emerald-600" />
                            {{ $label }}
                        </a>
                    @endforeach
                    <p class="border-t border-line px-2.5 pt-1.5 pb-1 text-xs text-muted">{{ $exportQuery ? 'Only sessions matching your filters.' : 'All sessions.' }} Same columns as the import.</p>
                </div>
            </div>
        @endcan
        @can('sessions.create')
            <a href="{{ route('admin.sessions.create') }}" class="btn-gold">
                <x-icon name="plus" class="size-4" />
                Add session
            </a>
        @endcan
    </x-admin.page-header>

    <div class="mt-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <x-admin.stat label="Sessions" :value="number_format($stats['total'])" :note="number_format($stats['running']).' running'" />
        <a href="{{ route('admin.sessions.index', ['status' => 'live']) }}" class="block rounded-xl transition hover:ring-2 hover:ring-brand-300">
            <x-admin.stat label="On the site" :value="number_format($stats['live'])" note="Running, with the club and venue published" note-class="text-emerald-600" />
        </a>
        <a href="{{ route('admin.sessions.index', ['status' => 'booked']) }}" class="block rounded-xl transition hover:ring-2 hover:ring-brand-300">
            <x-admin.stat label="Places booked" :value="number_format($stats['booked'])" note="From today on. Show the sessions" note-class="text-brand-600" />
        </a>
        <x-admin.stat label="Waiting" :value="number_format($stats['waiting'])" note="On a waitlist for a full session" note-class="text-amber-600" />
    </div>

    @can('sessions.import')
        <details class="card group mt-4 p-0" @if ($result || $importFailed) open @endif>
            <summary class="flex cursor-pointer list-none items-center gap-2 px-4 py-3 text-sm font-semibold [&::-webkit-details-marker]:hidden">
                <x-icon name="upload" class="size-4 text-muted" />
                Import sessions
                <span class="font-normal text-muted">· the sessions sheet, as .xlsx or .csv</span>
                <x-icon name="chevron-down" class="ml-auto size-4 text-muted transition group-open:rotate-180" />
            </summary>
            <div class="space-y-3 border-t border-line px-4 py-3">
                <form method="POST" action="{{ route('admin.sessions.import') }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-2">
                    @csrf
                    <input type="file" name="file" accept=".xlsx,.csv" required aria-label="Sessions spreadsheet"
                        class="field h-auto max-w-full py-1.5 text-sm file:mr-3 file:rounded-md file:border-0 file:bg-surface file:px-3 file:py-1 file:text-sm file:font-medium">
                    <button class="btn-gold"><x-icon name="upload" class="size-4" /> Import</button>
                    <span class="text-xs text-muted">
                        Blank template:
                        <a href="{{ route('admin.sessions.template', ['format' => 'xlsx']) }}" class="font-medium text-brand-600 hover:underline">.xlsx</a> ·
                        <a href="{{ route('admin.sessions.template', ['format' => 'csv']) }}" class="font-medium text-brand-600 hover:underline">.csv</a>
                    </span>
                </form>
                @error('file', 'import') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                <ul class="list-disc space-y-0.5 pl-5 text-xs text-muted">
                    <li>Clubs and venues are matched by their IDs (C0011, V0062), so import those first. A club not yet linked to the venue is linked for you.</li>
                    <li>A row whose Session ID is already here updates that session. A row repeating a session (same club, venue, day and start time) is a duplicate and is skipped.</li>
                    <li>Rows not marked “Ready to publish” are skipped. Optional extra columns: Places (blank is no limit) and Running (Yes or No).</li>
                </ul>

                @if ($result)
                    <div class="rounded-lg bg-surface p-3" x-data="{ show: '' }">
                        <p class="text-sm font-semibold">{{ $result['file'] }}</p>
                        <div class="mt-2 flex flex-wrap items-center gap-2 text-sm">
                            <span class="badge-success">{{ $result['created'] }} added</span>
                            <span class="badge-muted">{{ $result['updated'] }} updated</span>
                            @foreach (['duplicates' => ['badge-muted', 'duplicates skipped'], 'skipped' => ['badge-muted', 'not ready to publish'], 'errors' => ['badge-pending', 'rows not imported'], 'notes' => ['badge-review', 'notes']] as $list => [$badge, $label])
                                @if ($result[$list])
                                    <button type="button" class="{{ $badge }} hover:underline" @click="show = show === @js($list) ? '' : @js($list)">{{ $result[$list.'_count'] }} {{ $label }}</button>
                                @endif
                            @endforeach
                        </div>
                        @foreach (['duplicates' => 'bg-white text-navy', 'skipped' => 'bg-white text-navy', 'errors' => 'bg-amber-50 text-amber-900', 'notes' => 'bg-white text-navy'] as $list => $colours)
                            @if ($result[$list])
                                <ul x-show="show === @js($list)" x-cloak class="mt-3 max-h-64 space-y-1 overflow-auto rounded-lg p-3 text-xs {{ $colours }}">
                                    @foreach ($result[$list] as $line) <li>{{ $line }}</li> @endforeach
                                </ul>
                            @endif
                        @endforeach
                    </div>
                @endif
            </div>
        </details>
    @endcan

    <form method="GET" class="mt-4 grid gap-3 md:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_repeat(4,10rem)]">
        <x-admin.search :value="$filters['search']" placeholder="Search by club, venue, suburb, name or ID" />
        <x-admin.select name="state" :options="array_combine(Club::STATES, Club::STATES)" :selected="$filters['state']" placeholder="All states" />
        <x-admin.select name="weekday" :options="ClubSession::WEEKDAYS" :selected="$filters['weekday']" placeholder="Any day" />
        <x-admin.select name="frequency" :options="ClubSession::FREQUENCIES" :selected="$filters['frequency']" placeholder="Any frequency" />
        <x-admin.select name="status" :options="['running' => 'Running', 'paused' => 'Paused', 'live' => 'On the site', 'offsite' => 'Not on the site', 'booked' => 'Has bookings']" :selected="$filters['status']" placeholder="Any status" />
    </form>

    <div class="card mt-3 overflow-hidden" x-data="publishing(@js($sessions->pluck('id')))">
        @can('sessions.update')
            <x-admin.bulk-bar id="bulk-sessions" :action="route('admin.sessions.bulk', array_filter($filters))" noun="session" :paginator="$sessions"
                force="Publish clubs and venues even if not checked (marks them checked by you)">
                <button name="action" value="on_site" class="btn-outline text-emerald-700" title="Runs them, and publishes their club and venue if they aren’t live yet">
                    <x-icon name="globe" class="size-4" /> Put on the site
                </button>
                <button name="action" value="pause" class="btn-outline text-amber-700" title="Off the site until you put them back. Bookings are kept">
                    <x-icon name="eye-off" class="size-4" /> Pause
                </button>
            </x-admin.bulk-bar>
        @endcan
        <div class="overflow-x-auto">
            <table class="w-full min-w-[980px] text-left">
                <thead class="border-b border-line text-muted">
                    <tr>
                        @can('sessions.update')
                            <th class="w-10 py-2 pl-3">
                                <input type="checkbox" class="size-4 accent-brand-500" aria-label="Select every session on this page"
                                    :checked="page.length && selected.length === page.length" @change="togglePage($event.target.checked)">
                            </th>
                        @endcan
                        <th class="px-3 py-2 font-bold">When</th>
                        <th class="px-3 py-2 font-bold">Club and venue</th>
                        <th class="px-3 py-2 font-bold">Session</th>
                        <th class="px-3 py-2 font-bold">Price</th>
                        <th class="px-3 py-2 font-bold">Booked</th>
                        <th class="px-3 py-2 font-bold">Status</th>
                        <th class="px-3 py-2 text-right font-bold">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line border-t border-line">
                    @forelse ($sessions as $session)
                        @php($onSite = $session->is_active && $session->club?->status === 'published' && $session->venue?->status === 'published')
                        <tr class="transition hover:bg-surface" :class="(all || selected.includes(@js($session->id))) && 'bg-brand-50/60'">
                            @can('sessions.update')
                                <td class="py-2 pl-3">
                                    <input type="checkbox" form="bulk-sessions" name="ids[]" value="{{ $session->id }}" x-model="selected" class="size-4 accent-brand-500" aria-label="Select this session">
                                </td>
                            @endcan
                            <td class="px-3 py-2 whitespace-nowrap">
                                <a href="{{ route('admin.sessions.show', $session) }}" class="font-medium hover:underline">{{ substr(ClubSession::WEEKDAYS[$session->weekday], 0, 3) }} {{ $session->timeRange() }}</a>
                                <p class="text-xs text-muted">
                                    @if ($session->ref) <span class="font-mono">{{ $session->ref }}</span> · @endif
                                    {{ $session->frequencyLabel() }}
                                </p>
                                @if ($session->seasonLabel()) <p class="text-xs text-muted">{{ $session->seasonLabel() }}</p> @endif
                            </td>
                            <td class="max-w-72 px-3 py-2">
                                <a href="{{ route('admin.clubs.show', $session->club) }}#sessions" class="block truncate hover:underline">{{ $session->club?->name }}</a>
                                <p class="truncate text-xs text-muted">{{ $session->venue?->name }}{{ $session->venue?->state ? ', '.$session->venue->state : '' }}</p>
                            </td>
                            <td class="px-3 py-2">
                                <span>{{ $session->name ?: '—' }}</span>
                                <p class="text-xs text-muted">
                                    {{ $session->levelLabel() }}
                                    @if ($session->setting) · {{ ucfirst($session->setting) }} @endif
                                    @if ($session->members_only) · Members only @endif
                                </p>
                            </td>
                            <td class="px-3 py-2 tabular-nums">
                                {{ ClubSession::dollars($session->casual_cents) ?? '—' }}
                                @if ($session->member_cents !== null) <p class="text-xs text-muted">{{ ClubSession::dollars($session->member_cents) }} members</p> @endif
                            </td>
                            <td class="px-3 py-2 tabular-nums">
                                <a href="{{ route('admin.sessions.show', $session) }}" class="whitespace-nowrap hover:underline" title="Places booked from today on{{ $session->capacity ? ', out of '.$session->capacity.' a date' : '' }}">{{ $session->booked_count }}{{ $session->capacity ? ' / '.$session->capacity : '' }}</a>
                                @if ($session->waiting_count) <p class="text-xs text-amber-700">{{ $session->waiting_count }} waiting</p> @endif
                            </td>
                            <td class="px-3 py-2">
                                @if (! $session->is_active)
                                    <span class="badge-muted">Paused</span>
                                @elseif ($onSite)
                                    <span class="badge-success">On the site</span>
                                @else
                                    <span class="badge-pending">Not on the site</span>
                                    <p class="mt-0.5 text-xs text-muted">{{ collect([$session->club?->status !== 'published' ? 'club' : null, $session->venue?->status !== 'published' ? 'venue' : null])->filter()->map(fn ($what) => ucfirst($what))->implode(' and ') }} not published</p>
                                @endif
                            </td>
                            <td class="px-3 py-2">
                                <div class="flex justify-end gap-1.5">
                                    <a href="{{ route('admin.sessions.show', $session) }}" class="icon-btn-view" title="Bookings">
                                        <x-icon name="eye" class="size-4" /><span class="sr-only">Bookings</span>
                                    </a>
                                    @can('sessions.update')
                                        <form method="POST" action="{{ route('admin.sessions.toggle', $session) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button class="icon-btn-edit" title="{{ $session->is_active ? 'Pause' : 'Start again' }}">
                                                @if ($session->is_active) <x-icon name="eye-off" class="size-4" /> @else <x-icon name="play" class="size-4" /> @endif
                                                <span class="sr-only">{{ $session->is_active ? 'Pause' : 'Start again' }}</span>
                                            </button>
                                        </form>
                                        <a href="{{ route('admin.sessions.edit', $session) }}" class="icon-btn-edit" title="Edit">
                                            <x-icon name="pencil" class="size-4" /><span class="sr-only">Edit</span>
                                        </a>
                                    @endcan
                                    @can('sessions.delete')
                                        <form method="POST" action="{{ route('admin.sessions.destroy', $session) }}" @submit="confirm(@js('Delete this session and its bookings?')) || $event.preventDefault()">
                                            @csrf
                                            @method('DELETE')
                                            <button class="icon-btn-delete" title="Delete"><x-icon name="trash" class="size-4" /><span class="sr-only">Delete</span></button>
                                        </form>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ auth()->user()->can('sessions.update') ? 8 : 7 }}" class="px-3 py-6 text-center text-muted">
                                {{ array_filter($filters) ? 'No sessions match your filters.' : 'No sessions yet. Add one, or import the sessions sheet.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-admin.pagination :paginator="$sessions" noun="session" />
    </div>
</x-admin.layout>
