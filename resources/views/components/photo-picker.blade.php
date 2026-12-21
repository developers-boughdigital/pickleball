{{--
    A venue's, club's or coach's square picture: the current one, then upload, crop and save in place
    (resources/js/photo-picker.js, saved by ListingPhotoController). Used in the admin and on the
    owners' and coaches' own pages, so it comes in both looks.
--}}
@props([
    'url' => null,
    'upload',
    'remove',
    'label' => 'Picture',
    'hint' => 'A photo or logo. You’ll crop it to a square; JPG, PNG or WebP, up to 8 MB.',
    'round' => false,
    'site' => false,
])

@php
    $shape = $round ? 'rounded-full' : 'rounded-2xl';
    $primary = $site ? 'site-btn-primary' : 'btn-gold';
    $secondary = $site ? 'site-btn-outline' : 'btn-outline';
@endphp

<div {{ $attributes->class('flex flex-wrap items-center gap-4') }}
    x-data="photoPicker(@js(['url' => $url, 'upload' => $upload, 'remove' => $remove, 'token' => csrf_token()]))">
    <div @class(['grid size-24 shrink-0 place-items-center overflow-hidden border border-line bg-surface', $shape])>
        <template x-if="url"><img :src="url" alt="" class="size-full object-cover"></template>
        <x-icon x-show="! url" name="image" class="size-8 text-muted" />
    </div>

    <div class="flex min-w-0 flex-1 flex-col gap-2">
        <div>
            <p class="font-bold">{{ $label }}</p>
            <p @class(['text-sm', 'text-muted'])>{{ $hint }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" class="{{ $primary }}" @click="pick()" :disabled="busy">
                <x-icon name="upload" class="size-4" />
                <span x-text="url ? 'Change picture' : 'Add a picture'">{{ $url ? 'Change picture' : 'Add a picture' }}</span>
            </button>
            <button type="button" class="{{ $secondary }}" x-show="url" x-cloak @click="forget()" :disabled="busy">Remove</button>
        </div>
        <p x-show="error" x-cloak x-text="error" class="text-sm font-bold text-[#b42318]" role="alert"></p>
        <p x-show="message && ! error" x-cloak x-text="message" class="text-sm font-bold text-[#027a48]" role="status"></p>
        {{-- .stop: inside a bigger form, picking a file shouldn’t mark that form as changed. --}}
        <input type="file" x-ref="file" accept="image/jpeg,image/png,image/webp" class="hidden" @change.stop="load($event)" @input.stop>
    </div>

    {{-- The cropper --}}
    <template x-teleport="body">
        <div x-show="cropping" x-cloak class="fixed inset-0 z-[100] grid place-items-center bg-[#0f1b2d]/70 p-4" @keydown.escape.window="cropping && cancel()" @resize.window="cropping && resized()">
            <div class="w-full max-w-sm rounded-2xl bg-white p-5 text-[#0f1b2d] shadow-2xl" role="dialog" aria-modal="true" aria-labelledby="crop-title">
                <h2 id="crop-title" class="text-lg font-bold">Crop the picture</h2>
                <p class="mt-1 text-sm text-[#5b6b82]">Drag it to move, and zoom in on what matters. The square is what people see.</p>

                <div x-ref="frame" tabindex="0" aria-label="The picture to crop. Arrow keys move it; plus and minus zoom."
                    class="relative mx-auto mt-4 aspect-square w-full max-w-72 cursor-grab touch-none overflow-hidden rounded-xl bg-[#e6eefb] outline-none select-none focus-visible:ring-4 focus-visible:ring-[#1f4fa3]/30 active:cursor-grabbing"
                    @pointerdown.prevent="start($event)" @pointermove="move($event)" @pointerup="end()" @pointercancel="end()"
                    @wheel.prevent="setZoom(zoom - $event.deltaY / 500)" @keydown="key($event)">
                    <img :src="src" alt="" draggable="false" class="pointer-events-none absolute top-0 left-0 max-w-none" :style="imageStyle()">
                    {{-- How a round picture will look: the corners outside the circle dimmed. --}}
                    @if ($round)
                        <div class="pointer-events-none absolute inset-0 rounded-full shadow-[0_0_0_999px_rgb(15_27_45/0.45)]"></div>
                    @endif
                </div>

                <label class="mt-4 flex items-center gap-3 text-sm">
                    <x-icon name="search" class="size-4 shrink-0 text-[#5b6b82]" />
                    <span class="sr-only">Zoom</span>
                    <input type="range" min="1" max="4" step="0.01" :value="zoom" @input="setZoom($event.target.value)" class="w-full accent-[#1f4fa3]">
                </label>

                <p x-show="error" x-text="error" class="mt-3 text-sm font-bold text-[#b42318]" role="alert"></p>

                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" class="{{ $secondary }}" @click="cancel()" :disabled="busy">Cancel</button>
                    <button type="button" class="{{ $primary }}" @click="save()" :disabled="busy">
                        <span x-text="busy ? 'Saving…' : 'Use this picture'">Use this picture</span>
                    </button>
                </div>
            </div>
        </div>
    </template>
</div>
