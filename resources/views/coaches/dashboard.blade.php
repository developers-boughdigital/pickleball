{{-- A coach's own dashboard: where their profile is up to, what's missing, their photo and details. --}}
@php
    use App\Models\Coach;

    $missing = $coach->missing();
    $checklist = [
        'bio' => 'A short bio in your own words',
        'photo' => 'A photo of you',
        'accreditation' => 'Your accreditation',
        'levels' => 'The levels you teach',
        'rate' => 'Your prices',
        'areas' => 'The suburbs or areas you cover',
    ];
    if ($coach->coaches_juniors) {
        $checklist['wwcc'] = 'Your Working With Children Check';
    }
    $done = count($checklist) - count(array_intersect_key($missing, $checklist));

    // Where the profile is up to, in the coach's terms.
    [$stateTitle, $stateText, $stateClass] = match (true) {
        $coach->status === 'published' => ['Your profile is approved and live', 'Changes you save go live straight away.', 'bg-gum-soft text-gum-text'],
        $coach->consent === 'no' => ['Your profile is off the site', 'You took it down. Your details are kept here in case you want to come back.', 'bg-court-soft text-navy'],
        $coach->status === 'hidden' => ['Your profile is hidden', 'Our team has taken it off the site for now. Get in touch if you’re not sure why.', 'bg-ball-soft text-navy'],
        default => ['Waiting for review', 'We look at every coach profile before it goes live. Fill in the rest while you wait: complete profiles get more enquiries.', 'bg-ball-soft text-navy'],
    };
@endphp

