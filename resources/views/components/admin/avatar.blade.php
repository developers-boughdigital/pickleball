@props(['initials', 'tone' => 'gray'])

<span {{ $attributes->class([
    'grid size-10 shrink-0 place-items-center rounded-full text-sm font-bold',
    'bg-court text-white' => $tone === 'solid',
    'bg-court-soft text-court-deep' => $tone === 'gold',
    'bg-[#eef2f8] text-navy' => $tone === 'gray',
]) }}>{{ $initials }}</span>
