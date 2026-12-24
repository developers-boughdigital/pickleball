{{-- The sign-off above the footer. --}}
<section class="site-wrap pb-10 sm:pb-20" aria-labelledby="promise-h">
    <div class="relative overflow-hidden rounded-[24px] bg-navy px-6 py-8 sm:px-12 sm:py-14">
        {{-- Part of a dashed circle, the brand's "circle", off the top right. --}}
        <div class="pointer-events-none absolute -top-40 -right-40 size-[520px] rounded-full border-2 border-dashed border-white/15 max-sm:hidden" aria-hidden="true"></div>

        <x-home.heading id="promise-h" class="relative max-w-[820px]" dark :eyebrow="page_text('home.promise_eyebrow')" :title="page_text('home.promise_title')" :intro="page_text('home.promise_text')" />

        <div class="relative mt-8 flex flex-wrap gap-3">
            @guest
                <a href="{{ route('register') }}" class="site-btn-ball min-h-14 px-6 text-base sm:text-lg">Join the circle</a>
            @else
                <a href="{{ route('explore.clubs') }}" class="site-btn-ball min-h-14 px-6 text-base sm:text-lg">Find your club</a>
            @endguest
            <a href="{{ route('explore.clubs') }}" class="site-btn min-h-14 border-white/60 px-6 text-base text-white hover:bg-white/10 hover:text-white sm:text-lg">Claim your club page</a>
        </div>
    </div>
</section>
