@php
    $crumbs = [['Home', route('home')], ['Gear', route('gear')], ['Compare paddles', route('gear.compare')]];
@endphp

{{-- Any mix of paddles can be compared, so these pages stay out of search. --}}
<x-site title="Compare paddles" description="Pickleball paddles side by side: scores, specs and Australian prices." :noindex="true" :breadcrumbs="$crumbs" layout="paddle-guide">
    <div class="bg-surface" x-data="compareList()">
        <div class="site-wrap pt-8 pb-10 sm:pb-14">
            <nav aria-label="Breadcrumb" class="flex flex-wrap gap-1.5 text-muted">
                <a href="{{ route('gear') }}" class="text-court underline underline-offset-2 hover:text-court-deep">Gear</a><span aria-hidden="true">›</span><span>Compare paddles</span>
            </nav>
            <h1 class="mt-6 font-display text-[32px] leading-[35px] font-bold sm:text-[44px] sm:leading-[48px]">Compare paddles</h1>

            @if ($rows->count() < 2)
                <div class="site-card mt-8 p-6">
                    <p class="text-base sm:text-lg">Pick two to four paddles to see them side by side.</p>
                    <p class="mt-2 text-muted">On any paddle review, press <b>Add to compare</b>. Or let the Paddle Finder pick three for you.</p>
                    <p class="mt-4 flex flex-wrap gap-3">
                        <a href="{{ route('gear.paddles') }}" class="site-btn-outline min-h-12 border-court">See paddle reviews</a>
                        <a href="{{ route('gear') }}" class="site-btn-primary min-h-12">Use the Paddle Finder</a>
                    </p>
                </div>
            @else
                <p class="mt-2 text-base text-muted sm:text-lg">{{ $rows->count() }} paddles side by side. A star marks the best score in each row.</p>
                <div class="mt-6">
                    @include('gear.partials.compare', ['rows' => $rows])
                </div>
                <p class="mt-4"><button type="button" @click="forget(); $el.textContent = 'List cleared'" class="site-link">Clear my compare list</button></p>
            @endif
        </div>
    </div>
</x-site>
