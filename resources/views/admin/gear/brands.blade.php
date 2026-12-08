@php
    $canEdit = auth()->user()->can('gear.update');
    $canDelete = auth()->user()->can('gear.delete');
    $brandOptions = $brands->pluck('name', 'id')->all();
    $err = fn (string $bag, string $field) => $errors->getBag($bag)->first($field);
@endphp

<x-admin.layout title="Brands and shops" :breadcrumb="['Gear', 'Brands and shops']">
    <x-admin.page-header title="Brands and shops" subtitle="Paddle brands, and the Australian shops and brand stores where we check prices." />

    <div class="mt-4 grid gap-3 xl:grid-cols-2">
        {{-- Brands --}}
        <section class="card min-w-0 overflow-hidden">
            <h2 class="px-4 pt-4 font-display text-lg font-bold">Brands <span class="text-sm font-normal text-muted">· {{ $brands->count() }}</span></h2>
            <ul class="mt-2 divide-y divide-line border-t border-line">
                @forelse ($brands as $brand)
                    @php($bag = "brand{$brand->id}")
                    <li x-data="{ editing: @js($errors->getBag($bag)->any()) }" class="p-4">
                        <div x-show="! editing" class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-bold">{{ $brand->name }} @if ($brand->is_australian) <span class="badge-gold">Australian</span> @endif</p>
                                <p class="text-sm text-muted">{{ $brand->origin ?: 'Origin not set' }} · {{ $brand->paddles_count }} {{ str('paddle')->plural($brand->paddles_count) }}</p>
                            </div>
                            <div class="flex shrink-0 gap-1.5">
                                @if ($canEdit)
                                    <button type="button" @click="editing = true" class="icon-btn-edit" title="Edit {{ $brand->name }}"><x-icon name="pencil" class="size-4" /><span class="sr-only">Edit {{ $brand->name }}</span></button>
                                @endif
                                @if ($canDelete && ! $brand->paddles_count)
                                    <form method="POST" action="{{ route('admin.gear.brands.destroy', $brand) }}" @submit="confirm(@js("Delete {$brand->name}?")) || $event.preventDefault()">
                                        @csrf @method('DELETE')
                                        <button class="icon-btn-delete" title="Delete {{ $brand->name }}"><x-icon name="trash" class="size-4" /><span class="sr-only">Delete {{ $brand->name }}</span></button>
                                    </form>
                                @endif
                            </div>
                        </div>
                        @if ($canEdit)
                            <form x-show="editing" x-cloak method="POST" action="{{ route('admin.gear.brands.update', $brand) }}" class="grid gap-2 sm:grid-cols-2">
                                @csrf @method('PUT')
                                @include('admin.gear.partials.brand-fields', ['brand' => $brand, 'bag' => $bag])
                                <div class="flex gap-2 sm:col-span-2">
                                    <button class="btn-gold">Save</button>
                                    <button type="button" @click="editing = false" class="btn-outline">Cancel</button>
                                </div>
                            </form>
                        @endif
                    </li>
                @empty
                    <li class="p-4 text-muted">No brands yet.</li>
                @endforelse
            </ul>
            @if ($canEdit)
                <form method="POST" action="{{ route('admin.gear.brands.store') }}" class="grid gap-2 border-t border-line bg-surface p-4 sm:grid-cols-2">
                    @csrf
                    <h3 class="font-bold sm:col-span-2">Add a brand</h3>
                    @include('admin.gear.partials.brand-fields', ['brand' => null, 'bag' => 'newBrand'])
                    <div class="sm:col-span-2"><button class="btn-gold"><x-icon name="plus" class="size-4" /> Add brand</button></div>
                </form>
            @endif
        </section>

        {{-- Shops --}}
        <section id="shops" class="card min-w-0 scroll-mt-20 overflow-hidden">
            <h2 class="px-4 pt-4 font-display text-lg font-bold">Shops <span class="text-sm font-normal text-muted">· {{ $shops->count() }}</span></h2>
            <p class="px-4 text-sm text-muted">Set the brand when it’s that brand’s own store. Its links are labelled “Brand’s own store” and win a price tie.</p>
            <ul class="mt-2 divide-y divide-line border-t border-line">
                @forelse ($shops as $shop)
                    @php($bag = "shop{$shop->id}")
                    <li x-data="{ editing: @js($errors->getBag($bag)->any()) }" class="p-4">
                        <div x-show="! editing" class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-bold">{{ $shop->name }} @if ($shop->isBrandStore()) <span class="badge-gold">{{ $shop->brand->name }} store</span> @endif</p>
                                <p class="text-sm text-muted">{{ $shop->kind() }} · {{ $shop->prices_count }} {{ str('price')->plural($shop->prices_count) }}@if ($shop->promo()) · {{ $shop->promo() }}@endif</p>
                            </div>
                            <div class="flex shrink-0 gap-1.5">
                                @if ($canEdit)
                                    <button type="button" @click="editing = true" class="icon-btn-edit" title="Edit {{ $shop->name }}"><x-icon name="pencil" class="size-4" /><span class="sr-only">Edit {{ $shop->name }}</span></button>
                                @endif
                                @if ($canDelete)
                                    <form method="POST" action="{{ route('admin.gear.shops.destroy', $shop) }}" @submit="confirm(@js("Delete {$shop->name} and its {$shop->prices_count} prices?")) || $event.preventDefault()">
                                        @csrf @method('DELETE')
                                        <button class="icon-btn-delete" title="Delete {{ $shop->name }}"><x-icon name="trash" class="size-4" /><span class="sr-only">Delete {{ $shop->name }}</span></button>
                                    </form>
                                @endif
                            </div>
                        </div>
                        @if ($canEdit)
                            <form x-show="editing" x-cloak method="POST" action="{{ route('admin.gear.shops.update', $shop) }}" class="grid gap-2 sm:grid-cols-2">
                                @csrf @method('PUT')
                                @include('admin.gear.partials.shop-fields', ['shop' => $shop, 'bag' => $bag, 'brandOptions' => $brandOptions])
                                <div class="flex gap-2 sm:col-span-2">
                                    <button class="btn-gold">Save</button>
                                    <button type="button" @click="editing = false" class="btn-outline">Cancel</button>
                                </div>
                            </form>
                        @endif
                    </li>
                @empty
                    <li class="p-4 text-muted">No shops yet.</li>
                @endforelse
            </ul>
            @if ($canEdit)
                <form method="POST" action="{{ route('admin.gear.shops.store') }}" class="grid gap-2 border-t border-line bg-surface p-4 sm:grid-cols-2">
                    @csrf
                    <h3 class="font-bold sm:col-span-2">Add a shop</h3>
                    @include('admin.gear.partials.shop-fields', ['shop' => null, 'bag' => 'newShop', 'brandOptions' => $brandOptions])
                    <div class="sm:col-span-2"><button class="btn-gold"><x-icon name="plus" class="size-4" /> Add shop</button></div>
                </form>
            @endif
        </section>
    </div>
</x-admin.layout>
