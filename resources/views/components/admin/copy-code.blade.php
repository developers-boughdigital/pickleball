{{-- A shortcode (or any snippet) with a Copy button, for pasting into an article or page. --}}
@props(['code'])
<div x-data="{ copied: false }" {{ $attributes->class('flex min-w-0 items-center gap-1.5') }}>
    <code class="min-w-0 truncate rounded-md bg-surface px-2 py-1 font-mono text-sm text-navy ring-1 ring-line" title="{{ $code }}">{{ $code }}</code>
    <button type="button" class="btn-outline shrink-0 px-2 py-1 text-sm"
        @click="navigator.clipboard?.writeText(@js($code)).then(() => { copied = true; setTimeout(() => copied = false, 1500) })">
        <x-icon name="copy" class="size-4" /><span x-text="copied ? 'Copied' : 'Copy'">Copy</span>
    </button>
</div>
