<x-admin.layout title="Contact messages" :breadcrumb="['Contact', 'Messages']">
    <x-admin.page-header title="Contact messages" subtitle="Everything sent through your forms. Each one is also emailed to whoever the form sends to.">
        <a href="{{ route('contact') }}" target="_blank" class="btn-outline"><x-icon name="external-link" class="size-4" /> Contact page</a>
        <a href="{{ route('admin.contact.forms') }}" class="btn-gold"><x-icon name="pencil" class="size-4" /> Forms</a>
    </x-admin.page-header>

    <div class="mt-4 grid grid-cols-2 gap-3 xl:grid-cols-3">
        <x-admin.stat label="Messages" :value="number_format($stats['total'])" note="All time" />
        <x-admin.stat label="Unread" :value="number_format($stats['unread'])" note="Opening one marks it read" note-class="text-brand-600" />
        <x-admin.stat label="Email failed" :value="number_format($stats['failed'])" note="Saved here; send again once email works" note-class="text-amber-600" />
    </div>

    <form method="GET" class="mt-4 flex flex-wrap gap-2">
        <div class="min-w-0 flex-[1_1_260px]"><x-admin.search :value="$search" placeholder="Search names, emails and messages" /></div>
        @if ($forms->count() > 1)
            <select name="form" onchange="this.form.requestSubmit()" class="field w-auto" aria-label="Form">
                <option value="">All forms</option>
                @foreach ($forms as $option)
                    <option value="{{ $option->key }}" @selected($form?->is($option))>{{ $option->name }}</option>
                @endforeach
            </select>
            @if ($show !== 'all') <input type="hidden" name="show" value="{{ $show }}"> @endif
        @endif
        @foreach (['all' => 'All', 'unread' => 'Unread', 'failed' => 'Email failed'] as $key => $label)
            <a href="{{ route('admin.contact', array_filter(['show' => $key === 'all' ? null : $key, 'search' => $search, 'form' => $form?->key])) }}" @class(['btn-outline', 'border-court bg-court-soft' => $show === $key])>{{ $label }}</a>
        @endforeach
    </form>

    <div class="card mt-3 overflow-hidden">
        <ul class="divide-y divide-line">
            @forelse ($messages as $message)
                <li @class(['flex items-start gap-3 px-4 py-3 transition hover:bg-surface', 'bg-brand-50/50' => ! $message->read_at])>
                    <span @class(['mt-2 size-2.5 shrink-0 rounded-full', 'bg-court' => ! $message->read_at, 'bg-transparent' => $message->read_at]) title="{{ $message->read_at ? 'Read' : 'Unread' }}"></span>
                    <a href="{{ route('admin.contact.show', $message) }}" class="min-w-0 flex-1 text-navy no-underline">
                        <span class="flex flex-wrap items-center gap-2">
                            <span @class(['font-bold' => ! $message->read_at])>{{ $message->name ?: ($message->email ?: 'No name given') }}</span>
                            @if ($message->email && $message->name) <span class="text-sm text-muted">{{ $message->email }}</span> @endif
                            @if ($message->mail_error) <span class="badge-danger" title="{{ $message->mail_error }}">Email failed</span> @endif
                            @if ($forms->count() > 1) <span class="badge-muted">{{ $message->form?->name ?? 'Form deleted' }}</span> @endif
                        </span>
                        <span class="block truncate text-sm text-muted">{{ $message->summary() }}</span>
                    </a>
                    <span class="shrink-0 text-sm text-muted" title="{{ $message->created_at->format('j M Y, g:ia') }}">{{ $message->created_at->diffForHumans(short: true) }}</span>
                </li>
            @empty
                <li class="px-4 py-8 text-center text-muted">
                    {{ $search || $show !== 'all' || $form ? 'No messages match.' : 'No messages yet. They’ll show here as soon as someone fills in one of your forms.' }}
                </li>
            @endforelse
        </ul>
        <x-admin.pagination :paginator="$messages" noun="message" />
    </div>
</x-admin.layout>
