<x-admin.layout title="Roles & Permissions" :breadcrumb="['Admin', 'User & Security']">
    <x-admin.page-header title="Roles & Permissions" subtitle="Roles decide what people can view, create, edit and approve.">
        @can('permissions.view')
            <a href="{{ route('admin.permissions.index') }}" class="btn-outline">
                <x-icon name="key" class="text-muted" />
                Manage permissions
            </a>
        @endcan
        @can('roles.create')
            <a href="{{ route('admin.roles.create') }}" class="btn-gold">
                <x-icon name="plus" />
                Create role
            </a>
        @endcan
    </x-admin.page-header>

    <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-admin.stat label="Roles" :value="$stats['roles']" note="Defined on the platform" />
        <x-admin.stat label="People with a role" :value="number_format($stats['assignedUsers'])" note="Across all roles" />
        <x-admin.stat label="Permissions" :value="$stats['permissions']" note="Module × action" />
        <x-admin.stat label="Modules" :value="$stats['modules']" note="Areas of the platform" />
    </div>

    <form method="GET" class="mt-4">
        <x-admin.search :value="$search" placeholder="Search roles" />
    </form>

    <div class="card mt-3 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[760px] text-left">
                <thead class="border-b border-line text-muted">
                    <tr>
                        <th class="px-3 py-2 font-bold">Role</th>
                        <th class="px-3 py-2 font-bold">Description</th>
                        <th class="px-3 py-2 font-bold">People</th>
                        <th class="px-3 py-2 font-bold">Updated</th>
                        <th class="px-3 py-2 text-right font-bold">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line border-t border-line">
                    @forelse ($roles as $role)
                        <tr class="transition hover:bg-surface">
                            <td class="px-3 py-2">
                                <a href="{{ route('admin.roles.edit', $role) }}" class="font-medium hover:underline">{{ $role->name }}</a>
                                <p class="text-sm text-muted">{{ $role->permissions_count }} {{ str('permission')->plural($role->permissions_count) }}</p>
                            </td>
                            <td class="px-3 py-2 text-muted">{{ $role->description ?: '—' }}</td>
                            <td class="px-3 py-2 tabular-nums">{{ number_format($role->users_count) }}</td>
                            <td class="px-3 py-2 text-muted">{{ $role->updated_at?->diffForHumans() }}</td>
                            <td class="px-3 py-2">
                                <div class="flex justify-end gap-1.5">
                                    @can('roles.update')
                                        <a href="{{ route('admin.roles.edit', $role) }}" class="icon-btn-edit" title="Edit {{ $role->name }}">
                                            <x-icon name="pencil" class="size-4" />
                                            <span class="sr-only">Edit {{ $role->name }}</span>
                                        </a>
                                    @else
                                        <a href="{{ route('admin.roles.edit', $role) }}" class="icon-btn-view" title="See what {{ $role->name }} can do">
                                            <x-icon name="eye" class="size-4" />
                                            <span class="sr-only">See what {{ $role->name }} can do</span>
                                        </a>
                                    @endcan
                                    @can('roles.delete')
                                        @if ($role->isProtected())
                                            <span class="icon-btn-locked" title="This role can’t be deleted">
                                                <x-icon name="lock" class="size-4" />
                                                <span class="sr-only">{{ $role->name }} can’t be deleted</span>
                                            </span>
                                        @else
                                            <form
                                                method="POST"
                                                action="{{ route('admin.roles.destroy', $role) }}"
                                                @submit="confirm(@js("Delete the “{$role->name}” role?".($role->users_count ? " {$role->users_count} ".str('person')->plural($role->users_count).' will lose it.' : ''))) || $event.preventDefault()"
                                            >
                                                @csrf
                                                @method('DELETE')
                                                <button class="icon-btn-delete" title="Delete {{ $role->name }}">
                                                    <x-icon name="trash" class="size-4" />
                                                    <span class="sr-only">Delete {{ $role->name }}</span>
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
                                @if ($search)
                                    No roles match “{{ $search }}”.
                                @else
                                    No roles yet.@can('roles.create') <a href="{{ route('admin.roles.create') }}" class="font-medium text-brand-600 hover:underline">Create the first one</a>.@endcan
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-admin.layout>
