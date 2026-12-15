@php
    use App\Models\Coach;

    $exportQuery = array_filter($filters);
    $result = session('import');
    $importFailed = $errors->import->any();
@endphp

<x-admin.layout title="Coaches" :breadcrumb="['Directory', 'Coaches']">
    <x-admin.page-header title="Coaches" subtitle="The coaches sheet, and coaches who sign up on the site. Nobody goes live without saying yes to being listed.">
        @can('coaches.export')
            <div x-data="{ open: false }" class="relative">
                <button type="button" @click="open = ! open" class="btn-outline">
                    <x-icon name="download" class="size-4" />
                    Export
                    <x-icon name="chevron-down" class="size-3.5 text-muted" />
                </button>
                <div x-show="open" x-transition.origin.top.right x-cloak @click.outside="open = false" class="card absolute right-0 z-20 mt-2 w-60 p-1.5">
                    @foreach (['xlsx' => 'Excel (.xlsx)', 'csv' => 'CSV (.csv)'] as $format => $label)
                        <a href="{{ route('admin.coaches.export', [...$exportQuery, 'format' => $format]) }}" download @click="open = false" class="flex items-center gap-2 rounded-lg px-2.5 py-2 text-sm hover:bg-surface">
                            <x-icon name="file-spreadsheet" class="size-4 text-emerald-600" />
                            {{ $label }}
                        </a>
                    @endforeach
                    <p class="border-t border-line px-2.5 pt-1.5 pb-1 text-xs text-muted">{{ $exportQuery ? 'Only coaches matching your filters.' : 'All coaches.' }} Same columns as the coaches sheet.</p>
                </div>
            </div>
        @endcan
        @can('coaches.create')
            <a href="{{ route('admin.coaches.create') }}" class="btn-gold">
                <x-icon name="plus" class="size-4" />
                Add coach
            </a>
        @endcan
    </x-admin.page-header>

    <div class="mt-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <x-admin.stat label="Coaches" :value="number_format($stats['total'])" :note="number_format($stats['accounts']).' run their own profile'" />
        <a href="{{ route('admin.coaches.index', ['status' => 'pending']) }}" class="block rounded-xl transition hover:ring-2 hover:ring-brand-300">
            <x-admin.stat label="Waiting for review" :value="number_format($stats['pending'])" note="Signed up on the site. Show them" note-class="text-amber-600" />
        </a>
        <a href="{{ route('admin.coaches.index', ['status' => 'published']) }}" class="block rounded-xl transition hover:ring-2 hover:ring-brand-300">
            <x-admin.stat label="Published" :value="number_format($stats['published'])" note="Live on the site" note-class="text-emerald-600" />
        </a>
        <a href="{{ route('admin.coaches.index', ['consent' => 'not_asked']) }}" class="block rounded-xl transition hover:ring-2 hover:ring-brand-300">
            <x-admin.stat label="Consent not asked" :value="number_format($stats['notAsked'])" :note="number_format($stats['consent']).' have said yes'" note-class="text-brand-600" />
        </a>
    </div>

    @can('coaches.import')
        <details class="card group mt-4 p-0" @if ($result || $importFailed) open @endif>
            <summary class="flex cursor-pointer list-none items-center gap-2 px-4 py-3 text-sm font-semibold [&::-webkit-details-marker]:hidden">
                <x-icon name="upload" class="size-4 text-muted" />
                Import coaches
                <span class="font-normal text-muted">· the coaches sheet, as .xlsx or .csv</span>
                <x-icon name="chevron-down" class="ml-auto size-4 text-muted transition group-open:rotate-180" />
            </summary>
            <div class="space-y-3 border-t border-line px-4 py-3">
                <form method="POST" action="{{ route('admin.coaches.import') }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-2">
                    @csrf
                    <input type="file" name="file" accept=".xlsx,.csv" required aria-label="Coaches spreadsheet"
                        class="field h-auto max-w-full py-1.5 text-sm file:mr-3 file:rounded-md file:border-0 file:bg-surface file:px-3 file:py-1 file:text-sm file:font-medium">
                    <button class="btn-gold"><x-icon name="upload" class="size-4" /> Import</button>
                    <span class="text-xs text-muted">
                        Blank template:
                        <a href="{{ route('admin.coaches.template', ['format' => 'xlsx']) }}" class="font-medium text-brand-600 hover:underline">.xlsx</a> ·
                        <a href="{{ route('admin.coaches.template', ['format' => 'csv']) }}" class="font-medium text-brand-600 hover:underline">.csv</a>
                    </span>
                </form>
                @error('file', 'import') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                <ul class="list-disc space-y-0.5 pl-5 text-xs text-muted">
                    <li>A row whose Coach ID is already here updates that coach. A coach listed twice (same first and last name in the same state), in the file or here under another ID, is a duplicate and is skipped.</li>
                    <li>Every coach is imported, as a draft. “Ready to publish: Yes” only puts a coach live once their consent is Yes and their record is Checked.</li>
                    <li>A coach who signed up and runs their own profile keeps their own words: the import only changes our checks, consent and notes. A “Not asked” in the sheet never takes back a yes.</li>
                    <li>Venue IDs (V0411, V0502) link the coach to those venues, so import venues first.</li>
                </ul>

                @if ($result)
                    <div class="rounded-lg bg-surface p-3" x-data="{ show: '' }">
                        <p class="text-sm font-semibold">{{ $result['file'] }}</p>
                        <div class="mt-2 flex flex-wrap items-center gap-2 text-sm">
                            <span class="badge-success">{{ $result['created'] }} added</span>
                            <span class="badge-muted">{{ $result['updated'] }} updated</span>
                            @foreach (['duplicates' => ['badge-muted', 'duplicates skipped'], 'errors' => ['badge-pending', 'rows not imported'], 'notes' => ['badge-review', 'notes']] as $list => [$badge, $label])
                                @if ($result[$list])
                                    <button type="button" class="{{ $badge }} hover:underline" @click="show = show === @js($list) ? '' : @js($list)">{{ $result[$list.'_count'] }} {{ $label }}</button>
                                @endif
                            @endforeach
                        </div>
                        @foreach (['duplicates' => 'bg-white text-navy', 'errors' => 'bg-amber-50 text-amber-900', 'notes' => 'bg-white text-navy'] as $list => $colours)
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
        <x-admin.search :value="$filters['search']" placeholder="Search by name, ID, suburb, area or email" />
        <x-admin.select name="state" :options="array_combine(Coach::STATES, Coach::STATES)" :selected="$filters['state']" placeholder="All states" />
        <x-admin.select name="status" :options="Coach::STATUSES" :selected="$filters['status']" placeholder="Any status" />
        <x-admin.select name="consent" :options="['yes' => 'Consent: yes', 'not_asked' => 'Consent: not asked', 'no' => 'Consent: no']" :selected="$filters['consent']" placeholder="Any consent" />
        <x-admin.select name="record_status" :options="Coach::RECORD_STATUSES" :selected="$filters['record_status']" placeholder="Any record status" />
    </form>

    <div class="card mt-3 overflow-hidden" x-data="publishing(@js($coaches->pluck('id')))">
        @can('coaches.publish')
            <x-admin.bulk-bar id="bulk-coaches" :action="route('admin.coaches.bulk-status', array_filter($filters))" noun="coach" :paginator="$coaches">
                <button name="status" value="published" class="btn-outline text-emerald-700" title="{{ auth()->user()->hasRole(\App\Models\Role::SUPER_ADMIN) ? 'Approves and publishes them all. Only coaches who said no to being listed are skipped' : 'Approves and publishes them. Coaches who haven’t said yes to being listed are skipped' }}">
                    <x-icon name="globe" class="size-4" /> Publish
                </button>
                <button name="status" value="hidden" class="btn-outline text-amber-700">
                    <x-icon name="eye-off" class="size-4" /> Hide
                </button>
            </x-admin.bulk-bar>
        @endcan
        <div class="overflow-x-auto">
            <table class="w-full min-w-[980px] text-left">
                <thead class="border-b border-line text-muted">
                    <tr>
                        @can('coaches.publish')
                            <th class="w-10 py-2 pl-3">
                                <input type="checkbox" class="size-4 accent-brand-500" aria-label="Select every coach on this page"
                                    :checked="page.length && selected.length === page.length" @change="togglePage($event.target.checked)">
                            </th>
                        @endcan
                        <th class="px-3 py-2 font-bold">Coach</th>
                        <th class="px-3 py-2 font-bold">Where</th>
                        <th class="px-3 py-2 font-bold">Accreditation and levels</th>
                        <th class="px-3 py-2 font-bold">Rate</th>
                        <th class="px-3 py-2 font-bold">Consent</th>
                        <th class="px-3 py-2 font-bold">Status</th>
                        <th class="px-3 py-2 text-right font-bold">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line border-t border-line">
                    @forelse ($coaches as $coach)
                        <tr class="transition hover:bg-surface" :class="(all || selected.includes(@js($coach->id))) && 'bg-brand-50/60'">
                            @can('coaches.publish')
                                <td class="py-2 pl-3">
                                    <input type="checkbox" form="bulk-coaches" name="ids[]" value="{{ $coach->id }}" x-model="selected" class="size-4 accent-brand-500" aria-label="Select {{ $coach->name() }}">
                                </td>
                            @endcan
                            <td class="max-w-64 px-3 py-2">
                                <div class="flex items-center gap-2.5">
                                    @if ($coach->photoUrl())
                                        <img src="{{ $coach->photoUrl() }}" alt="" class="size-9 shrink-0 rounded-full object-cover">
                                    @else
                                        <span class="grid size-9 shrink-0 place-items-center rounded-full bg-court-soft text-xs font-bold text-court-deep">{{ $coach->initials() }}</span>
                                    @endif
                                    <div class="min-w-0">
                                        <a href="{{ route('admin.coaches.show', $coach) }}" class="block truncate font-medium hover:underline">{{ $coach->name() }}</a>
                                        <p class="truncate text-xs text-muted">
                                            <span class="font-mono">{{ $coach->ref }}</span>
                                            @if ($coach->user) · <span title="Runs their own profile">{{ $coach->user->email }}</span> @endif
                                        </p>
                                    </div>
                                </div>
                            </td>
                            <td class="max-w-56 px-3 py-2">
                                <span class="block truncate">{{ $coach->location() ?: '—' }}</span>
                                <p class="truncate text-xs text-muted" title="{{ $coach->areas }}">{{ $coach->areas }}</p>
                            </td>
                            <td class="max-w-56 px-3 py-2">
                                <span class="block truncate">{{ $coach->accreditationLabel() ?? '—' }}</span>
                                <p class="truncate text-xs text-muted">{{ $coach->levelNames() }}</p>
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap tabular-nums">
                                {{ Coach::dollars($coach->rate_cents) ? Coach::dollars($coach->rate_cents).'/hr' : '—' }}
                                @if ($coach->group_rate_cents !== null) <p class="text-xs whitespace-nowrap text-muted" title="Group rate, per player">{{ Coach::dollars($coach->group_rate_cents) }} group</p> @endif
                            </td>
                            <td class="px-3 py-2">
                                <span @class(['badge-success' => $coach->consent === 'yes', 'badge-danger' => $coach->consent === 'no', 'badge-muted' => $coach->consent === 'not_asked'])>{{ Coach::CONSENTS[$coach->consent] }}</span>
                            </td>
                            <td class="px-3 py-2">
                                <span class="{{ $coach->statusBadge() }}">{{ Coach::STATUSES[$coach->status] ?? $coach->status }}</span>
                                <p class="mt-0.5 text-xs text-muted">{{ Coach::RECORD_STATUSES[$coach->record_status] ?? '' }}</p>
                            </td>
                            <td class="px-3 py-2">
                                <div class="flex justify-end gap-1.5">
                                    <a href="{{ route('admin.coaches.show', $coach) }}" class="icon-btn-view" title="View">
                                        <x-icon name="eye" class="size-4" /><span class="sr-only">View</span>
                                    </a>
                                    @can('coaches.update')
                                        <a href="{{ route('admin.coaches.edit', $coach) }}" class="icon-btn-edit" title="Edit">
                                            <x-icon name="pencil" class="size-4" /><span class="sr-only">Edit</span>
                                        </a>
                                    @endcan
                                    @can('coaches.delete')
                                        <form method="POST" action="{{ route('admin.coaches.destroy', $coach) }}" @submit="confirm(@js('Delete '.$coach->name().'?')) || $event.preventDefault()">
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
                            <td colspan="{{ auth()->user()->can('coaches.publish') ? 8 : 7 }}" class="px-3 py-6 text-center text-muted">
                                {{ array_filter($filters) ? 'No coaches match your filters.' : 'No coaches yet. Add one, import the coaches sheet, or wait for coaches to sign up.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-admin.pagination :paginator="$coaches" noun="coach" />
    </div>
</x-admin.layout>
