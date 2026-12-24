{{-- The Club Night court board on an iPad: a picture of the idea, used on the home page and the For clubs page. --}}
@php
    // An example night for the court board picture: court, level, and the pairs with their scores.
    $courts = [
        ['Court 1', 'intermediate', [['Ann and Raj', 9], ['Lee and Mo', 7]]],
        ['Court 2', 'intermediate', [['Jo and Sue', 4], ['Tom and Bec', 6]]],
        ['Court 3', 'beginner', [['Kim and Pat', 2], ['Al and Viv', 3]]],
        ['Court 4', 'new', [['Come and try group', null], ['Coach on court', null]]],
    ];
@endphp

{{-- An iPad showing the court board. A picture of the idea, so screen readers get one line. --}}
<figure class="rounded-[28px] bg-navy p-3 shadow-[0_20px_48px_rgb(15_27_45/0.25)] sm:p-4" role="img" aria-label="A club night court board on an iPad, with scores for each court">
    <div class="rounded-[18px] bg-surface p-4 sm:p-5" aria-hidden="true">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <b class="font-display text-lg leading-[22px] sm:text-[22px] sm:leading-6">Tuesday social · Court board</b>
            <span class="rounded-full bg-gum px-3 py-0.5 font-bold text-navy">32 checked in</span>
        </div>
        <div class="mt-4 grid grid-cols-2 gap-2.5">
            @foreach ($courts as [$court, $level, $pairs])
                <div class="bg-level-{{ $level }} rounded-xl p-3 text-white">
                    <b class="block text-sm sm:text-base">{{ $court }} · {{ \App\Models\Club::LEVELS[$level] }}</b>
                    @foreach ($pairs as [$pair, $score])
                        <div class="mt-2 flex items-center justify-between gap-2 text-sm font-bold sm:text-base">
                            <span>{{ $pair }}</span>
                            @if ($score !== null) <span class="font-display text-[22px] leading-[24px] sm:text-[26px] sm:leading-7">{{ $score }}</span> @endif
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>
        <b class="mt-4 block">Next up</b>
        <div class="mt-2 flex flex-wrap gap-2">
            @foreach (['Di', 'Hamish', 'Ngaio', 'Craig', 'Wen'] as $name)
                <span class="rounded-full bg-gum-soft px-3 py-1 font-bold text-gum-text">{{ $name }}</span>
            @endforeach
        </div>
    </div>
</figure>
