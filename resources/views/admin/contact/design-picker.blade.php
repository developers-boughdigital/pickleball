{{--
    A form email's design (Contact > Forms > Emails tab): plain, or one of the email templates.
    Expects $name (the field), $current (the chosen template id) and $templates.
--}}
@php
    $usesText = $templates->filter(fn ($template) => str_contains($template->html, '[email-text]'))->pluck('id')->map(fn ($id) => (string) $id)->values();
@endphp
<div x-data="{ design: @js((string) $current), usesText: @js($usesText) }" class="rounded-lg bg-surface p-3 ring-1 ring-line">
    <label for="{{ $name }}" class="mb-1 block text-sm font-bold text-navy">Design</label>
    <div class="flex flex-wrap items-center gap-2">
        <select id="{{ $name }}" name="{{ $name }}" x-model="design" class="field min-w-0 flex-1">
            <option value="">Plain: the text below, with the site’s name at the top</option>
            @foreach ($templates as $template)
                <option value="{{ $template->id }}">{{ $template->name }}</option>
            @endforeach
        </select>
        @foreach ($templates as $template)
            <a x-show="design === @js((string) $template->id)" x-cloak href="{{ route('admin.contact.templates.build', $template) }}" class="btn-outline shrink-0"><x-icon name="pencil" class="size-4" /> Edit design</a>
        @endforeach
        <a x-show="design === ''" href="{{ route('admin.contact.templates') }}" class="btn-quiet shrink-0">Email templates</a>
    </div>
    <p class="mt-1 text-xs text-muted" x-show="design === ''">Make an email look your own in Contact › Email templates, then choose it here.</p>
    <p class="mt-1 text-xs text-muted" x-show="design !== '' && usesText.includes(design)" x-cloak>This design shows the email text below where it has the [email-text] tag.</p>
    <p class="mt-1 text-xs font-bold text-navy" x-show="design !== '' && ! usesText.includes(design)" x-cloak>This design has its own words, so the email text below isn’t used. Add the “The form’s email text” block to the design to show it.</p>
</div>
