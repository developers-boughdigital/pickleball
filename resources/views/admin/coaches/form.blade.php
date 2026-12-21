@php
    use App\Models\Club;
    use App\Models\Coach;

    $editing = $coach->exists;
    $value = fn (string $field) => old($field, $coach->getAttribute($field));
    $date = fn (string $field) => old($field, $coach->getAttribute($field)?->format('Y-m-d'));
    $dollars = fn (string $field, string $column) => old($field, $coach->getAttribute($column) === null ? null : rtrim(rtrim(number_format($coach->getAttribute($column) / 100, 2, '.', ''), '0'), '.'));
    $yesNo = fn (string $field) => old($field, $coach->getAttribute($field));
    $levels = old('levels', $coach->levels ?? []);
    $venueRefs = old('venue_refs_text', $coach->relationLoaded('venues') ? $coach->venues->pluck('ref')->sort()->implode(', ') : '');
    $venueError = collect($errors->getMessages())->first(fn ($messages, $key) => str_starts_with($key, 'venue_refs'))[0] ?? null;
    $textarea = 'field h-auto w-full py-2';
@endphp

<x-admin.layout :title="$editing ? 'Edit '.$coach->name() : 'Add coach'" :breadcrumb="['Coaches', $editing ? $coach->name() : 'Add coach']">
    <a href="{{ $editing ? route('admin.coaches.show', $coach) : route('admin.coaches.index') }}" class="inline-flex items-center gap-1 text-sm text-muted hover:text-ink-950">
        <x-icon name="chevron-left" class="size-4" /> {{ $editing ? $coach->name() : 'Coaches' }}
    </a>

    <form method="POST" action="{{ $editing ? route('admin.coaches.update', $coach) : route('admin.coaches.store') }}" enctype="multipart/form-data"
        x-data="{ dirty: false }" @input="dirty = true" @change="dirty = true" class="mt-3 space-y-3">
        @csrf
        @if ($editing) @method('PUT') @endif
        <input type="hidden" name="levels_sent" value="1">

        <x-admin.form-heading icon="award">
            <h1 class="truncate font-display text-2xl leading-7 font-bold sm:text-[28px] sm:leading-8">{{ $editing ? $coach->name() : 'New coach' }}</h1>
            <p class="truncate text-sm text-muted">
                @if ($editing)
                    <span class="font-mono">{{ $coach->ref }}</span> · {{ $coach->location() }}
                    @if ($coach->user) · runs their own profile ({{ $coach->user->email }}) @endif
                @else
                    New coaches start as drafts. They can only go live once they’ve said yes to being listed.
                @endif
            </p>
        </x-admin.form-heading>

        @if ($errors->any())
            <p class="rounded-lg bg-red-50 p-3 text-sm text-red-700">Please check the fields marked below.</p>
        @endif

        <section class="card p-3 sm:p-4">
            <h2 class="mb-3 font-display text-lg leading-6 font-bold">Coach</h2>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <x-admin.input name="first_name" label="First name" :value="$value('first_name')" required maxlength="100" />
                <x-admin.input name="last_name" label="Last name" :value="$value('last_name')" maxlength="100" />
                <x-admin.input name="ref" label="Coach ID" icon="tag" :value="$value('ref')" maxlength="20" class="font-mono uppercase" />
                <x-admin.field-select name="accreditation" label="Accreditation" :options="Coach::ACCREDITATIONS" :selected="$value('accreditation')" placeholder="Not known" />
                <x-admin.input name="accreditation_expiry" label="Accreditation expiry" type="date" :value="$date('accreditation_expiry')" />
                <x-admin.input name="rate" label="Rate from (AUD per hour)" type="number" step="0.01" min="0" inputmode="decimal" :value="$dollars('rate', 'rate_cents')" />
                <x-admin.input name="group_rate" label="Group rate (AUD per player)" type="number" step="0.01" min="0" inputmode="decimal" :value="$dollars('group_rate', 'group_rate_cents')" />
                <fieldset class="sm:col-span-2 xl:col-span-1">
                    <legend class="mb-1 text-sm font-bold text-navy">Teaches</legend>
                    <div class="flex flex-wrap gap-1.5">
                        @foreach (Club::LEVELS as $code => $level)
                            <label class="flex cursor-pointer items-center gap-1.5 rounded-md border border-line-strong px-2 py-1 text-sm has-checked:border-court has-checked:bg-court-soft">
                                <input type="checkbox" name="levels[]" value="{{ $code }}" class="accent-court" @checked(in_array($code, $levels))> {{ $level }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <div class="sm:col-span-2">
                    <label for="specialties" class="mb-1 block text-sm font-bold text-navy">Specialties</label>
                    <textarea id="specialties" name="specialties" rows="2" maxlength="1000" class="{{ $textarea }}">{{ $value('specialties') }}</textarea>
                </div>
                <div class="sm:col-span-2">
                    <label for="lesson_types" class="mb-1 block text-sm font-bold text-navy">Lesson types</label>
                    <textarea id="lesson_types" name="lesson_types" rows="2" maxlength="1000" class="{{ $textarea }}" placeholder="Private (1:1), small group, junior program">{{ $value('lesson_types') }}</textarea>
                </div>
                <div class="sm:col-span-2 xl:col-span-4">
                    <label for="bio" class="mb-1 block text-sm font-bold text-navy">Bio <span class="font-normal text-muted">· 40 to 80 words, in our words or theirs</span></label>
                    <textarea id="bio" name="bio" rows="4" maxlength="2000" class="{{ $textarea }}">{{ $value('bio') }}</textarea>
                    @error('bio') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
            </div>
        </section>

        <section class="card p-3 sm:p-4">
            <h2 class="mb-3 font-display text-lg leading-6 font-bold">Where they coach</h2>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <x-admin.input name="suburb" label="Home suburb" :value="$value('suburb')" maxlength="100" />
                <x-admin.field-select name="state" label="State" :options="Coach::STATES" :selected="$value('state')" />
                <x-admin.input name="council" label="Council (LGA)" :value="$value('council')" maxlength="100" />
                <x-admin.input name="city" label="City or region" :value="$value('city')" maxlength="100" />
                <div class="sm:col-span-2">
                    <x-admin.input name="areas" label="Suburbs or areas covered" :value="$value('areas')" maxlength="1000" placeholder="Caulfield, Mentone, Cheltenham" />
                </div>
                <div class="sm:col-span-2">
                    <x-admin.input name="venue_refs_text" label="Venue IDs" icon="map-pin" :value="$venueRefs" class="font-mono uppercase" placeholder="V0411, V0502" hint="Venues they coach at, separated by commas." />
                    @if ($venueError) <p class="mt-1 flex items-center gap-1 text-xs text-red-600"><x-icon name="triangle-alert" class="size-3.5" /> {{ $venueError }}</p> @endif
                </div>
            </div>
        </section>

        <section class="card p-3 sm:p-4">
            <h2 class="mb-3 font-display text-lg leading-6 font-bold">Contact and photo</h2>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <x-admin.input name="email" label="Contact email" type="email" :value="$value('email')" maxlength="255" />
                <x-admin.input name="phone" label="Phone" type="tel" :value="$value('phone')" maxlength="40" />
                <div class="sm:col-span-2">
                    <x-admin.input name="website" label="Website" type="url" :value="$value('website')" maxlength="255" placeholder="https://" />
                </div>
                {{-- The link follows the picker, so saving the form keeps the picture just chosen. --}}
                <div class="sm:col-span-2" @photo-changed.window="$el.querySelector('input').value = $event.detail.stored ?? ''">
                    <x-admin.input name="photo" label="Photo link (with permission)" :value="$value('photo')" maxlength="500" :hint="$editing ? 'Or add one below. A new picture replaces the link.' : 'Or upload one. An upload replaces the link.'" />
                </div>
                @if ($editing)
                    <div class="sm:col-span-2 xl:col-span-4">
                        <x-photo-picker round :url="$coach->photoUrl()" :upload="route('admin.photos.update', ['coach', $coach->slug])" :remove="route('admin.photos.destroy', ['coach', $coach->slug])"
                            label="Photo" hint="Their face, clear and friendly. You’ll crop it to a circle. Saved as soon as you choose it." />
                    </div>
                @else
                <div class="sm:col-span-2">
                    <label for="photo_file" class="mb-1 block text-sm font-bold text-navy">Upload a photo</label>
                    <div class="flex items-center gap-3">
                        @if ($coach->photoUrl())
                            <img src="{{ $coach->photoUrl() }}" alt="" class="size-12 shrink-0 rounded-full object-cover">
                        @endif
                        <input id="photo_file" type="file" name="photo_file" accept="image/png,image/jpeg,image/webp"
                            class="field h-auto w-full py-1.5 text-sm file:mr-3 file:rounded-md file:border-0 file:bg-surface file:px-3 file:py-1 file:text-sm file:font-medium">
                    </div>
                    @error('photo_file') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                @endif
            </div>
        </section>

        <section class="card p-3 sm:p-4">
            <h2 class="font-display text-lg leading-6 font-bold">Juniors and the Working With Children Check</h2>
            <p class="mb-3 text-sm text-muted">Juniors only show on a profile once the check is sighted and in date. The number and expiry are for platform admins only.</p>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <x-admin.yes-no name="coaches_juniors" label="Coaches juniors" :value="$yesNo('coaches_juniors')" />
                <x-admin.yes-no name="wwcc_sighted" label="WWCC sighted" :value="$yesNo('wwcc_sighted')" />
                <x-admin.input name="wwcc_number" label="WWCC number" :value="$value('wwcc_number')" maxlength="40" class="font-mono" />
                <x-admin.input name="wwcc_expiry" label="WWCC expiry" type="date" :value="$date('wwcc_expiry')" />
            </div>
        </section>

        <section class="card p-3 sm:p-4">
            <h2 class="font-display text-lg leading-6 font-bold">Consent, checks and publishing</h2>
            <p class="mb-3 text-sm text-muted">Published needs consent “Yes” and record status “Checked”. Otherwise it’s saved as a draft (or waiting for review, for a coach who signed up).</p>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <x-admin.field-select name="consent" label="Consent to be listed" :options="Coach::CONSENTS" :selected="$value('consent')" :placeholder="false" />
                <x-admin.input name="consent_at" label="Consent date" type="date" :value="$date('consent_at')" />
                <x-admin.field-select name="record_status" label="Record status" :options="Coach::RECORD_STATUSES" :selected="$value('record_status')" :placeholder="false" />
                <x-admin.field-select name="status" label="Status" :options="Coach::STATUSES" :selected="$value('status')" :placeholder="false" />
                <x-admin.input name="checked_at" label="Date checked" type="date" :value="$date('checked_at')" />
                <x-admin.input name="checked_by" label="Checked by" :value="$value('checked_by')" maxlength="100" />
                <x-admin.input name="source_type" label="Source type" :value="$value('source_type')" maxlength="100" placeholder="Own website" />
                <x-admin.input name="source_url" label="Source URL" :value="$value('source_url')" maxlength="2000" />
                <div class="sm:col-span-2 xl:col-span-4">
                    <label for="notes" class="mb-1 block text-sm font-bold text-navy">Notes <span class="font-normal text-muted">· staff only</span></label>
                    <textarea id="notes" name="notes" rows="4" maxlength="10000" class="{{ $textarea }}">{{ $value('notes') }}</textarea>
                </div>
            </div>
        </section>

        <x-admin.form-actions>
            <a href="{{ $editing ? route('admin.coaches.show', $coach) : route('admin.coaches.index') }}" class="btn-outline">Cancel</a>
            <button class="btn-gold">{{ $editing ? 'Save changes' : 'Add coach' }}</button>
        </x-admin.form-actions>
    </form>
</x-admin.layout>
