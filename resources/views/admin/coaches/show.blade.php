@php
    use App\Models\Coach;

    $yesNo = fn (?bool $value) => $value === null ? 'Unknown' : ($value ? 'Yes' : 'No');
    $details = fn (array $rows) => array_filter($rows, fn ($value) => filled($value));
    $short = fn (string $url) => preg_replace('~^https?://(www\.)?~', '', rtrim($url, '/'));
    $blockers = $coach->publishBlockers();
    // A Platform admin can publish anyone who hasn't said no (CoachController::approve).
    $adminCanPublish = $coach->consent === 'not_asked' && auth()->user()->hasRole(\App\Models\Role::SUPER_ADMIN);
@endphp

<x-admin.layout :title="$coach->name()" :breadcrumb="['Coaches', $coach->name()]">
    <a href="{{ route('admin.coaches.index') }}" class="inline-flex items-center gap-1 text-sm text-muted hover:text-ink-950">
        <x-icon name="chevron-left" class="size-4" /> Coaches
    </a>

    <div class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div class="flex min-w-0 items-center gap-3">
            @if ($coach->photoUrl())
                <img src="{{ $coach->photoUrl() }}" alt="" class="size-14 shrink-0 rounded-full object-cover">
            @else
                <span class="grid size-14 shrink-0 place-items-center rounded-full bg-court-soft text-lg font-bold text-court-deep">{{ $coach->initials() }}</span>
            @endif
            <div class="min-w-0">
                <h1 class="font-display text-2xl leading-7 font-bold sm:text-[28px] sm:leading-8">{{ $coach->name() }}</h1>
                <p class="flex flex-wrap items-center gap-2 text-sm text-muted">
                    <span class="font-mono">{{ $coach->ref }}</span>
                    <span class="{{ $coach->statusBadge() }}">{{ Coach::STATUSES[$coach->status] ?? $coach->status }}</span>
                    <span class="badge-muted">{{ Coach::RECORD_STATUSES[$coach->record_status] ?? $coach->record_status }}</span>
                    @if ($coach->location()) <span>{{ $coach->location() }}</span> @endif
                </p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @can('coaches.publish')
                @if ($coach->status === 'published')
                    <form method="POST" action="{{ route('admin.coaches.status', $coach) }}">
                        @csrf
                        <input type="hidden" name="status" value="hidden">
                        <button class="btn-outline"><x-icon name="eye-off" class="size-4" /> Hide</button>
                    </form>
                @elseif ($coach->consent === 'yes' || $adminCanPublish)
                    <form method="POST" action="{{ route('admin.coaches.status', $coach) }}"
                        @submit="confirm(@js($adminCanPublish ? 'Publish '.$coach->name().'? Their consent will be recorded as yes, today, given by you.' : ($coach->record_status === 'checked' ? 'Publish '.$coach->name().'?' : 'Mark '.$coach->name().'’s details as checked and publish?'))) || $event.preventDefault()">
                        @csrf
                        <input type="hidden" name="status" value="published">
                        <button class="btn-gold"><x-icon name="check" class="size-4" /> {{ $coach->status === 'pending' ? 'Approve and publish' : 'Publish' }}</button>
                    </form>
                @endif
            @endcan
            @can('coaches.delete')
                <form method="POST" action="{{ route('admin.coaches.destroy', $coach) }}" @submit="confirm(@js('Delete '.$coach->name().'?')) || $event.preventDefault()">
                    @csrf
                    @method('DELETE')
                    <button class="btn-outline text-red-600 hover:bg-red-50"><x-icon name="trash" class="size-4" /> Delete</button>
                </form>
            @endcan
            @can('coaches.update')
                <a href="{{ route('admin.coaches.edit', $coach) }}" class="btn-gold"><x-icon name="pencil" class="size-4" /> Edit</a>
            @endcan
        </div>
    </div>

    @if ($coach->status !== 'published' && $blockers && ! $adminCanPublish)
        <p class="mt-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">
            Can’t go live yet: {{ lcfirst(implode(' ', $blockers)) }}
            @if ($coach->consent === 'not_asked') Ask them, then set their consent on the edit page. @endif
        </p>
    @endif

    @if ($matches->isNotEmpty() && $coach->status !== 'published')
        <section class="card mt-4 border-l-4 border-l-ball p-4">
            <h2 class="font-display text-lg font-bold">Already listed?</h2>
            <p class="text-sm text-muted">This coach signed up on the site, and we already have a profile that looks like theirs. Merging moves their account, consent and the details they typed onto that profile, which keeps its ID and our checks. This sign-up is then removed.</p>
            <ul class="mt-3 divide-y divide-line text-sm">
                @foreach ($matches as $match)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <span>
                            <a href="{{ route('admin.coaches.show', $match) }}" class="font-medium hover:underline">{{ $match->name() }}</a>
                            <span class="font-mono text-muted">{{ $match->ref }}</span>
                            <span class="text-muted">· {{ collect([$match->location(), $match->email, Coach::STATUSES[$match->status] ?? null])->filter()->implode(' · ') }}</span>
                        </span>
                        @can('coaches.update')
                            <form method="POST" action="{{ route('admin.coaches.merge', [$coach, $match]) }}"
                                @submit="confirm(@js('Merge this sign-up into '.$match->ref.' '.$match->name().'? The sign-up is removed.')) || $event.preventDefault()">
                                @csrf
                                <button class="btn-outline"><x-icon name="git-branch" class="size-4" /> Merge into {{ $match->ref }}</button>
                            </form>
                        @endcan
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <div class="mt-4 grid gap-3 xl:grid-cols-3">
        <div class="space-y-3 xl:col-span-2">
            <section class="card p-4 text-sm sm:p-5">
                <h2 class="mb-2 font-display text-lg font-bold">About</h2>
                @if ($coach->bio)
                    <p class="whitespace-pre-line">{{ $coach->bio }}</p>
                @else
                    <p class="text-muted">No bio yet.</p>
                @endif
                <dl class="mt-4 grid gap-x-6 gap-y-2 sm:grid-cols-2">
                    @foreach ($details([
                        'Accreditation' => collect([$coach->accreditationLabel(), $coach->accreditation_expiry ? 'expires '.$coach->accreditation_expiry->format('j M Y') : null])->filter()->implode(', '),
                        'Teaches' => $coach->levelNames(),
                        'Specialties' => $coach->specialties,
                        'Lesson types' => $coach->lesson_types,
                        'Rate from' => Coach::dollars($coach->rate_cents) ? Coach::dollars($coach->rate_cents).' an hour' : null,
                        'Group rate' => Coach::dollars($coach->group_rate_cents) ? Coach::dollars($coach->group_rate_cents).' a player' : null,
                        'Areas covered' => $coach->areas,
                    ]) as $label => $text)
                        <div>
                            <dt class="text-xs font-bold text-muted">{{ $label }}</dt>
                            <dd class="whitespace-pre-line">{{ $text }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>

            <section class="card p-3 sm:p-4">
                <h2 class="mb-2 font-display text-lg font-bold">Venues</h2>
                @forelse ($coach->venues as $venue)
                    <div class="flex items-center justify-between gap-3 border-b border-line py-2 text-sm last:border-0">
                        <a href="{{ route('admin.venues.show', $venue) }}" class="font-medium hover:underline">{{ $venue->name }}</a>
                        <span class="text-muted"><span class="font-mono">{{ $venue->ref }}</span> · {{ collect([$venue->suburb, $venue->state])->filter()->implode(', ') }}</span>
                    </div>
                @empty
                    <p class="text-sm text-muted">Not linked to a venue. Add Venue IDs on the edit page.</p>
                @endforelse
            </section>

            @php
                $adminCard = ['card' => 'card p-4 text-sm sm:p-5', 'heading' => 'font-display text-lg font-bold'];
            @endphp
            @include('coaches.partials.lesson-bookings', $adminCard + [
                'bookings' => $bookings,
                'cancel' => fn ($booking) => route('admin.coaches.bookings.cancel', [$coach, $booking]),
                'button' => 'btn-outline',
            ])
            @can('coaches.update')
                @include('coaches.partials.lesson-times', $adminCard + [
                    'action' => route('admin.coaches.availability', $coach),
                    'field' => 'field',
                    'primary' => 'btn-gold',
                    'secondary' => 'btn-outline',
                ])
            @endcan

            @if ($coach->notes)
                <section class="card p-4 text-sm sm:p-5">
                    <h2 class="mb-2 font-display text-lg font-bold">Notes <span class="text-sm font-normal text-muted">· staff only</span></h2>
                    <p class="whitespace-pre-line text-muted">{{ $coach->notes }}</p>
                </section>
            @endif
        </div>

        <aside class="space-y-3">
            <section class="card p-4 text-sm">
                <h2 class="mb-2 font-display text-lg font-bold">Account and consent</h2>
                <dl class="space-y-2">
                    <div>
                        <dt class="text-xs font-bold text-muted">Account</dt>
                        <dd>{{ $coach->user ? $coach->user->name.' · '.$coach->user->email : 'None. Nobody runs this profile yet.' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-bold text-muted">Consent to be listed</dt>
                        <dd>{{ Coach::CONSENTS[$coach->consent] ?? $coach->consent }}{{ $coach->consent_at ? ', '.$coach->consent_at->format('j M Y') : '' }}</dd>
                    </div>
                </dl>
            </section>

            <section class="card p-4 text-sm">
                <h2 class="mb-2 font-display text-lg font-bold">Contact</h2>
                <dl class="space-y-2">
                    @foreach ($details(['Email' => $coach->email, 'Phone' => $coach->phone]) as $label => $text)
                        <div><dt class="text-xs font-bold text-muted">{{ $label }}</dt><dd class="break-all">{{ $text }}</dd></div>
                    @endforeach
                    @if ($coach->website)
                        <div><dt class="text-xs font-bold text-muted">Website</dt><dd><a href="{{ $coach->website }}" target="_blank" rel="noopener" class="break-all text-brand-600 hover:underline">{{ $short($coach->website) }}</a></dd></div>
                    @endif
                </dl>
            </section>

            <section class="card p-4 text-sm">
                <h2 class="mb-2 font-display text-lg font-bold">Juniors and WWCC</h2>
                <dl class="space-y-2">
                    <div><dt class="text-xs font-bold text-muted">Coaches juniors</dt><dd>{{ $yesNo($coach->coaches_juniors) }}</dd></div>
                    <div><dt class="text-xs font-bold text-muted">WWCC sighted</dt><dd>{{ $yesNo($coach->wwcc_sighted) }}</dd></div>
                    @foreach ($details(['WWCC number' => $coach->wwcc_number, 'WWCC expiry' => $coach->wwcc_expiry?->format('j M Y')]) as $label => $text)
                        <div><dt class="text-xs font-bold text-muted">{{ $label }}</dt><dd class="font-mono">{{ $text }}</dd></div>
                    @endforeach
                </dl>
                @if ($coach->coaches_juniors && ! $coach->showsJuniors())
                    <p class="mt-3 rounded-lg bg-amber-50 p-2 text-xs text-amber-900">Juniors won’t show on the profile until the check is sighted and in date.</p>
                @endif
            </section>

            <section class="card p-4 text-sm">
                <h2 class="mb-2 font-display text-lg font-bold">Source</h2>
                <dl class="space-y-2">
                    @foreach ($details([
                        'Source type' => $coach->source_type,
                        'Checked' => collect([$coach->checked_at?->format('j M Y'), $coach->checked_by])->filter()->implode(' by '),
                        'Council (LGA)' => $coach->council,
                        'City or region' => $coach->city,
                        'Added' => $coach->created_at?->format('j M Y'),
                    ]) as $label => $text)
                        <div><dt class="text-xs font-bold text-muted">{{ $label }}</dt><dd>{{ $text }}</dd></div>
                    @endforeach
                    @if ($coach->source_url)
                        <div>
                            <dt class="text-xs font-bold text-muted">Source URL</dt>
                            <dd class="space-y-0.5">
                                @foreach (array_filter(array_map('trim', explode('|', $coach->source_url))) as $link)
                                    @if (preg_match('#^https?://#i', $link))
                                        <a href="{{ $link }}" target="_blank" rel="noopener" class="block break-all text-brand-600 hover:underline">{{ $short($link) }}</a>
                                    @else
                                        <span class="block">{{ $link }}</span>
                                    @endif
                                @endforeach
                            </dd>
                        </div>
                    @endif
                </dl>
            </section>
        </aside>
    </div>
</x-admin.layout>
