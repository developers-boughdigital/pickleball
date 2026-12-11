{{--
    A coach's own details, for the sign-up form and the coach dashboard.
    $coach: the profile (new on sign-up). $only: the fields to show, or null for all of them.
--}}
@php
    use App\Models\Club;
    use App\Models\Coach;

    $only ??= null;
    $show = fn (string $field) => $only === null || in_array($field, $only, true);
    $value = fn (string $field) => old($field, $coach->getAttribute($field));
    $date = fn (string $field) => old($field, $coach->getAttribute($field)?->format('Y-m-d'));
    $dollars = fn (string $field, string $column) => old($field, $coach->getAttribute($column) === null ? null : rtrim(rtrim(number_format($coach->getAttribute($column) / 100, 2, '.', ''), '0'), '.'));
    $levels = old('levels', $coach->levels ?? []);
    $juniors = old('coaches_juniors', $coach->coaches_juniors === null ? '' : (int) $coach->coaches_juniors);
    $error = 'font-bold text-[#b42318]';

    // field => [label, type, help, full width]
    $sections = [
        'About you' => [
            'first_name' => ['First name', 'text', null, false],
            'last_name' => ['Last name', 'text', null, false],
            'phone' => ['Phone', 'tel', 'Players see this once your profile is live.', false],
            'email' => ['Email for players', 'email', 'Where enquiries go. It can be your coaching business’s email.', false],
            'website' => ['Website', 'url', null, true],
        ],
        'Where you coach' => [
            'suburb' => ['Home suburb', 'text', null, false],
            'state' => ['State', Coach::STATES, null, false],
            'areas' => ['Suburbs or areas you cover', 'text', 'For example: Caulfield, Mentone, Cheltenham', true],
        ],
        'Your coaching' => [
            'accreditation' => ['Accreditation', Coach::ACCREDITATIONS, null, false],
            'accreditation_expiry' => ['Accreditation expiry', 'date', null, false],
            'lesson_types' => ['Lessons you offer', 'text', 'For example: private (1:1), small group, junior program', true],
            'specialties' => ['What you’re known for', 'textarea', 'For example: third shot drops, doubles strategy, getting beginners rallying', true],
            'rate' => ['Private lessons from ($ an hour)', 'money', null, false],
            'group_rate' => ['Group sessions ($ a player)', 'money', null, false],
            'bio' => ['About you as a coach', 'textarea', '40 to 80 words works best. Your experience, who you coach and how.', true],
        ],
    ];
    $columns = ['rate' => 'rate_cents', 'group_rate' => 'group_rate_cents'];
@endphp

<input type="hidden" name="levels_sent" value="1">

