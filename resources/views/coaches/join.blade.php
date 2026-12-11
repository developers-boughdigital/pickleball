{{-- "List yourself as a coach": the account (for visitors) and the start of the coach profile, in one form. --}}
@php
    use App\Http\Controllers\CoachSignupController;
    use App\Models\Coach;
    use Illuminate\Support\Str;

    // A signed-in player's name, split into first and last, to start them off.
    $draft = new Coach([
        'first_name' => $user ? Str::before($user->name, ' ') : null,
        'last_name' => $user && str_contains($user->name, ' ') ? Str::after($user->name, ' ') : null,
    ]);
    $error = 'font-bold text-[#b42318]';
@endphp

<x-layout title="List yourself as a coach">
    <div class="mx-auto max-w-[760px]">
        <h1 class="font-display text-4xl leading-[42px] font-bold">List yourself as a coach</h1>
        <p class="mt-2 text-lg leading-7 text-muted">
            Players come to {{ config('app.name') }} to find a coach near them. Tell us a little about your coaching and we’ll set up your profile.
            It’s free. You can add a photo and more detail from your coach dashboard straight after.
        </p>

        <ul class="mt-4 grid gap-2 sm:grid-cols-3">
            @foreach (['Free to list' => 'No fees to be found by players.', 'You stay in charge' => 'Change your details or take your profile down any time.', 'Checked by a person' => 'We look at every profile before it goes live.'] as $point => $text)
                <li class="rounded-xl bg-court-soft px-4 py-3">
                    <p class="font-bold">{{ $point }}</p>
                    <p class="text-muted">{{ $text }}</p>
                </li>
            @endforeach
        </ul>

        @if ($errors->any())
            <p class="mt-6 rounded-xl bg-[#fde8e6] px-4 py-3 font-bold text-[#b42318]">Please check the fields marked below.</p>
        @endif

        <form method="POST" action="{{ route('coaches.join.store') }}" class="mt-6 space-y-6" data-reload>
            @csrf

            @if ($user)
                <p class="site-card p-6">You’re signed in as <strong>{{ $user->email }}</strong>. Your coach profile goes on this account.</p>
            @else
                <section class="site-card p-6">
                    <h2 class="site-h2">Your account</h2>
                    <p class="mt-1 text-muted">
                        You’ll use it to sign in and look after your profile.
                        Already have one? <a href="{{ route('coaches.join.sign-in') }}" class="site-link" data-reload>Log in first</a>.
                    </p>
                    <div class="mt-4 grid gap-5 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <x-input name="email" label="Email" type="email" required autocomplete="username" />
                        </div>
                        <x-input name="password" label="Password" type="password" required autocomplete="new-password" />
                        <x-input name="password_confirmation" label="Confirm password" type="password" required autocomplete="new-password" />
                    </div>
                </section>
            @endif

            @include('coaches.partials.profile-fields', ['coach' => $draft, 'only' => CoachSignupController::FIELDS])

            <section class="site-card p-6">
                <label class="flex items-start gap-3">
                    <input type="checkbox" name="consent" value="1" class="mt-1 size-5 shrink-0 accent-court" @checked(old('consent')) required>
                    <span>
                        <span class="font-bold">You may list me as a coach.</span>
                        <span class="block text-muted">{{ config('app.name') }} can show the details I give here to players once my profile is checked. I can change them, or take my profile down, at any time from my coach dashboard.</span>
                    </span>
                </label>
                @error('consent') <p class="mt-2 {{ $error }}">{{ $message }}</p> @enderror
            </section>

            <div class="flex flex-wrap items-center gap-4">
                <button class="site-btn-primary min-h-14 px-8 text-lg">{{ $user ? 'Create my coach profile' : 'Create my account and profile' }}</button>
                <a href="{{ route('explore.coaches') }}" class="site-link">Cancel</a>
            </div>
        </form>
    </div>
</x-layout>
