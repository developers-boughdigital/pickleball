{{-- The fields of one weekly session, for adding and editing (Admin\ClubSessionController). Takes $club and $session (null when adding). --}}

@php
    use App\Models\Club;
    use App\Models\ClubSession;

    $id = $session?->id ?? 'new';
    // After a failed save only the form that was sent gets its typing back.
    $mine = old('session_form') === $id;
    $old = fn (string $field, $saved) => $mine ? old($field, $saved) : $saved;
    $value = fn (string $field, $fallback = null) => $old($field, $session?->getAttribute($field) ?? $fallback);
    $time = fn (string $field, string $fallback) => substr((string) $value($field, $fallback), 0, 5);
    $dollars = fn (?int $cents) => $cents === null ? null : rtrim(rtrim(number_format($cents / 100, 2, '.', ''), '0'), '.');
    $levels = $old('levels', $session?->levels ?? []) ?? [];
    // One venue: no need to choose.
    $venues = $club->venues;
@endphp

<input type="hidden" name="session_form" value="{{ $id }}">
<div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
    <label class="grid gap-1 text-sm lg:col-span-2">
        <span class="font-medium">Venue</span>
        <select name="venue_id" class="field" required>
            @foreach ($venues as $venue)
                <option value="{{ $venue->id }}" @selected($value('venue_id', $venues->first()?->id) === $venue->id)>{{ $venue->name }}{{ $venue->suburb ? ', '.$venue->suburb : '' }}</option>
            @endforeach
        </select>
    </label>
    <label class="grid gap-1 text-sm">
        <span class="font-medium">Day</span>
        <select name="weekday" class="field" required>
            @foreach (ClubSession::WEEKDAYS as $number => $day)
                <option value="{{ $number }}" @selected((int) $value('weekday', 1) === $number)>{{ $day }}</option>
            @endforeach
        </select>
    </label>
    <div class="grid grid-cols-2 gap-2 text-sm">
        <label class="grid gap-1"><span class="font-medium">Starts</span><input type="time" name="starts_at" value="{{ $time('starts_at', '10:00') }}" class="field" required></label>
        <label class="grid gap-1"><span class="font-medium">Ends</span><input type="time" name="ends_at" value="{{ $time('ends_at', '12:00') }}" class="field" required></label>
    </div>

    <label class="grid gap-1 text-sm lg:col-span-2">
        <span class="font-medium">Name <span class="font-normal text-slate-500">(optional)</span></span>
        <input name="name" value="{{ $value('name') }}" class="field" placeholder="Social play, Come and try, Drills" maxlength="80">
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
        <span class="font-medium">Places <span class="font-normal text-slate-500">(optional)</span></span>
        <input type="number" name="capacity" value="{{ $value('capacity') }}" min="1" max="500" class="field" placeholder="16">
    </label>

    <fieldset class="text-sm lg:col-span-2">
        <legend class="font-medium">Levels <span class="font-normal text-slate-500">(none ticked means all levels)</span></legend>
        <div class="mt-1.5 flex flex-wrap gap-x-4 gap-y-1.5">
            @foreach (Club::LEVELS as $key => $label)
                <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="levels[]" value="{{ $key }}" @checked(in_array($key, $levels)) class="rounded border-slate-300"> {{ $label }}</label>
            @endforeach
        </div>
    </fieldset>
    <div class="grid grid-cols-2 gap-2 text-sm">
        <label class="grid gap-1"><span class="font-medium">DUPR from</span><input type="number" step="0.01" min="1" max="8" name="dupr_min" value="{{ $value('dupr_min') }}" class="field" placeholder="2.0"></label>
        <label class="grid gap-1"><span class="font-medium">to</span><input type="number" step="0.01" min="1" max="8" name="dupr_max" value="{{ $value('dupr_max') }}" class="field" placeholder="4.24"></label>
    </div>
    <div class="grid grid-cols-2 gap-2 text-sm">
        <label class="grid gap-1"><span class="font-medium">Casual $</span><input type="number" step="0.01" min="0" name="casual" value="{{ $old('casual', $dollars($session?->casual_cents)) }}" class="field" placeholder="13"></label>
        <label class="grid gap-1"><span class="font-medium">Members $</span><input type="number" step="0.01" min="0" name="member" value="{{ $old('member', $dollars($session?->member_cents)) }}" class="field" placeholder="8"></label>
    </div>

    <label class="grid gap-1 text-sm lg:col-span-2">
        <span class="font-medium">Booking link <span class="font-normal text-slate-500">(if different from the club’s)</span></span>
        <input type="url" name="booking_url" value="{{ $value('booking_url') }}" class="field" placeholder="{{ $club->booking_url ?: 'https://' }}">
    </label>
    <label class="grid gap-1 text-sm lg:col-span-2">
        <span class="font-medium">Notes <span class="font-normal text-slate-500">(optional, shown on the venue page)</span></span>
        <input name="notes" value="{{ $value('notes') }}" class="field" maxlength="500" placeholder="Paddles lent. Not on public holidays.">
    </label>

    <label class="inline-flex items-center gap-2 text-sm lg:col-span-4">
        <input type="hidden" name="is_active" value="0">
        <input type="checkbox" name="is_active" value="1" @checked($value('is_active', true)) class="rounded border-slate-300">
        Running now <span class="text-slate-500">(untick to hide it for a break without deleting it)</span>
    </label>
</div>
