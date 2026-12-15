@php($who = $message->name ?: ($message->email ?: 'No name given'))

<x-admin.layout :title="'Message from '.$who" :breadcrumb="['Contact', 'Messages', $who]">
    <a href="{{ route('admin.contact') }}" class="inline-flex items-center gap-1 text-sm text-muted hover:text-ink-950">
        <x-icon name="chevron-left" class="size-4" /> Messages
    </a>

    <div class="mt-3 grid gap-3 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <article class="card p-4 sm:p-6">
            <h1 class="font-display text-2xl font-bold">{{ $who }}</h1>
            <p class="text-sm text-muted">
                {{ $message->created_at->format('l j F Y, g:ia') }}
                @if ($message->user) · signed in as {{ $message->user->name }} @endif
            </p>
            <p class="mt-1 flex flex-wrap items-center gap-2 text-sm text-muted">
                @if ($message->form)
                    <a href="{{ route('admin.contact.forms.edit', $message->form) }}" class="badge-muted no-underline">{{ $message->form->name }}</a>
                @else
                    <span class="badge-muted">Form deleted</span>
                @endif
                @if ($message->page) <span>Sent from <a href="{{ $message->page }}" target="_blank" class="underline">{{ preg_replace('~^https?://[^/]+~', '', $message->page) ?: '/' }}</a></span> @endif
            </p>

            <dl class="mt-4 divide-y divide-line border-t border-line">
                @foreach ($message->fields as $field)
                    <div class="grid gap-1 py-3 sm:grid-cols-[12rem_minmax(0,1fr)] sm:gap-4">
                        <dt class="font-bold text-muted">{{ $field['label'] }}</dt>
                        <dd class="whitespace-pre-line">{{ $field['value'] !== '' ? $field['value'] : '—' }}</dd>
                    </div>
                @endforeach
            </dl>
        </article>

        <aside class="space-y-3">
            <section class="card p-4">
                <h2 class="font-bold">Reply</h2>
                @if ($message->email)
                    <p class="mt-1 text-sm text-muted">Reply from your own email. The team email for this message already has the right reply-to address.</p>
                    <a href="mailto:{{ $message->email }}?subject={{ rawurlencode('Re: '.($message->summary() ?: 'your message')) }}" class="btn-gold mt-3 w-full justify-center">
                        <x-icon name="mail" class="size-4" /> Email {{ $message->email }}
                    </a>
                @else
                    <p class="mt-1 text-sm text-muted">They didn’t leave an email address.</p>
                @endif
            </section>

            <section class="card p-4">
                <h2 class="font-bold">Email to the team</h2>
                @if ($message->mailed_at)
                    <p class="mt-1 text-sm text-emerald-700">Sent {{ $message->mailed_at->format('j M Y, g:ia') }}.</p>
                @elseif ($message->mail_error)
                    <p class="mt-1 text-sm font-bold text-[#b42318]">Didn’t send.</p>
                    <p class="mt-1 text-xs break-words text-muted">{{ $message->mail_error }}</p>
                @else
                    <p class="mt-1 text-sm text-muted">Not sent.</p>
                @endif
                @can('contact.update')
                    <form method="POST" action="{{ route('admin.contact.resend', $message) }}" class="mt-3">
                        @csrf
                        <button class="btn-outline w-full justify-center">{{ $message->mailed_at ? 'Send the email again' : 'Try sending again' }}</button>
                    </form>
                @endcan
            </section>

            <section class="card flex flex-wrap gap-2 p-4">
                <form method="POST" action="{{ route('admin.contact.unread', $message) }}">
                    @csrf
                    <button class="btn-outline">Mark as unread</button>
                </form>
                @can('contact.delete')
                    <form method="POST" action="{{ route('admin.contact.destroy', $message) }}" @submit="confirm('Delete this message?') || $event.preventDefault()">
                        @csrf @method('DELETE')
                        <button class="btn-quiet text-[#b42318]">Delete</button>
                    </form>
                @endcan
            </section>
        </aside>
    </div>
</x-admin.layout>
