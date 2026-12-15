{{-- Contact > Email templates: each design as it arrives, which emails use it, and a new one. --}}
@php
    $canEdit = auth()->user()->can('contact.update');
    $canDelete = auth()->user()->can('contact.delete');
    $newTemplate = $errors->getBag('newTemplate');
@endphp

<x-admin.layout title="Email templates" :breadcrumb="['Contact', 'Email templates']">
    <x-admin.page-header title="Email templates" subtitle="Design your emails with drag and drop. They fit computers and phones, and work in Gmail, Outlook and Apple Mail. Choose one for a form’s emails on its Emails tab." />

    <div class="mt-4 grid gap-3 xl:grid-cols-[minmax(0,1fr)_22rem]">
        <section class="grid min-w-0 content-start gap-3 sm:grid-cols-2 2xl:grid-cols-3">
            @forelse ($templates as $template)
                <article class="card flex min-w-0 flex-col overflow-hidden">
                    {{-- The real email, shrunk: 600px wide shown at half size. --}}
                    <a href="{{ route('admin.contact.templates.build', $template) }}" class="relative block h-64 overflow-hidden border-b border-line bg-[#f4f6f8]" title="Open in the email builder">
                        <iframe src="{{ route('admin.contact.templates.preview', $template) }}" loading="lazy" tabindex="-1" aria-hidden="true"
                            class="pointer-events-none absolute top-0 left-1/2 h-[1024px] w-[640px] origin-top -translate-x-1/2 scale-50 border-0"></iframe>
                        <span class="sr-only">Open {{ $template->name }} in the email builder</span>
                    </a>
                    <div class="flex flex-1 flex-col gap-2 p-4">
                        <h2 class="font-display text-lg leading-6 font-bold">
                            <a href="{{ route('admin.contact.templates.build', $template) }}" class="hover:underline">{{ $template->name }}</a>
                        </h2>
                        <p class="text-sm text-muted">
                            @if ($uses[$template->id]->isNotEmpty())
                                Used for
                                @foreach ($uses[$template->id] as [$form, $label])
                                    <a href="{{ route('admin.contact.forms.edit', $form) }}#emails" class="underline">{{ $form->name }}</a>’s {{ $label }}{{ $loop->last ? '.' : ($loop->remaining === 1 ? ' and ' : ', ') }}
                                @endforeach
                            @else
                                Not used yet. Choose it on a form’s Emails tab.
                            @endif
                        </p>
                        @if ($template->usesFormText())
                            <p class="text-xs text-muted">The words come from each form’s own email text.</p>
                        @endif
                        <div class="mt-auto flex flex-wrap gap-2 pt-2">
                            <a href="{{ route('admin.contact.templates.build', $template) }}" class="btn-outline"><x-icon name="pencil" class="size-4" /> {{ $canEdit ? 'Edit design' : 'View' }}</a>
                            @if ($canEdit)
                                <form method="POST" action="{{ route('admin.contact.templates.copy', $template) }}">
                                    @csrf
                                    <button class="btn-quiet" title="Make a copy to change">Copy</button>
                                </form>
                            @endif
                            @if ($canDelete)
                                <form method="POST" action="{{ route('admin.contact.templates.destroy', $template) }}" class="ml-auto"
                                    @submit="confirm(@js('Delete the template “'.$template->name.'”?'.($uses[$template->id]->isNotEmpty() ? ' The emails using it go back to plain emails with their own text.' : ''))) || $event.preventDefault()">
                                    @csrf @method('DELETE')
                                    <button class="icon-btn-delete" title="Delete"><x-icon name="trash" class="size-4" /><span class="sr-only">Delete {{ $template->name }}</span></button>
                                </form>
                            @endif
                        </div>
                    </div>
                </article>
            @empty
                <p class="card p-4 text-muted sm:col-span-2">No email templates yet. Make one on the right.</p>
            @endforelse
        </section>

        <aside class="space-y-3">
            @if ($canEdit)
                <form method="POST" action="{{ route('admin.contact.templates.store') }}" class="card space-y-3 p-4">
                    @csrf
                    <h2 class="font-display text-lg font-bold">New template</h2>
                    <div>
                        <label for="template-name" class="mb-1 block text-sm font-bold text-navy">Name</label>
                        <input id="template-name" name="name" value="{{ old('name') }}" required maxlength="120" placeholder="Booking confirmation" class="field w-full">
                        @if ($newTemplate->has('name')) <p class="mt-1 text-xs font-bold text-[#b42318]">{{ $newTemplate->first('name') }}</p> @endif
                    </div>
                    <div>
                        <label for="template-from" class="mb-1 block text-sm font-bold text-navy">Start from</label>
                        <select id="template-from" name="from" class="field w-full">
                            <option value="">A blank email</option>
                            @foreach ($templates as $template)
                                <option value="{{ $template->id }}" @selected(old('from') == $template->id)>A copy of “{{ $template->name }}”</option>
                            @endforeach
                        </select>
                    </div>
                    <button class="btn-gold"><x-icon name="plus" class="size-4" /> Make it</button>
                </form>
            @endif
            <section class="card space-y-2 p-4 text-sm">
                <h2 class="font-bold">Tags</h2>
                <p class="text-muted">Write <code class="font-mono text-navy">[name]</code>, <code class="font-mono text-navy">[all-fields]</code> and the other tags anywhere in a template. Each is swapped for the real answer when the email is sent.</p>
                <p class="text-muted"><code class="font-mono text-navy">[email-text]</code> brings in the form’s own email text, so one design can serve every form.</p>
            </section>
        </aside>
    </div>
</x-admin.layout>