<x-layout title="Coach dashboard">
    <div class="mx-auto max-w-[760px] space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="flex min-w-0 items-center gap-4">
                @if ($coach->photoUrl())
                    <img src="{{ $coach->photoUrl() }}" alt="" class="size-16 shrink-0 rounded-full object-cover ring-4 ring-court-soft">
                @else
                    <span class="grid size-16 shrink-0 place-items-center rounded-full bg-court-soft font-display text-2xl font-bold text-court">{{ $coach->initials() }}</span>
                @endif
                <div class="min-w-0">
                    <p class="font-bold text-muted">Coach dashboard</p>
                    <h1 class="font-display text-4xl leading-[42px] font-bold">{{ $coach->name() }}</h1>
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('explore.coach', $coach) }}" class="site-btn-outline">See your profile</a>
                <a href="{{ route('account') }}" class="site-btn-outline">Your account</a>
            </div>
        </div>

        <section class="rounded-[20px] p-6 {{ $stateClass }}" aria-labelledby="state-h">
            <h2 id="state-h" class="site-h2">{{ $stateTitle }}</h2>
            <p class="mt-1">{{ $stateText }}</p>
            @if ($coach->consent === 'no')
                <form method="POST" action="{{ route('coach.listing') }}" class="mt-4">
                    @csrf
                    <input type="hidden" name="listed" value="1">
                    <button class="site-btn-primary">List me again</button>
                </form>
            @endif
        </section>

        <section class="site-card p-6" aria-labelledby="checklist-h">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="checklist-h" class="site-h2">Your profile</h2>
                <p class="font-bold text-muted">{{ $done }} of {{ count($checklist) }} done</p>
            </div>
            <div class="mt-3 h-2 overflow-hidden rounded-full bg-court-soft" role="presentation">
                <div class="h-full rounded-full bg-court" style="width: {{ round($done / count($checklist) * 100) }}%"></div>
            </div>
            <ul class="mt-4 grid gap-2 sm:grid-cols-2">
                @foreach ($checklist as $key => $label)
                    @php
                        $ready = ! isset($missing[$key]);
                    @endphp
                    <li class="flex items-center gap-2">
                        <span @class(['grid size-6 shrink-0 place-items-center rounded-full', 'bg-gum text-white' => $ready, 'border-2 border-line' => ! $ready])>
                            @if ($ready) <x-icon name="check" class="size-4" /> @endif
                        </span>
                        <span @class(['text-muted line-through' => $ready])>{{ $label }}</span>
                    </li>
                @endforeach
            </ul>
        </section>

        @include('coaches.partials.lesson-bookings', ['bookings' => $bookings, 'cancel' => fn ($booking) => route('lessons.cancel', $booking)])

        @include('coaches.partials.lesson-times', ['coach' => $coach, 'action' => route('coach.availability'), 'own' => true])

        <section class="site-card p-6" aria-labelledby="photo-h">
            <h2 id="photo-h" class="site-h2">Your photo</h2>
            <p class="mt-1 text-muted">A clear, friendly photo of your face. Players are far more likely to get in touch with a coach they can see.</p>
            <div class="mt-4 flex flex-wrap items-center gap-4">
                @if ($coach->photoUrl())
                    <img src="{{ $coach->photoUrl() }}" alt="Your current photo" class="size-24 shrink-0 rounded-full object-cover">
                @endif
                <form method="POST" action="{{ route('coach.photo') }}" enctype="multipart/form-data" class="flex min-w-0 flex-1 flex-wrap items-center gap-3">
                    @csrf
                    <label for="photo" class="sr-only">Choose a photo</label>
                    <input id="photo" type="file" name="photo" accept="image/png,image/jpeg,image/webp" required
                        class="site-field h-auto min-w-0 basis-full py-2 sm:flex-1 sm:basis-auto file:mr-3 file:rounded-lg file:border-0 file:bg-court-soft file:px-3 file:py-1.5 file:font-bold">
                    <button class="site-btn-primary">{{ $coach->photo ? 'Change photo' : 'Upload photo' }}</button>
                </form>
                @if ($coach->photo)
                    <form method="POST" action="{{ route('coach.photo.destroy') }}" @submit="confirm('Remove your photo?') || $event.preventDefault()">
                        @csrf
                        @method('DELETE')
                        <button class="site-link">Remove</button>
                    </form>
                @endif
            </div>
            @error('photo') <p class="mt-2 font-bold text-[#b42318]">{{ $message }}</p> @enderror
        </section>

        @if ($errors->any() && ! $errors->has('photo') && ! collect($errors->keys())->contains(fn ($key) => $key === 'lesson_minutes' || str_starts_with($key, 'times')))
            <p class="rounded-xl bg-[#fde8e6] px-4 py-3 font-bold text-[#b42318]">Please check the fields marked below.</p>
        @endif

        <form method="POST" action="{{ route('coach.update') }}" class="space-y-6">
            @csrf
            @method('PUT')

            @include('coaches.partials.profile-fields', ['coach' => $coach, 'only' => null])

            @if ($coach->venues->isNotEmpty())
                <section class="site-card p-6">
                    <h2 class="site-h2">Venues you coach at</h2>
                    <ul class="mt-3 space-y-1">
                        @foreach ($coach->venues as $venue)
                            <li>{{ $venue->name }} <span class="text-muted">· {{ collect([$venue->suburb, $venue->state])->filter()->implode(', ') }}</span></li>
                        @endforeach
                    </ul>
                    <p class="mt-3 text-muted">Coaching somewhere else as well? <a href="{{ route('contact') }}" class="site-link">Tell us</a> and we’ll add it.</p>
                </section>
            @endif

            <div class="flex flex-wrap items-center gap-4">
                <button class="site-btn-primary min-h-14 px-8 text-lg">Save changes</button>
            </div>
        </form>

        @if ($coach->consent === 'yes')
            <section class="border-t border-line pt-6">
                <h2 class="font-bold">Take your profile off the site</h2>
                <p class="mt-1 text-muted">Players won’t see you any more. Your details stay here, and you can list yourself again later.</p>
                <form method="POST" action="{{ route('coach.listing') }}" class="mt-3" @submit="confirm('Take your coach profile off the site?') || $event.preventDefault()">
                    @csrf
                    <input type="hidden" name="listed" value="0">
                    <button class="site-btn-outline">Take my profile down</button>
                </form>
            </section>
        @endif
    </div>
</x-layout>
