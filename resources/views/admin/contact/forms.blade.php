{{-- Contact > Forms: every form, its shortcode to paste into a page, and where it's used. --}}
@php
    $canEdit = auth()->user()->can('contact.update');
    $newForm = $errors->getBag('newForm');
@endphp

<x-admin.layout title="Forms" :breadcrumb="['Contact', 'Forms']">
    <x-admin.page-header title="Forms" subtitle="Each form has its own fields, its own emails and a shortcode. Paste the shortcode into any page to show the form there." />

    <div class="mt-4 grid gap-3 xl:grid-cols-[minmax(0,1fr)_22rem]">
        <section class="card min-w-0 overflow-hidden">
            <ul class="divide-y divide-line">
                @foreach ($forms as $form)
                    <li class="flex flex-col gap-3 p-4 sm:flex-row sm:items-start">
                        <div class="min-w-0 flex-1">
                            <p class="flex flex-wrap items-center gap-2">
                                <a href="{{ route('admin.contact.forms.edit', $form) }}" class="font-display text-lg font-bold text-navy hover:underline">{{ $form->name }}</a>
                                @if ($form->isMain()) <span class="badge-gold">On the contact page</span> @endif
                                @if ($form->autoreply) <span class="badge-muted">Automatic reply on</span> @endif
                            </p>
                            <p class="mt-0.5 text-sm text-muted">
                                {{ trans_choice(':count field|:count fields', $form->fields_count) }}
                                · sends to {{ implode(', ', $form->recipientList()) ?: 'nobody yet' }}
                                · <a href="{{ route('admin.contact', ['form' => $form->key]) }}" class="underline">{{ trans_choice(':count message|:count messages', $form->messages_count) }}</a>@if ($form->unread_count) <span class="font-bold text-brand-600">({{ $form->unread_count }} unread)</span>@endif
                            </p>
                            <x-admin.copy-code :code="$form->shortcode()" class="mt-2 max-w-md" />
                            <p class="mt-2 text-sm text-muted">
                                @if ($usedOn[$form->id])
                                    Shows on:
                                    @foreach ($usedOn[$form->id] as [$title, $url])
                                        @if ($url)<a href="{{ $url }}" target="_blank" class="underline">{{ $title }}</a>@else{{ $title }}@endif{{ $loop->last ? '' : ', ' }}
                                    @endforeach
                                @else
                                    Not on any page yet. Paste its shortcode into an article or a page layout.
                                @endif
                            </p>
                        </div>
                        <a href="{{ route('admin.contact.forms.edit', $form) }}" class="btn-outline shrink-0"><x-icon name="pencil" class="size-4" /> {{ $canEdit ? 'Edit' : 'View' }}</a>
                    </li>
                @endforeach
            </ul>
        </section>

        <div class="space-y-3">
            @if ($canEdit)
                <form method="POST" action="{{ route('admin.contact.forms.store') }}" class="card space-y-3 p-4">
                    @csrf
                    <h2 class="font-display text-lg font-bold">Add a form</h2>
                    <p class="text-sm text-muted">It starts with name, email and message. Change the fields and emails next.</p>
                    <div>
                        <label for="new-form-name" class="mb-1 block text-sm font-bold text-navy">Form name</label>
                        <input id="new-form-name" name="name" value="{{ old('name') }}" required maxlength="120" placeholder="Club enquiries" class="field w-full">
                        @if ($newForm->has('name')) <p class="mt-1 text-xs font-bold text-[#b42318]">{{ $newForm->first('name') }}</p> @endif
                    </div>
                    <button class="btn-gold"><x-icon name="plus" class="size-4" /> Add form</button>
                </form>
            @endif

            <section class="card p-4 text-sm">
                <h2 class="font-display text-lg font-bold">Putting a form on a page</h2>
                <ol class="mt-2 list-decimal space-y-2 pl-5 text-muted">
                    <li>Copy the form’s shortcode.</li>
                    <li><span class="font-bold text-navy">In an article:</span> Content › Articles, open the article and paste the shortcode on a line of its own.</li>
                    <li><span class="font-bold text-navy">On any other page:</span> Content › Pages, press Open builder, drag a Text block (under Layout) to where you want the form, and paste the shortcode into it. Publish the page.</li>
                </ol>
                <p class="mt-2 text-muted">Visitors see the form, not the code. If a form is deleted, its shortcode shows nothing.</p>
            </section>
        </div>
    </div>
</x-admin.layout>
