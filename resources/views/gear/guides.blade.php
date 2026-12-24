@php
    $crumbs = [['Home', route('home')], ['Gear', route('gear')], ['Best paddles', route('gear.guides')]];
@endphp

<x-site title="Best pickleball paddles" description="Our lists of the best pickleball paddles sold in Australia, by level, budget and playing style."
    :canonical="route('gear.guides')" :breadcrumbs="$crumbs" page-type="CollectionPage" layout="paddle-guide">
    <div class="bg-surface">
        <div class="mx-auto max-w-[860px] px-4 pt-8 pb-10 sm:pb-14 sm:px-6">
            <nav aria-label="Breadcrumb" class="flex flex-wrap gap-1.5 text-muted">
                <a href="{{ route('gear') }}" class="text-court underline underline-offset-2 hover:text-court-deep">Gear</a><span aria-hidden="true">›</span><span>Best paddles</span>
            </nav>
            <h1 class="mt-6 font-display text-[32px] leading-[35px] font-bold sm:text-[44px] sm:leading-[48px]">Best paddles</h1>
            <p class="mt-2 text-base text-muted sm:text-lg">Short lists for one kind of player, each scored the same way and priced at Australian shops.</p>

            @if ($guides->isEmpty())
                <p class="site-card mt-8 p-6 text-muted">Our first lists are on the way. Until then, the <a href="{{ route('gear') }}" class="site-link">Paddle Finder</a> picks a top 3 for you.</p>
            @else
                <ul class="mt-8 flex flex-col gap-4">
                    @foreach ($guides as $guide)
                        <li class="site-card p-6">
                            <a href="{{ $guide->url() }}" class="font-display text-[24px] leading-[27px] font-bold text-navy no-underline hover:text-court sm:text-[28px] sm:leading-8">{{ $guide->title }}</a>
                            @if ($guide->standfirst) <p class="mt-2 text-base text-muted sm:text-lg">{{ $guide->standfirst }}</p> @endif
                            <p class="mt-2 text-muted">{{ $guide->items_count }} {{ str('paddle')->plural($guide->items_count) }} · Updated {{ $guide->updated_at->format('j M Y') }}</p>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>

    <x-gear.banner title="Still deciding?" text="Tell us how you play and get your own top 3 in 30 seconds." button="Use the Paddle Finder" :href="route('gear')"
        link="See all paddle reviews" :link-href="route('gear.paddles')" />
</x-site>
