{{-- A form screen's title with its icon in a court-blue tile. --}}
@props(['icon' => null])

<div class="flex items-center gap-3">
    <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-court-soft font-bold text-court-deep">
        @if ($icon)
            <x-icon :name="$icon" class="size-5" />
        @else
            {{ $tile ?? '' }}
        @endif
    </span>

    <div class="min-w-0">
        {{ $slot }}
    </div>
</div>