@foreach ($sections as $heading => $fields)
    @php
        $fields = array_filter($fields, fn ($field) => $show($columns[$field] ?? $field), ARRAY_FILTER_USE_KEY);
    @endphp
    @continue(! $fields && ! ($heading === 'Your coaching' && $show('levels')))
    <section class="site-card p-6">
        <h2 class="site-h2 mb-4">{{ $heading }}</h2>
        <div class="grid gap-5 sm:grid-cols-2">
            @foreach ($fields as $field => [$label, $type, $help, $wide])
                <div @class(['flex flex-col gap-1.5', 'sm:col-span-2' => $wide])>
                    <label for="{{ $field }}" class="font-bold">{{ $label }} @if ($field === 'first_name') <span class="sr-only">(required)</span> @endif</label>
                    @if ($help) <p class="text-muted" id="{{ $field }}-help">{{ $help }}</p> @endif
                    @if ($type === 'textarea')
                        <textarea id="{{ $field }}" name="{{ $field }}" rows="4" maxlength="{{ $field === 'bio' ? 2000 : 1000 }}" class="site-field h-auto py-3" @if ($help) aria-describedby="{{ $field }}-help" @endif>{{ $value($field) }}</textarea>
                    @elseif (is_array($type))
                        <select id="{{ $field }}" name="{{ $field }}" class="site-field">
                            <option value="">{{ $field === 'state' ? 'Pick a state' : 'Not listed' }}</option>
                            @foreach (array_is_list($type) ? array_combine($type, $type) : $type as $code => $option)
                                <option value="{{ $code }}" @selected((string) $value($field) === (string) $code)>{{ $option }}</option>
                            @endforeach
                        </select>
                    @elseif ($type === 'money')
                        <input id="{{ $field }}" name="{{ $field }}" type="number" step="0.01" min="0" inputmode="decimal" value="{{ $dollars($field, $columns[$field]) }}" class="site-field">
                    @else
                        <input id="{{ $field }}" name="{{ $field }}" type="{{ $type }}" value="{{ $type === 'date' ? $date($field) : $value($field) }}" class="site-field"
                            @if ($field === 'first_name') required @endif
                            @if ($type === 'url') placeholder="https://" @endif
                            @if ($help) aria-describedby="{{ $field }}-help" @endif>
                    @endif
                    @error($columns[$field] ?? $field) <p class="{{ $error }}">{{ $message }}</p> @enderror
                </div>
            @endforeach
        </div>

        @if ($heading === 'Your coaching' && $show('levels'))
            <fieldset class="mt-5">
                <legend class="font-bold">Levels you teach</legend>
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach (Club::LEVELS as $code => $level)
                        <label class="site-chip has-checked:border-court has-checked:bg-court-soft">
                            <input type="checkbox" name="levels[]" value="{{ $code }}" class="size-5 accent-court" @checked(in_array($code, $levels))>
                            {{ $level }}
                        </label>
                    @endforeach
                </div>
                @error('levels.*') <p class="mt-1 {{ $error }}">{{ $message }}</p> @enderror
            </fieldset>
        @endif
    </section>
@endforeach

@if ($show('coaches_juniors'))
    <section class="site-card p-6" x-data="{ juniors: @js((string) $juniors) }">
        <h2 class="site-h2">Coaching juniors</h2>
        <p class="mt-1 text-muted">Juniors only show on your profile once we’ve sighted your Working With Children Check. Only our team sees the number.</p>
        <div class="mt-4 grid gap-5 sm:grid-cols-2">
            <div class="flex flex-col gap-1.5 sm:col-span-2">
                <label for="coaches_juniors" class="font-bold">Do you coach juniors (under 18)?</label>
                <select id="coaches_juniors" name="coaches_juniors" class="site-field sm:w-60" x-model="juniors">
                    <option value="">Not saying</option>
                    <option value="1">Yes</option>
                    <option value="0">No</option>
                </select>
            </div>
            <div class="flex flex-col gap-1.5" x-show="juniors === '1'" x-cloak>
                <label for="wwcc_number" class="font-bold">Working With Children Check number</label>
                <input id="wwcc_number" name="wwcc_number" value="{{ $value('wwcc_number') }}" maxlength="40" class="site-field font-mono" autocomplete="off">
                @error('wwcc_number') <p class="{{ $error }}">{{ $message }}</p> @enderror
            </div>
            <div class="flex flex-col gap-1.5" x-show="juniors === '1'" x-cloak>
                <label for="wwcc_expiry" class="font-bold">Expiry date</label>
                <input id="wwcc_expiry" name="wwcc_expiry" type="date" value="{{ $date('wwcc_expiry') }}" class="site-field">
                @error('wwcc_expiry') <p class="{{ $error }}">{{ $message }}</p> @enderror
            </div>
        </div>
        @if ($coach->exists && $coach->coaches_juniors)
            <p class="mt-4 font-bold {{ $coach->showsJuniors() ? 'text-gum-text' : 'text-muted' }}">
                {{ $coach->showsJuniors() ? 'Check sighted: juniors show on your profile.' : ($coach->wwcc_number ? 'We haven’t sighted your check yet. We’ll be in touch.' : 'Add your check number so juniors can show on your profile.') }}
            </p>
        @endif
    </section>
@endif
