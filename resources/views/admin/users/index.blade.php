<x-admin.layout title="Users" :breadcrumb="['User & Security', 'Users']">
    <x-admin.page-header title="Users" subtitle="Everyone who can sign in, and the roles they hold.">
        @can('users.create')
            <a href="{{ route('admin.users.create') }}" class="btn-gold">
                <x-icon name="user-plus" />
                Add user
            </a>
        @endcan
    </x-admin.page-header>

    <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-admin.stat label="Users" :value="number_format($stats['total'])" note="Accounts that can sign in" />
        <x-admin.stat label="New this month" :value="number_format($stats['newThisMonth'])" :note="now()->format('F Y')" />
        <x-admin.stat label="With a role" :value="number_format($stats['withRole'])" :note="number_format($stats['total'] - $stats['withRole']).' without one'" />
        <x-admin.stat label="Roles" :value="$stats['roles']" note="Available to assign" />
    </div>

    <form method="GET" class="mt-4 flex flex-col gap-3 md:flex-row">
        <x-admin.search :value="$filters['search']" placeholder="Search by name or email" class="md:flex-1" />
        <x-admin.select name="role" :options="$roleOptions" :selected="$filters['role']" placeholder="All roles" class="md:w-56" />
    </form>

    <div class="card mt-3 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[720px] text-left">
                <thead class="border-b border-line text-muted">
                    <tr>
                        <th class="px-3 py-2 font-bold">Name</th>
                        <th class="px-3 py-2 font-bold">Email</th>
                        <th class="px-3 py-2 font-bold">Roles</th>
                        <th class="px-3 py-2 font-bold">Joined</th>
                        <th class="px-3 py-2 text-right font-bold">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line border-t border-line">
                    @forelse ($users as $user)
                        @php($isMe = $user->is(auth()->user()))
                        <tr class="transition hover:bg-surface">
                            <td class="px-3 py-2">
                                <div class="flex items-center gap-3">
                                    <x-admin.avatar :initials="$user->initials()" :tone="$isMe ? 'solid' : 'gray'" />
                                    <div>
                                        <a href="{{ route('admin.users.show', $user) }}" class="font-medium hover:underline">{{ $user->name }}</a>
                                        @if ($isMe)
                                            <span class="ml-1 text-xs text-muted">(you)</span>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td class="px-3 py-2 text-muted">{{ $user->email }}</td>
                            <td class="px-3 py-2">
                                @forelse ($user->roles as $role)
                                    <span class="{{ $role->isProtected() ? 'badge-gold' : 'badge-muted' }} mr-1">{{ $role->name }}</span>
                                @empty
                                    <span class="text-line-strong">No role</span>
                                @endforelse
                            </td>
                            <td class="px-3 py-2 text-muted" title="{{ $user->created_at?->format('j M Y, g:i A') }}">{{ $user->created_at?->format('j M Y') }}</td>
                            <td class="px-3 py-2">
                                <div class="flex justify-end gap-1.5">
                                    <a href="{{ route('admin.users.show', $user) }}" class="icon-btn-view" title="View {{ $user->name }}">
                                        <x-icon name="eye" class="size-4" />
                                        <span class="sr-only">View {{ $user->name }}</span>
                                    </a>
                                    @can('users.update')
                                        <a href="{{ route('admin.users.edit', $user) }}" class="icon-btn-edit" title="Edit {{ $user->name }}">
                                            <x-icon name="pencil" class="size-4" />
                                            <span class="sr-only">Edit {{ $user->name }}</span>
                                        </a>
                                    @endcan
                                    @can('users.delete')
                                        @if ($isMe)
                                            <span class="icon-btn-locked" title="You can’t delete your own account">
                                                <x-icon name="trash" class="size-4" />
                                                <span class="sr-only">You can’t delete your own account</span>
                                            </span>
                                        @else
                                            <form method="POST" action="{{ route('admin.users.destroy', $user) }}" @submit="confirm(@js("Delete {$user->name} ({$user->email})? They won’t be able to sign in.")) || $event.preventDefault()">
                                                @csrf
                                                @method('DELETE')
                                                <button class="icon-btn-delete" title="Delete {{ $user->name }}">
                                                    <x-icon name="trash" class="size-4" />
                                                    <span class="sr-only">Delete {{ $user->name }}</span>
                                                </button>
                                            </form>
                                        @endif
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-3 py-6 text-center text-muted">
                                @if (array_filter($filters))
                                    No users match your filters.
                                @else
                                    No users yet.@can('users.create') <a href="{{ route('admin.users.create') }}" class="font-medium text-brand-600 hover:underline">Add the first one</a>.@endcan
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-admin.pagination :paginator="$users" noun="user" />
    </div>
</x-admin.layout>
