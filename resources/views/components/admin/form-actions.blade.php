{{-- Save bar that floats at the bottom of the screen. The form needs x-data with a `dirty` flag. --}}
<div class="sticky bottom-2 z-10 flex flex-wrap items-center justify-between gap-2 rounded-lg bg-white/95 px-3 py-2 shadow-[0_8px_24px_-8px_rgb(15_27_45/0.30)] ring-1 ring-line backdrop-blur">
    <p x-show="dirty" x-transition.opacity x-cloak class="flex items-center gap-2 font-bold text-navy">
        <span class="size-2.5 rounded-full bg-ball ring-2 ring-ball-soft"></span>
        Unsaved changes
    </p>

    <div class="ml-auto flex flex-wrap items-center gap-2 max-sm:w-full max-sm:[&>*]:flex-1">
        {{ $slot }}
    </div>
</div>
