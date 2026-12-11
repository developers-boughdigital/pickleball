{{--
    A session's fields. Takes $session (null when adding) and $club: the club page passes its club
    and gets a venue list here; the Sessions page passes null and shows its own club and venue pickers.
--}}

@php
    use App\Models\Club;
    use App\Models\ClubSession;

    $id = $session?->id ?? 'new';
    // After a failed save, only the form that was sent gets its old input back.
    $mine = old('session_form') === $id;
    $old = fn (string $field, $saved) => $mine ? old($field, $saved) : $saved;
    $value = fn (string $field, $fallback = null) => $old($field, $session?->getAttribute($field) ?? $fallback);
    $time = fn (string $field, string $fallback) => substr((string) $value($field, $fallback), 0, 5);
    $day = fn (string $field) => ($date = $value($field)) instanceof \DateTimeInterface ? $date->format('Y-m-d') : $date;
    $dollars = fn (?int $cents) => $cents === null ? null : rtrim(rtrim(number_format($cents / 100, 2, '.', ''), '0'), '.');
    $levels = $old('levels', $session?->levels ?? []) ?? [];
@endphp

<input type="hidden" name="session_form" value="{{ $id }}">
<div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4" x-data="{ frequency: @js($value('frequency', 'weekly')) }">
    @if ($club)
        <label class="grid gap-1 text-sm lg:col-span-2">
            <span class="font-medium">Venue</span>
            <select name="venue_id" class="field" required>
                @foreach ($club->venues as $venue)
                    <option value="{{ $venue->id }}" @selected($value('venue_id', $club->venues->first()?->id) === $venue->id)>{{ $venue->name }}{{ $venue->suburb ? ', '.$venue->suburb : '' }}</option>
                @endforeach
            </select>
        </label>
    @endif
    <label class="grid gap-1 text-sm">
        <span class="font-medium">Day</span>
        <select name="weekday" class="field" required>
            @foreach (ClubSession::WEEKDAYS as $number => $weekday)
                <option value="{{ $number }}" @selected((int) $value('weekday', 1) === $number)>{{ $weekday }}</option>
            @endforeach
        </select>
    </label>
    <div class="grid min-w-0 grid-cols-[repeat(2,minmax(0,1fr))] gap-2 text-sm">
        <label class="grid min-w-0 gap-1 [&>input]:min-w-0"><span class="font-medium">Starts</span><input type="time" name="starts_at" value="{{ $time('starts_at', '10:00') }}" class="field" required></label>
        <label class="grid min-w-0 gap-1 [&>input]:min-w-0"><span class="font-medium">Ends</span><input type="time" name="ends_at" value="{{ $time('ends_at', '12:00') }}" class="field" required></label>
    </div>
    @unless ($club)
        <label class="grid gap-1 text-sm lg:col-span-2">
            <span class="font-medium">Session ID <span class="font-normal text-muted">(optional, from the sessions sheet)</span></span>
            <input name="ref" value="{{ $value('ref') }}" class="field font-mono" maxlength="20" placeholder="S0019">
        </label>
    @endunless

    <label class="grid gap-1 text-sm">
        <span class="font-medium">How often</span>
        <select name="frequency" class="field" x-model="frequency">
            @foreach (ClubSession::FREQUENCIES as $key => $label)
                <option value="{{ $key }}" @selected($value('frequency', 'weekly') === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <label class="grid gap-1 text-sm" x-show="frequency === 'monthly'" x-cloak>
        <span class="font-medium">Which week</span>
        <select name="week_of_month" class="field" :disabled="frequency !== 'monthly'">
            @foreach (ClubSession::WEEKS_OF_MONTH as $number => $label)
                <option value="{{ $number }}" @selected((int) $value('week_of_month', 1) === $number)>{{ $label }} of the month</option>
            @endforeach
        </select>
    </label>
    <div class="grid min-w-0 grid-cols-[repeat(2,minmax(0,1fr))] gap-2 text-sm lg:col-span-2">
        <label class="grid min-w-0 gap-1 [&>input]:min-w-0"><span class="font-medium">First date <span class="font-normal text-muted">(optional)</span></span><input type="date" name="valid_from" value="{{ $day('valid_from') }}" class="field"></label>
        <label class="grid min-w-0 gap-1 [&>input]:min-w-0"><span class="font-medium">Last date <span class="font-normal text-muted">(optional)</span></span><input type="date" name="valid_to" value="{{ $day('valid_to') }}" class="field"></label>
    </div>
    <p class="-mt-1 text-xs text-muted sm:col-span-2 lg:col-span-4">For a season, set both dates. A fortnightly session runs in the week of its first date, then every second week.</p>

    <label class="grid gap-1 text-sm lg:col-span-2">
        <span class="font-medium">Name <span class="font-normal text-muted">(the session type)</span></span>
        <input name="name" value="{{ $value('name') }}" class="field" placeholder="Social play, Come and try, Drills, Box league" maxlength="80">
    </label>
    <label class="grid gap-1 text-sm">
        <span class="font-medium">Courts</span>
        <select name="setting" class="field">
            <option value="">Not stated</option>
            @foreach (ClubSession::SETTINGS as $key => $label)
                <option value="{{ $key }}" @selected($value('setting') === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <label class="grid gap-1 text-sm">
        <span class="font-medium">Places <span class="font-normal text-muted">(blank: no limit)</span></span>
        <input type="number" name="capacity" value="{{ $value('capacity') }}" min="1" max="500" class="field" placeholder="16">
    </label>

    <fieldset class="text-sm lg:col-span-2">
        <legend class="font-medium">Levels <span class="font-normal text-muted">(none ticked means all levels)</span></legend>
        <div class="mt-1.5 flex flex-wrap gap-x-4 gap-y-1.5">
            @foreach (Club::LEVELS as $key => $label)
                <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="levels[]" value="{{ $key }}" @checked(in_array($key, $levels)) class="rounded border-line-strong"> {{ $label }}</label>
            @endforeach
        </div>
    </fieldset>
    <div class="grid min-w-0 grid-cols-[repeat(2,minmax(0,1fr))] gap-2 text-sm">
        <label class="grid min-w-0 gap-1 [&>input]:min-w-0"><span class="font-medium">DUPR from</span><input type="number" step="0.01" min="1" max="8" name="dupr_min" value="{{ $value('dupr_min') }}" class="field" placeholder="2.0"></label>
        <label class="grid min-w-0 gap-1 [&>input]:min-w-0"><span class="font-medium">to</span><input type="number" step="0.01" min="1" max="8" name="dupr_max" value="{{ $value('dupr_max') }}" class="field" placeholder="4.24"></label>
    </div>
    <div class="grid min-w-0 grid-cols-[repeat(2,minmax(0,1fr))] gap-2 text-sm">
        <label class="grid min-w-0 gap-1 [&>input]:min-w-0"><span class="font-medium">Casual $</span><input type="number" step="0.01" min="0" name="casual" value="{{ $old('casual', $dollars($session?->casual_cents)) }}" class="field" placeholder="13"></label>
        <label class="grid min-w-0 gap-1 [&>input]:min-w-0"><span class="font-medium">Members $</span><input type="number" step="0.01" min="0" name="member" value="{{ $old('member', $dollars($session?->member_cents)) }}" class="field" placeholder="8"></label>
    </div>

    <label class="grid gap-1 text-sm lg:col-span-2">
        <span class="font-medium">Notes <span class="font-normal text-muted">(optional, shown to players)</span></span>
        <input name="notes" value="{{ $value('notes') }}" class="field" maxlength="500" placeholder="Paddles lent. Not on public holidays.">
    </label>
    <label class="inline-flex items-center gap-2 self-end pb-2 text-sm lg:col-span-2">
        <input type="hidden" name="members_only" value="0">
        <input type="checkbox" name="members_only" value="1" @checked($value('members_only', false)) class="rounded border-line-strong">
        Members only <span class="text-muted">(players confirm they’re members when they book)</span>
    </label>

    <details class="text-sm sm:col-span-2 lg:col-span-4" @if ($mine && $errors->hasAny(['source_url', 'checked_on', 'checked_by', 'booking_url'])) open @endif>
        <summary class="cursor-pointer font-medium text-muted">Where the details came from</summary>
        <div class="mt-2 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <label class="grid gap-1 lg:col-span-2">
                <span class="font-medium">Source link</span>
                <input type="url" name="source_url" value="{{ $value('source_url') }}" class="field" placeholder="https://">
            </label>
            <label class="grid gap-1">
                <span class="font-medium">Date checked</span>
                <input type="date" name="checked_on" value="{{ $day('checked_on') }}" class="field">
            </label>
            <label class="grid gap-1">
                <span class="font-medium">Checked by</span>
                <input name="checked_by" value="{{ $value('checked_by') }}" class="field" maxlength="120">
            </label>
            <label class="grid gap-1 lg:col-span-4">
                <span class="font-medium">Club’s own booking page <span class="font-normal text-muted">(for our records only: players book on this site)</span></span>
                <input type="url" name="booking_url" value="{{ $value('booking_url') }}" class="field" placeholder="https://">
            </label>
        </div>
    </details>

    <label class="inline-flex items-center gap-2 text-sm lg:col-span-4">
        <input type="hidden" name="is_active" value="0">
        <input type="checkbox" name="is_active" value="1" @checked($value('is_active', true)) class="rounded border-line-strong">
        Running now <span class="text-muted">(untick to hide it for a break without deleting it)</span>
    </label>
</div>
