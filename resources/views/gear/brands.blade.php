@php
    $crumbs = [['Home', route('home')], ['Gear', route('gear')], ['Brands and shops', route('gear.brands')]];
@endphp

<x-site title="Paddle brands and Australian shops" description="Every pickleball paddle brand in the Paddle Finder, and the Australian shops and brand stores where we check prices."
    :canonical="route('gear.brands')" :breadcrumbs="$crumbs" page-type="CollectionPage" layout="paddle-guide">
    <div class="bg-surface">
        <div class="site-wrap flex flex-col gap-8 pt-8 pb-10 sm:gap-12 sm:pb-14">
            <div>
                <nav aria-label="Breadcrumb" class="flex flex-wrap gap-1.5 text-muted">
                    <a href="{{ route('gear') }}" class="text-court underline underline-offset-2 hover:text-court-deep">Gear</a><span aria-hidden="true">›</span><span>Brands and shops</span>
                </nav>
                <h1 class="mt-6 font-display text-[32px] leading-[35px] font-bold sm:text-[44px] sm:leading-[48px]">Brands and shops</h1>
                <p class="mt-2 max-w-2xl text-base text-muted sm:text-lg">The brands we score, and the Australian shops and brand stores where we check prices.</p>
            </div>

            <section class="flex flex-col gap-6" aria-labelledby="brands-h">
                <x-gear.heading id="brands-h" title="Brands" />
                @if ($brands->isEmpty())
                    <p class="text-muted">No brands listed yet.</p>
                @else
                    <ul class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                        @foreach ($brands as $brand)
                            <li>
                                <a href="{{ route('gear.paddles', ['brand' => $brand->slug]) }}" class="flex min-h-28 flex-col items-center justify-center rounded-xl border border-line bg-white p-3 text-center text-navy no-underline transition hover:border-court hover:shadow-md">
                                    <b class="font-display text-lg sm:text-xl">{{ $brand->name }}</b>
                                    <span class="text-muted">{{ $brand->paddles_count }} {{ str('paddle')->plural($brand->paddles_count) }}</span>
                                    @if ($brand->origin) <span class="text-muted">{{ $brand->is_australian ? 'Australian · ' : '' }}{{ $brand->origin }}</span> @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section id="shops" class="flex scroll-mt-24 flex-col gap-6" aria-labelledby="shops-h">
                <x-gear.heading id="shops-h" title="Where we check prices" intro="Australian shops and brands’ own stores. When a brand sells the exact paddle itself, we show that link first on a tie." />
                @if ($shops->isEmpty())
                    <p class="text-muted">No shops listed yet.</p>
                @else
                    <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($shops as $shop)
                            <li class="site-card flex flex-col gap-1 p-5">
                                <b class="font-display text-lg sm:text-xl">{{ $shop->name }}</b>
                                <span class="text-muted">{{ $shop->kind() }} · {{ $shop->prices_count }} {{ str('paddle')->plural($shop->prices_count) }}</span>
                                @if ($shop->promo()) <span class="self-start rounded bg-gum-soft px-1.5 font-bold text-gum-text">{{ $shop->promo() }}</span> @endif
                                @if ($shop->website) <a href="{{ $shop->website }}" target="_blank" rel="sponsored noopener" class="site-link mt-1 self-start">Visit the shop</a> @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
                <p class="text-muted">{{ page_text('gear.disclosure') }}</p>
            </section>
        </div>
    </div>

    <x-gear.banner :title="page_text('gear.sell_title')" :text="page_text('gear.sell_text')" button="Get in touch" :href="route('contact')" />
</x-site>
