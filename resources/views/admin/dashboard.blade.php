<x-admin.layout title="Overview" :breadcrumb="['Dashboard', 'Overview']">
    <x-admin.page-header :title="$greeting.', '.$firstName" :subtitle="'Here’s what’s happening in '.config('app.name').' today, '.now()->format('l j F').'.'" />

    @if ($pendingMigrations)
        <div class="mt-4 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800">
            <p>The database is {{ $pendingMigrations }} {{ str('update')->plural($pendingMigrations) }} behind the code, so some pages won’t work until they’ve run.</p>
            @if (auth()->user()->hasRole(\App\Models\Role::SUPER_ADMIN))
                <a href="{{ route('admin.database') }}" class="btn-gold">Open Database</a>
            @else
                <p class="text-xs">Ask a super admin to run them from Admin › Database.</p>
            @endif
        </div>
    @endif

    <div class="mt-4 grid grid-cols-2 gap-2 sm:gap-3 xl:grid-cols-4">
        @can('users.view')
            <a href="{{ route('admin.users.index') }}" class="card block p-3 transition sm:p-4 hover:border-brand-300">
                <div class="flex items-center justify-between">
                    <p class="text-sm text-muted">Users</p>
                    <x-icon name="users" class="text-brand-500" />
                </div>
                <p class="mt-1 text-2xl font-bold tracking-tight">{{ number_format($stats['users']) }}</p>
                <p class="mt-0.5 text-xs text-brand-600">{{ $stats['newUsers'] }} new this month</p>
            </a>
        @endcan
        @can('roles.view')
            <a href="{{ route('admin.roles.index') }}" class="card block p-3 transition sm:p-4 hover:border-brand-300">
                <div class="flex items-center justify-between">
                    <p class="text-sm text-muted">Roles</p>
                    <x-icon name="shield-check" class="text-brand-500" />
                </div>
                <p class="mt-1 text-2xl font-bold tracking-tight">{{ $stats['roles'] }}</p>
                <p class="mt-0.5 text-xs text-brand-600">Assignable to users</p>
            </a>
        @endcan
        @can('permissions.view')
            <a href="{{ route('admin.permissions.index') }}" class="card block p-3 transition sm:p-4 hover:border-brand-300">
                <div class="flex items-center justify-between">
                    <p class="text-sm text-muted">Permissions</p>
                    <x-icon name="key" class="text-brand-500" />
                </div>
                <p class="mt-1 text-2xl font-bold tracking-tight">{{ $stats['permissions'] }}</p>
                <p class="mt-0.5 text-xs text-brand-600">Across {{ $stats['modules'] }} {{ str('module')->plural($stats['modules']) }}</p>
            </a>
        @endcan
        @can('activity.view')
            <a href="{{ route('admin.activity', ['range' => '1']) }}" class="card block p-3 transition sm:p-4 hover:border-brand-300">
                <div class="flex items-center justify-between">
                    <p class="text-sm text-muted">Activity today</p>
                    <x-icon name="chart-column" class="text-brand-500" />
                </div>
                <p class="mt-1 text-2xl font-bold tracking-tight">{{ number_format($stats['eventsToday']) }}</p>
                <p @class(['mt-0.5 text-xs', 'text-red-600' => $stats['failedToday'], 'text-brand-600' => ! $stats['failedToday']])>
                    {{ $stats['failedToday'] ? $stats['failedToday'].' failed' : 'Nothing failed' }}
                </p>
            </a>
        @endcan
    </div>

    @if ($directory)
        @php($located = $directory['locations']['total'] ? round($directory['locations']['complete'] / $directory['locations']['total'] * 100) : 0)
        <h2 class="mt-4 text-sm font-semibold text-muted">Directory</h2>
        <div class="mt-2 grid grid-cols-2 gap-2 sm:gap-3 xl:grid-cols-4">
            <a href="{{ route('admin.venues.index') }}" class="card block p-3 transition sm:p-4 hover:border-brand-300">
                <div class="flex items-center justify-between">
                    <p class="text-sm text-muted">Venues</p>
                    <x-icon name="map-pin" class="text-brand-500" />
                </div>
                <p class="mt-1 text-2xl font-bold tracking-tight">{{ number_format($directory['venues']) }}</p>
                <p class="mt-0.5 text-xs text-brand-600">{{ number_format($directory['venuesLive']) }} published</p>
            </a>
            <a href="{{ route('admin.clubs.index') }}" class="card block p-3 transition sm:p-4 hover:border-brand-300">
                <div class="flex items-center justify-between">
                    <p class="text-sm text-muted">Clubs</p>
                    <x-icon name="users" class="text-brand-500" />
                </div>
                <p class="mt-1 text-2xl font-bold tracking-tight">{{ number_format($directory['clubs']) }}</p>
                <p class="mt-0.5 text-xs text-brand-600">{{ number_format($directory['clubsLive']) }} published</p>
            </a>
            <a href="{{ route('admin.locations') }}" class="card block p-3 transition sm:p-4 hover:border-brand-300">
                <div class="flex items-center justify-between">
                    <p class="text-sm text-muted">Location pages ready</p>
                    <x-icon name="globe" class="text-brand-500" />
                </div>
                <p class="mt-1 text-2xl font-bold tracking-tight">{{ $located }}%</p>
                <p @class(['mt-0.5 text-xs', 'text-emerald-600' => $located >= 95, 'text-amber-600' => $located < 95])>
                    Venues with state, city, council and suburb
                </p>
            </a>
            <a href="{{ route('admin.reports.index') }}" class="card block p-3 transition sm:p-4 hover:border-brand-300">
                <div class="flex items-center justify-between">
                    <p class="text-sm text-muted">Reports to check</p>
                    <x-icon name="megaphone" class="text-brand-500" />
                </div>
                <p class="mt-1 text-2xl font-bold tracking-tight">{{ number_format($directory['openReports']) }}</p>
                <p @class(['mt-0.5 text-xs', 'text-amber-600' => $directory['openReports'], 'text-brand-600' => ! $directory['openReports']])>
                    {{ $directory['openReports'] ? 'Courts and fixes from visitors' : 'Nothing waiting' }}
                </p>
            </a>
        </div>
    @endif

    @if ($claims)
        <div class="mt-4 flex items-center justify-between gap-3">
            <h2 class="text-sm font-semibold text-muted">Claims</h2>
            <a href="{{ route('admin.claims.index') }}" class="text-xs font-medium text-brand-600 hover:underline">Open the claims queue</a>
        </div>
        <div class="mt-2 grid grid-cols-2 gap-2 sm:gap-3 xl:grid-cols-4">
            <a href="{{ route('admin.claims.index') }}" @class(['card block p-3 transition sm:p-4 hover:border-brand-300', 'ring-2 ring-amber-300' => $claims['waiting']])>
                <div class="flex items-center justify-between">
                    <p class="text-sm text-muted">Claims to review</p>
                    <x-icon name="key" class="text-brand-500" />
                </div>
                <p class="mt-1 text-2xl font-bold tracking-tight">{{ number_format($claims['waiting']) }}</p>
                <p @class(['mt-0.5 text-xs', 'text-amber-600' => $claims['waiting'], 'text-brand-600' => ! $claims['waiting']])>
                    {{ $claims['waiting'] ? 'People asking to run a club or venue' : 'Nothing waiting' }}
                </p>
            </a>
            <a href="{{ route('admin.clubs.index', ['listing_status' => 'claimed']) }}" class="card block p-3 transition sm:p-4 hover:border-brand-300">
                <div class="flex items-center justify-between">
                    <p class="text-sm text-muted">Clubs run by the club</p>
                    <x-icon name="users" class="text-brand-500" />
                </div>
                <p class="mt-1 text-2xl font-bold tracking-tight">{{ number_format($claims['claimedClubs']) }}</p>
                <p class="mt-0.5 text-xs text-brand-600">{{ number_format($claims['claimable']) }} published clubs still to claim</p>
            </a>
            <a href="{{ route('admin.venues.index', ['listing_status' => 'claimed']) }}" class="card block p-3 transition sm:p-4 hover:border-brand-300">
                <div class="flex items-center justify-between">
                    <p class="text-sm text-muted">Venues with a manager</p>
                    <x-icon name="map-pin" class="text-brand-500" />
                </div>
                <p class="mt-1 text-2xl font-bold tracking-tight">{{ number_format($claims['claimedVenues']) }}</p>
                <p class="mt-0.5 text-xs text-brand-600">Claimed and approved</p>
            </a>
            <div class="card col-span-2 p-3 sm:col-span-1 sm:p-4">
                <p class="text-sm text-muted">Waiting longest</p>
                @forelse ($claims['oldest'] as $claim)
                    <a href="{{ route('admin.claims.index') }}" class="mt-1.5 flex items-center justify-between gap-2 text-sm hover:text-brand-600">
                        <span class="min-w-0 truncate"><span class="font-medium">{{ $claim->claimable->name }}</span> <span class="text-xs text-muted">{{ $claim->user?->name }}</span></span>
                        <span class="shrink-0 text-xs text-muted">{{ $claim->created_at->diffForHumans(short: true) }}</span>
                    </a>
                @empty
                    <p class="mt-1.5 text-sm text-muted">No claims yet. They come from “Claim your page” on club and venue pages.</p>
                @endforelse
            </div>
        </div>
    @endif

    @if ($articles)
        <div class="mt-4 flex items-center justify-between gap-3">
            <h2 class="text-sm font-semibold text-muted">Articles</h2>
            @can('articles.create')
                <a href="{{ route('admin.articles.create') }}" class="text-xs font-medium text-brand-600 hover:underline">Add article</a>
            @endcan
        </div>
        <div class="mt-2 grid grid-cols-2 gap-2 sm:gap-3 xl:grid-cols-4">
            @foreach (['draft' => ['Drafts', 'pencil', 'Being written or waiting for review'], 'scheduled' => ['Scheduled', 'clock', null], 'published' => ['Published', 'globe', 'Live in the Learn section']] as $status => [$label, $icon, $note])
                <a href="{{ route('admin.articles.index', ['status' => $status]) }}" class="card block p-3 transition sm:p-4 hover:border-brand-300">
                    <div class="flex items-center justify-between">
                        <p class="text-sm text-muted">{{ $label }}</p>
                        <x-icon :name="$icon" class="text-brand-500" />
                    </div>
                    <p class="mt-1 text-2xl font-bold tracking-tight">{{ number_format($articles['counts'][$status] ?? 0) }}</p>
                    <p class="mt-0.5 truncate text-xs text-brand-600">
                        @if ($status === 'scheduled')
                            {{ $articles['next'] ? 'Next: '.$articles['next']->published_at->format('j M, g:i A') : 'Nothing scheduled' }}
                        @else
                            {{ $note }}
                        @endif
                    </p>
                </a>
            @endforeach
            <div class="card col-span-2 p-3 sm:col-span-1 sm:p-4">
                <div class="flex items-center justify-between">
                    <p class="text-sm text-muted">Planned next</p>
                    <a href="{{ route('admin.articles.calendar') }}" class="text-xs font-medium text-brand-600 hover:underline">Calendar</a>
                </div>
                @forelse ($articles['planned'] as $plan)
                    <a href="{{ route('admin.articles.calendar', ['month' => $plan->planned_for->format('Y-m')]) }}" class="mt-1.5 flex items-center justify-between gap-2 text-sm hover:text-brand-600">
                        <span class="min-w-0 truncate font-medium">{{ $plan->topic }}</span>
                        <span class="shrink-0 text-xs text-muted">{{ $plan->planned_for->format('j M') }}</span>
                    </a>
                @empty
                    <p class="mt-1.5 text-sm text-muted">Nothing planned. Add topics on the calendar.</p>
                @endforelse
            </div>
        </div>
    @endif

    <div class="mt-4 grid grid-cols-1 gap-3 xl:grid-cols-[minmax(0,1.55fr)_minmax(0,1fr)]">
        @can('activity.view')
            {{-- Recent activity --}}
            <section class="card min-w-0 p-3 sm:p-4">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="font-display text-lg leading-6 font-bold">Recent activity</h2>
                    <a href="{{ route('admin.activity') }}" class="text-sm font-medium text-brand-600 hover:underline">View activity log</a>
                </div>

                <ul class="mt-3 divide-y divide-line">
                    @forelse ($recentActivity as $event)
                        <li class="flex items-start gap-3 py-2.5">
                            @if ($event->user)
                                <x-admin.avatar :initials="$event->user->initials()" :tone="$event->succeeded ? 'gray' : 'gold'" />
                            @else
                                <span class="grid size-9 shrink-0 place-items-center rounded-full bg-slate-100 text-muted"><x-icon name="users" class="size-4" /></span>
                            @endif
                            <div class="min-w-0 flex-1">
                                <p class="text-sm">
                                    <span class="font-medium">{{ $event->actor_name ?? 'Someone' }}</span>
                                    <span @class(['text-red-600' => ! $event->succeeded])>{{ lcfirst($event->description) }}</span>
                                </p>
                                <p class="text-xs text-muted" title="{{ $event->created_at->format('j M Y, g:i A') }}">{{ $event->created_at->diffForHumans() }} · {{ $event->module() }}</p>
                            </div>
                            <a href="{{ route('admin.activity', ['event' => $event->id, 'range' => 'all']) }}" class="shrink-0 text-xs font-medium text-muted hover:text-ink-950">Details</a>
                        </li>
                    @empty
                        <li class="py-6 text-center text-sm text-muted">No activity yet. Sign-ins and changes to users, roles and permissions will show up here.</li>
                    @endforelse
                </ul>
            </section>
        @endcan

        <div class="space-y-3">
            @can('users.view')
                {{-- Newest users --}}
                <section class="card min-w-0 p-3 sm:p-4">
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="font-display text-lg leading-6 font-bold">Newest users</h2>
                        @can('users.create')
                            <a href="{{ route('admin.users.create') }}" class="text-sm font-medium text-brand-600 hover:underline">Add user</a>
                        @endcan
                    </div>

                    <ul class="mt-3 divide-y divide-line">
                        @forelse ($newestUsers as $user)
                            <li class="flex items-center gap-3 py-2">
                                <x-admin.avatar :initials="$user->initials()" />
                                <div class="min-w-0 flex-1">
                                    <a href="{{ route(auth()->user()->can('users.update') ? 'admin.users.edit' : 'admin.users.show', $user) }}" class="block truncate text-sm font-medium hover:underline">{{ $user->name }}</a>
                                    <p class="truncate text-xs text-muted">{{ $user->getRoleNames()->implode(', ') ?: 'No role' }}</p>
                                </div>
                                <span class="shrink-0 text-xs text-muted">{{ $user->created_at?->diffForHumans(short: true) }}</span>
                            </li>
                        @empty
                            <li class="py-6 text-center text-sm text-muted">No users yet.</li>
                        @endforelse
                    </ul>
                </section>
            @endcan

            @can('roles.view')
                {{-- Roles --}}
                <section class="card min-w-0 p-3 sm:p-4">
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="font-display text-lg leading-6 font-bold">People per role</h2>
                        <a href="{{ route('admin.roles.index') }}" class="text-sm font-medium text-brand-600 hover:underline">Manage roles</a>
                    </div>

                    @php($most = max(1, $roles->max('users_count')))
                    <ul class="mt-3 space-y-2.5">
                        @forelse ($roles as $role)
                            <li>
                                <div class="flex items-center justify-between text-sm">
                                    <a href="{{ route('admin.roles.edit', $role) }}" class="font-medium hover:underline">{{ $role->name }}</a>
                                    <span class="tabular-nums text-muted">{{ $role->users_count }}</span>
                                </div>
                                <div class="mt-1 h-1.5 rounded-full bg-slate-100">
                                    <div class="h-1.5 rounded-full bg-brand-400" style="width: {{ round($role->users_count / $most * 100) }}%"></div>
                                </div>
                            </li>
                        @empty
                            <li class="py-6 text-center text-sm text-muted">No roles yet.</li>
                        @endforelse
                    </ul>
                </section>
            @endcan
        </div>
    </div>
</x-admin.layout>
