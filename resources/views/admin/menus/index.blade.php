@php
    use App\Models\MenuItem;

    [$menuName, $where, $nests] = MenuItem::MENUS[$menu];
    $canEdit = auth()->user()->can('menus.update');
@endphp

<x-admin.layout title="Menus" :breadcrumb="['Content', 'Menus']">
    <x-admin.page-header title="Menus" subtitle="The links in the site header and footer. Changes show on the site straight away." />

    <nav class="mt-4 flex flex-wrap gap-2" aria-label="Menus">
        @foreach (MenuItem::MENUS as $key => [$name])
            <a href="{{ route('admin.menus', ['menu' => $key]) }}" @class(['admin-tab', 'admin-tab-on' => $key === $menu]) @if ($key === $menu) aria-current="page" @endif>
                {{ $name }} <span class="text-xs opacity-70">{{ $counts[$key] ?? 0 }}</span>
            </a>
        @endforeach
    </nav>

    <div class="mt-3 grid grid-cols-1 gap-3 xl:grid-cols-[minmax(0,1fr)_22rem]">
        <section class="card min-w-0 overflow-hidden">
            <div class="flex flex-wrap items-start justify-between gap-3 p-4 pb-3">
                <div>
                    <h2 class="font-display text-lg leading-6 font-bold">{{ $menuName }}</h2>
                    <p class="text-muted">{{ $where }}</p>
                </div>
                @if ($canEdit)
                    <form method="POST" action="{{ route('admin.menus.reset', $menu) }}" @submit="confirm('Put the {{ strtolower($menuName) }} back to how it started? Your changes to it will be lost.') || $event.preventDefault()">
                        @csrf
                        <button class="btn-quiet"><x-icon name="rotate-ccw" class="size-4" /> Reset to how it started</button>
                    </form>
                @endif
            </div>

            <ul class="divide-y divide-line border-t border-line">
                @forelse ($items as $item)
                    @include('admin.menus.row', ['item' => $item, 'siblings' => $items, 'child' => false])
                    @if ($nests)
                        @foreach ($item->children as $childItem)
                            @include('admin.menus.row', ['item' => $childItem, 'siblings' => $item->children, 'child' => true])
                        @endforeach
                        @if ($item->children->isEmpty())
                            <li class="py-2.5 pr-4 pl-12 text-muted">No links in this column yet.</li>
                        @endif
                    @endif
                @empty
                    <li class="px-4 py-8 text-center text-muted">This menu is empty, so nothing shows in its place on the site.</li>
                @endforelse
            </ul>
        </section>

        <div class="space-y-3">
            @if ($canEdit)
                <section class="card p-4">
                    <h2 class="font-display text-lg leading-6 font-bold">Add a link</h2>
                    <form method="POST" action="{{ route('admin.menus.store') }}" class="mt-3 space-y-3">
                        @csrf
                        <input type="hidden" name="menu" value="{{ $menu }}">
                        @include('admin.menus.fields', ['item' => null])
                        <button class="btn-gold w-full"><x-icon name="plus" class="size-4" /> Add to the {{ strtolower($menuName) }}</button>
                    </form>
                </section>
            @endif

            <section class="card p-4 text-sm">
                <h2 class="font-display text-lg leading-6 font-bold">Good to know</h2>
                <ul class="mt-2 list-disc space-y-1.5 pl-4 text-muted">
                    <li>Use the arrows to change the order.</li>
                    <li>Untick “Show on the site” to hide a link without losing it.</li>
                    <li>Keep the main menu short: on screens narrower than a laptop it folds into a “Menu” button.</li>
                    <li>Every change is in the <a href="{{ route('admin.activity') }}" class="font-bold text-court">Activity Log</a>.</li>
                </ul>
            </section>
        </div>
    </div>
</x-admin.layout>
