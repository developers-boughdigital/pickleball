{{-- Columns and links come from Content > Menus, the wording from Content > Pages. --}}
@php
    use App\Models\MenuItem;

    $columns = MenuItem::tree('footer');
@endphp

<footer class="bg-navy pt-10 pb-8 sm:pt-14 text-[#d5dde8]">
    <div class="site-wrap">
        <div class="grid grid-cols-2 gap-8 lg:grid-cols-[minmax(0,4fr)_repeat(4,minmax(0,2fr))]">
            <div class="col-span-2 lg:col-span-1">
                <x-site.logo dark />
                <p class="mt-4 font-display text-[19px] leading-[24px] font-bold text-white sm:text-[22px] sm:leading-7">{{ page_text('footer.tagline') }}</p>
                <p class="mt-1.5 text-sm">{{ page_text('footer.subline') }}</p>
            </div>
            @foreach ($columns as $column)
                <nav aria-label="{{ $column['label'] }}">
                    <h2 class="mb-2.5 font-display text-[15px] font-semibold tracking-[.09em] text-[#9fb3d1] uppercase">{{ $column['label'] }}</h2>
                    <ul class="grid gap-1.5">
                        @foreach ($column['children'] as $link)
                            <li><a href="{{ MenuItem::href($link['url']) }}" @if ($link['new_tab']) target="_blank" rel="noopener" @endif class="text-white no-underline hover:underline">{{ $link['label'] }}</a></li>
                        @endforeach
                    </ul>
                </nav>
            @endforeach
        </div>
        <div class="mt-8 sm:mt-10 flex flex-wrap justify-between gap-3 border-t border-[#2a3a55] pt-5 text-sm text-[#9fb3d1]">
            <span>&copy; {{ date('Y') }} {{ config('app.name') }}</span>
            <span>{{ page_text('footer.note') }}</span>
        </div>
    </div>
</footer>
