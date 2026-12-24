@php
    use App\Models\Club;
    use App\Models\Paddle;

    $crumbs = [['Home', route('home')], ['Gear', route('gear')], ['Paddles', route('gear.paddles')]];
    if ($brand) {
        $crumbs[] = [$brand->name, route('gear.paddles', ['brand' => $brand->slug])];
    }
    $heading = $brand ? $brand->name.' paddles' : 'Paddle reviews';
@endphp

<x-site :title="$heading" :description="'Pickleball paddle reviews with scores, specs and Australian prices'.($brand ? ' for '.$brand->name : '').'.'"
    :canonical="$brand ? route('gear.paddles', ['brand' => $brand->slug]) : route('gear.paddles')" :breadcrumbs="$crumbs" page-type="CollectionPage" layout="paddle-guide">
    <div class="bg-surface">
        <div class="site-wrap pt-8 pb-10 sm:pb-14">
            <nav aria-label="Breadcrumb" class="flex flex-wrap gap-1.5 text-muted">
                @foreach (array_slice($crumbs, 1) as [$label, $href])
                    @if ($loop->last) <span>{{ $label }}</span>
                    @else <a href="{{ $href }}" class="text-court underline underline-offset-2 hover:text-court-deep">{{ $label }}</a><span aria-hidden="true">›</span> @endif
                @endforeach
            </nav>
            <h1 class="mt-6 font-display text-[32px] leading-[35px] font-bold sm:text-[44px] sm:leading-[48px]">{{ $heading }}</h1>
            <p class="mt-2 max-w-2xl text-base text-muted sm:text-lg">
                {{ $paddles->count() }} {{ str('paddle')->plural($paddles->count()) }}, each scored the same way and priced at Australian shops.
                Not sure where to start? <a href="{{ route('gear') }}" class="site-link">Use the Paddle Finder</a>.
            </p>
            @if ($brand)
                <p class="mt-3"><a href="{{ route('gear.paddles') }}" class="site-link">See every brand</a></p>
            @endif

            @if ($paddles->isEmpty())
                <p class="site-card mt-8 p-6 text-muted">No paddles here yet. Our team is adding them now.</p>
            @else
                <ul class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($paddles as $paddle)
                        <li class="site-card flex flex-col gap-3 p-5">
                            <x-gear.image :paddle="$paddle" class="h-44 w-full" />
                            <div>
                                <p class="font-bold text-muted">{{ $paddle->brand->name }}</p>
                                <a href="{{ $paddle->url() }}" class="font-display text-xl font-bold text-navy no-underline hover:text-court sm:text-2xl">{{ $paddle->fullName() }}</a>
                            </div>
                            <p class="text-muted">{{ collect($paddle->levelKeys())->map(fn ($key) => Club::LEVELS[$key])->implode(', ') }}</p>
                            <p class="text-muted">{{ $paddle->specLine(false) }}</p>
                            <p class="mt-auto flex items-baseline justify-between gap-3">
                                <b class="font-display text-xl sm:text-2xl">{{ Paddle::dollars($paddle->fromCents()) ?? 'Price not listed' }}</b>
                                <a href="{{ $paddle->url() }}" class="site-link">Read the review</a>
                            </p>
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($guides->isNotEmpty())
                <section class="mt-8 sm:mt-12" aria-labelledby="guides-h">
                    <x-gear.heading id="guides-h" title="Best paddles for…" />
                    <ul class="mt-5 grid gap-4 sm:grid-cols-2">
                        @foreach ($guides as $guide)
                            <li class="site-card p-5">
                                <a href="{{ $guide->url() }}" class="font-display text-xl font-bold text-navy no-underline hover:text-court sm:text-2xl">{{ $guide->title }}</a>
                                @if ($guide->standfirst) <p class="mt-1 text-muted">{{ $guide->standfirst }}</p> @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>
    </div>

    <x-gear.banner title="Want a shortlist instead?" text="Tell us how you play and get your own top 3 in 30 seconds." button="Use the Paddle Finder" :href="route('gear')"
        link="Brands and shops we check" :link-href="route('gear.brands')" />
</x-site>
