{{--
    Paddles side by side: why each suits you, price, scores, specs and where to buy.
    $rows: objects with paddle, match (null outside the finder) and price (the best PaddlePrice).
    The first column is shaded as our pick when the finder ranked them.
--}}
@php
    use App\Models\Club;
    use App\Models\Paddle;

    $ranked = $rows->first()?->match !== null;
    $shade = fn (int $i) => $ranked && $i === 0 ? 'bg-ball-soft/70' : '';
    $checked ??= $rows->flatMap(fn ($row) => $row->paddle->prices)->max('checked_at');
    // The best score in each row gets a star.
    $best = collect(Paddle::SCORES)->mapWithKeys(fn ($names, $key) => [$key => $rows->max(fn ($row) => $row->paddle->scores()[$key])]);
    $measure = fn (?float $value, string $unit = '"') => $value === null ? 'Not listed' : Paddle::number($value).$unit;
    $specs = [
        'Weight' => fn (Paddle $p) => $p->weight_g ? "{$p->weight_g} g (".number_format($p->weight_g / 28.35, 1).' oz)' : 'Not listed',
        'Core' => fn (Paddle $p) => $p->core_mm ? Paddle::number($p->core_mm).' mm '.($p->core_detail ?: Paddle::CORE_TYPES[$p->core_type] ?? 'core') : 'Not listed',
        'Face' => fn (Paddle $p) => $p->face_detail ?: (Paddle::FACES[$p->face] ?? 'Not listed'),
        'Shape' => fn (Paddle $p) => Paddle::SHAPES[$p->shape][0] ?? 'Not listed',
        'Length × width' => fn (Paddle $p) => $p->length_in && $p->width_in ? Paddle::number($p->length_in).'" × '.Paddle::number($p->width_in).'"' : 'Not listed',
        'Handle length' => fn (Paddle $p) => $measure($p->handle_in),
        'Grip size' => fn (Paddle $p) => $measure($p->grip_in),
        'Swing / twist weight' => fn (Paddle $p) => $p->swing_weight || $p->twist_weight ? ($p->swing_weight ?? '–').' / '.(Paddle::number($p->twist_weight) ?? '–') : 'Not listed',
        'Approval' => fn (Paddle $p) => $p->approvals ?: 'Not listed',
    ];
    $section = 'bg-court-soft px-4 py-3 text-left font-display text-[19px] font-bold text-court sm:text-[22px]';
    $label = 'w-[220px] px-4 py-3 text-left align-top font-bold';
    $cell = 'px-4 py-3 align-top';
@endphp

