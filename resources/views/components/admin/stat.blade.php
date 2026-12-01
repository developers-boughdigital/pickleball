{{-- A number on the dashboard: label, the figure in Barlow, and a short note. --}}
@props(['label', 'value', 'note' => null, 'noteClass' => 'text-court', 'valueClass' => ''])

<div class="card p-4">
    <p class="text-sm font-bold text-muted">{{ $label }}</p>
    <p class="mt-0.5 font-display text-3xl leading-9 font-bold tabular-nums {{ $valueClass }}">{{ $value }}</p>
    @if ($note)
        <p class="mt-0.5 text-xs {{ $noteClass }}">{{ $note }}</p>
    @endif
</div>
