{{--
    The weekly times a coach teaches, which players book lessons in. Used on the coach
    dashboard and on the admin's coach page. Needs $coach (with venues and availabilities)
    and $action, where the form saves to (PUT).
--}}
@php
    use App\Models\Coach;
    use App\Models\CoachAvailability;

    $rows = old('times', $coach->availabilities->map(fn (CoachAvailability $time) => [
        'weekday' => $time->weekday,
        'starts_at' => substr($time->starts_at, 0, 5),
        'ends_at' => substr($time->ends_at, 0, 5),
        'venue_id' => $time->venue_id,
    ])->all());
    $blank = ['weekday' => 6, 'starts_at' => '', 'ends_at' => '', 'venue_id' => ''];
    $field = $field ?? 'site-field';
@endphp

<section id="lesson-times" class="{{ $card ?? 'site-card p-6' }} scroll-mt-24" aria-labelledby="lesson-times-h">
    <h2 id="lesson-times-h" class="{{ $heading ?? 'site-h2' }}">Lesson times</h2>
    <p class="mt-1 text-muted">
        The times {{ $own ?? false ? 'you teach' : 'they teach' }} each week. Players see the free lessons in these times on the profile and book one;
        a booked lesson can’t be booked again. Changing these doesn’t touch lessons already booked.
    </p>

    @if ($errors->has('lesson_minutes') || $errors->has('times') || collect($errors->keys())->contains(fn ($key) => str_starts_with($key, 'times.')))
        <p class="mt-3 rounded-xl bg-[#fde8e6] px-4 py-3 font-bold text-[#b42318]">Please check the lesson times below.</p>
    @endif

    <form method="POST" action="{{ $action }}" class="mt-4 space-y-4"
        x-data="{ rows: @js(array_values($rows)), errors: @js($errors->getMessages()), add() { this.rows.push({ ...@js($blank), weekday: this.rows.length ? this.rows[this.rows.length - 1].weekday : 6 }) } }">
        @csrf
        @method('PUT')

        <div class="flex flex-wrap items-center gap-3">
            <label for="lesson_minutes" class="font-bold">One lesson is</label>
            <select id="lesson_minutes" name="lesson_minutes" class="{{ $field }} w-auto">
                @foreach (Coach::LESSON_LENGTHS as $minutes => $label)
                    <option value="{{ $minutes }}" @selected((int) old('lesson_minutes', $coach->lesson_minutes ?: 60) === $minutes)>{{ $label }}</option>
                @endforeach
            </select>
            @error('lesson_minutes') <p class="font-bold text-[#b42318]">{{ $message }}</p> @enderror
        </div>

        <div class="space-y-3">
            <template x-for="(row, i) in rows" :key="i">
                <div class="flex flex-wrap items-end gap-3 rounded-xl border border-line p-3">
                    <label class="flex min-w-[140px] flex-1 flex-col gap-1">
                        <span class="text-sm font-bold">Day</span>
                        <select :name="`times[${i}][weekday]`" x-model.number="row.weekday" class="{{ $field }}">
                            @foreach (CoachAvailability::WEEKDAYS as $number => $day)
                                <option value="{{ $number }}">{{ $day }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="flex w-32 flex-col gap-1">
                        <span class="text-sm font-bold">From</span>
                        <input type="time" step="900" :name="`times[${i}][starts_at]`" x-model="row.starts_at" class="{{ $field }}" required>
                    </label>
                    <label class="flex w-32 flex-col gap-1">
                        <span class="text-sm font-bold">To</span>
                        <input type="time" step="900" :name="`times[${i}][ends_at]`" x-model="row.ends_at" class="{{ $field }}" required>
                    </label>
                    @if ($coach->venues->isNotEmpty())
                        <label class="flex min-w-[180px] flex-[2_1_180px] flex-col gap-1">
                            <span class="text-sm font-bold">Where</span>
                            <select :name="`times[${i}][venue_id]`" x-model="row.venue_id" class="{{ $field }}">
                                <option value="">To arrange with the player</option>
                                @foreach ($coach->venues as $venue)
                                    <option value="{{ $venue->id }}">{{ $venue->name }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endif
                    <button type="button" @click="rows.splice(i, 1)" class="min-h-11 px-2 font-bold text-[#b42318] hover:underline">Remove</button>
                    <template x-for="message in ['weekday', 'starts_at', 'ends_at', 'venue_id'].map((key) => errors[`times.${i}.${key}`]?.[0]).filter(Boolean)">
                        <p class="basis-full font-bold text-[#b42318]" x-text="message"></p>
                    </template>
                </div>
            </template>
            <p x-show="! rows.length" class="text-muted">No lesson times yet, so players can’t book. Add the times you’re free to teach.</p>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <button type="button" @click="add()" class="{{ $secondary ?? 'site-btn-outline' }}"><x-icon name="plus" class="size-4" /> Add a time</button>
            <button class="{{ $primary ?? 'site-btn-primary' }}">Save lesson times</button>
        </div>
    </form>
</section>