<div class="overflow-x-auto rounded-2xl border border-line bg-white shadow-[0_4px_12px_rgb(15_27_45/0.08)]">
    <table class="w-full min-w-[760px] table-fixed border-collapse">
        <caption class="sr-only">Paddles compared side by side</caption>
        <thead>
            <tr>
                <td class="{{ $label }} align-bottom text-sm text-muted">
                    @if ($checked) Prices checked {{ $checked->format('j M Y') }}, inc GST @endif
                </td>
                @foreach ($rows as $i => $row)
                    <th scope="col" class="{{ $cell }} {{ $shade($i) }} text-left">
                        @if ($ranked)
                            <span @class(['inline-block rounded-full px-2.5 py-0.5 text-sm font-bold', 'bg-ball text-navy' => $i === 0, 'bg-court-soft text-court' => $i > 0])>
                                {{ $i === 0 ? 'Our pick' : 'Option '.($i + 1) }} · {{ $row->match }}%
                            </span>
                        @endif
                        <x-gear.image :paddle="$row->paddle" class="mt-2 h-28 w-full rounded-xl bg-court-soft">Paddle image</x-gear.image>
                        <a href="{{ $row->paddle->url() }}" class="mt-3 block font-display text-xl leading-[23px] font-bold text-navy no-underline hover:text-court sm:text-2xl sm:leading-7">{{ $row->paddle->fullName() }}</a>
                        @if ($row->price)
                            <a href="{{ $row->price->url }}" target="_blank" rel="sponsored noopener" class="site-btn-primary mt-3 min-h-12 w-full">Buy now · {{ Paddle::dollars($row->price->price_cents) }}</a>
                        @endif
                    </th>
                @endforeach
            </tr>
        </thead>

        <tbody class="[&_tr]:border-t [&_tr]:border-line">
            <tr><th colspan="{{ $rows->count() + 1 }}" scope="colgroup" class="{{ $section }}">Why it suits you</th></tr>
            <tr>
                <th scope="row" class="{{ $label }}">In one line</th>
                @foreach ($rows as $i => $row) <td class="{{ $cell }} {{ $shade($i) }}">{{ $row->paddle->summary ?: '–' }}</td> @endforeach
            </tr>
            <tr>
                <th scope="row" class="{{ $label }}">Level bands</th>
                @foreach ($rows as $i => $row) <td class="{{ $cell }} {{ $shade($i) }}">{{ collect($row->paddle->levelKeys())->map(fn ($key) => Club::LEVELS[$key])->implode(', ') ?: 'All levels' }}</td> @endforeach
            </tr>
            <tr>
                <th scope="row" class="{{ $label }}">Best at</th>
                @foreach ($rows as $i => $row) <td class="{{ $cell }} {{ $shade($i) }}">{{ collect($row->paddle->topScores(2))->keys()->map(fn ($key) => Paddle::SCORES[$key][1])->implode(', ') ?: '–' }}</td> @endforeach
            </tr>

            <tr><th colspan="{{ $rows->count() + 1 }}" scope="colgroup" class="{{ $section }}">Price</th></tr>
            <tr>
                <th scope="row" class="{{ $label }}">Best price today</th>
                @foreach ($rows as $i => $row)
                    <td class="{{ $cell }} {{ $shade($i) }}">
                        <b>{{ Paddle::dollars($row->price?->price_cents) ?? 'No shop listed' }}</b>
                        @if ($row->price?->on_sale) <span class="ml-1 rounded bg-ball-soft px-1.5 font-bold text-[#a64b00]">On sale</span> @endif
                    </td>
                @endforeach
            </tr>
            <tr>
                <th scope="row" class="{{ $label }}">RRP</th>
                @foreach ($rows as $i => $row) <td class="{{ $cell }} {{ $shade($i) }}">{{ Paddle::dollars($row->paddle->rrp_cents) ?? 'Not listed' }}</td> @endforeach
            </tr>

            <tr><th colspan="{{ $rows->count() + 1 }}" scope="colgroup" class="{{ $section }}">Scores</th></tr>
            @foreach (Paddle::SCORES as $key => [$name])
                <tr>
                    <th scope="row" class="{{ $label }}">{{ $name }}</th>
                    @foreach ($rows as $i => $row)
                        @php($score = $row->paddle->scores()[$key])
                        <td class="{{ $cell }} {{ $shade($i) }}">
                            <div class="flex items-center gap-3">
                                <span class="h-2.5 flex-1 overflow-hidden rounded-full bg-court-soft" aria-hidden="true"><span class="block h-full rounded-full bg-court" style="width: {{ ($score ?? 0) * 10 }}%"></span></span>
                                <b class="w-12 text-right tabular-nums">{{ Paddle::score($score) }}@if ($score !== null && $rows->count() > 1 && $score === $best[$key]) <span aria-label="best here">★</span>@endif</b>
                            </div>
                        </td>
                    @endforeach
                </tr>
            @endforeach

            <tr><th colspan="{{ $rows->count() + 1 }}" scope="colgroup" class="{{ $section }}">Specs</th></tr>
            @foreach ($specs as $name => $value)
                <tr>
                    <th scope="row" class="{{ $label }}">{{ $name }}</th>
                    @foreach ($rows as $i => $row) <td class="{{ $cell }} {{ $shade($i) }}">{{ $value($row->paddle) }}</td> @endforeach
                </tr>
            @endforeach

            <tr><th colspan="{{ $rows->count() + 1 }}" scope="colgroup" class="bg-navy px-4 py-3 text-left font-display text-[19px] font-bold text-white sm:text-[22px]">Buy in Australia</th></tr>
            <tr class="bg-surface">
                <th scope="row" class="{{ $label }}">Best place to buy</th>
                @foreach ($rows as $i => $row)
                    <td class="{{ $cell }} {{ $shade($i) }} text-center">
                        @if ($row->price)
                            <a href="{{ $row->price->url }}" target="_blank" rel="sponsored noopener" class="block rounded-xl border-2 border-[#e0a800] bg-ball px-3 py-3 text-navy no-underline shadow-sm hover:brightness-95">
                                <b class="block font-display text-[24px] leading-[27px] sm:text-[28px] sm:leading-8">Buy now · {{ Paddle::dollars($row->price->price_cents) }}</b>
                                <span class="font-bold">at {{ $row->price->shop->name }}</span>
                            </a>
                            <p class="mt-2 font-bold text-gum-text">
                                {{ $row->price->isBrandStore() ? 'Brand’s own store' : 'Lowest price' }}{{ $row->price->on_sale ? ' · on sale' : ($row->price->in_stock ? ' · in stock' : ' · check stock') }}
                            </p>
                        @else
                            <p class="text-muted">No Australian shop listed yet.</p>
                        @endif
                    </td>
                @endforeach
            </tr>
            <tr class="bg-surface">
                <th scope="row" class="{{ $label }}">Also sold by</th>
                @foreach ($rows as $i => $row)
                    <td class="{{ $cell }} {{ $shade($i) }}">
                        <div class="flex flex-col gap-2.5">
                            @forelse ($row->paddle->rankedPrices()->reject(fn ($price) => $price->is($row->price)) as $price)
                                <a href="{{ $price->url }}" target="_blank" rel="sponsored noopener" class="flex items-center justify-between gap-3 rounded-xl bg-court px-4 py-3 text-white no-underline hover:bg-court-deep">
                                    <span><b class="block">{{ $price->shop->name }}</b><span class="text-sm">{{ $price->isBrandStore() ? 'Brand’s own store' : ($price->in_stock ? 'In stock' : 'Check stock') }}</span></span>
                                    <b class="whitespace-nowrap">{{ Paddle::dollars($price->price_cents) }} ›</b>
                                </a>
                                @if ($price->shop->promo())
                                    <p class="rounded-lg bg-gum-soft px-3 py-2 text-center text-sm font-bold text-gum-text">{{ $price->shop->promo() }} at {{ $price->shop->name }}</p>
                                @endif
                            @empty
                                <span class="text-muted">–</span>
                            @endforelse
                        </div>
                    </td>
                @endforeach
            </tr>
            <tr class="bg-surface">
                <td class="{{ $label }}"></td>
                @foreach ($rows as $i => $row)
                    <td class="{{ $cell }} {{ $shade($i) }}"><a href="{{ $row->paddle->url() }}" class="site-link underline underline-offset-2">Full review ›</a></td>
                @endforeach
            </tr>
        </tbody>
    </table>
</div>
<p class="mt-3 text-muted">{{ page_text('gear.disclosure') }}</p>
