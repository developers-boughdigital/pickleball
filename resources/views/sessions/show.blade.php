{{-- One date of a club session: the details, places left, and booking right here. --}}
@php
    use App\Models\ClubSession;

    $club = $session->club;
    $venue = $session->venue;
    $price = $session->price();
    $left = $session->capacity === null ? null : max(0, $session->capacity - $taken);
    $full = $left === 0;
    $title = ($session->name ?: 'Club session').', '.$date->format('l j F');
    $address = collect([$venue->street_address, $venue->suburb, $venue->state, $venue->postcode])->filter()->unique()->implode(', ');
@endphp

<x-layout :title="$title">
    <div class="mx-auto max-w-[760px]">
        <p><a href="{{ route('explore.venue', $venue) }}#sessions" class="site-link font-normal">← All sessions at {{ $venue->name }}</a></p>

        <article class="mt-4 rounded-[20px] bg-white p-6 shadow-[0_12px_32px_rgb(15_27_45/0.14)] sm:p-8">
            <p class="font-bold text-gum-text">{{ $club->name }}</p>
            <h1 class="mt-1 font-display text-4xl leading-[42px] font-bold">{{ $session->name ?: 'Club session' }}</h1>
            <p class="mt-2 font-display text-2xl leading-8 font-bold text-court">
                {{ $date->format('l j F') }} · {{ $session->timeRange() }}
            </p>

            <dl class="mt-6 grid gap-x-6 gap-y-4 sm:grid-cols-2">
                <div>
                    <dt class="text-muted">Where</dt>
                    <dd class="font-bold">
                        <a href="{{ route('explore.venue', $venue) }}" class="text-navy hover:text-court">{{ $venue->name }}</a>
                        @if ($session->setting) <span class="font-normal text-muted">· {{ ClubSession::SETTINGS[$session->setting] }}</span> @endif
                    </dd>
                    @if ($address) <dd class="text-muted">{{ $address }}</dd> @endif
                </div>
                <div>
                    <dt class="text-muted">Level</dt>
                    <dd class="font-bold">{{ $session->levelLabel() }}</dd>
                    @if ($session->dupr_min || $session->dupr_max)
                        <dd class="text-muted">DUPR {{ $session->dupr_min ? number_format($session->dupr_min, 2) : 'any' }} to {{ $session->dupr_max ? number_format($session->dupr_max, 2) : 'any' }}</dd>
                    @endif
                </div>
                <div>
                    <dt class="text-muted">Price</dt>
                    <dd class="font-bold">{{ $price !== null ? ClubSession::dollars($price).' casual' : 'Not listed yet' }}</dd>
                    @if ($session->member_cents !== null) <dd class="text-muted">{{ ClubSession::dollars($session->member_cents) }} for members</dd> @endif
                </div>
                <div>
                    <dt class="text-muted">How often</dt>
                    <dd class="font-bold">{{ $session->frequencyLabel() }}</dd>
                    @if ($session->seasonLabel()) <dd class="text-muted">{{ $session->seasonLabel() }}</dd> @endif
                </div>
            </dl>

            @if ($session->notes)
                <p class="mt-5 rounded-xl bg-surface px-4 py-3">{{ $session->notes }}</p>
            @endif

            {{-- Booking --}}
            <section class="mt-6 border-t-2 border-navy pt-6" aria-labelledby="book-h">
                <h2 id="book-h" class="site-h2">Book your place</h2>
                <p class="mt-1 text-muted">
                    @if ($left === null)
                        Places aren’t limited.
                    @elseif ($full)
                        All {{ $session->capacity }} places are taken.{{ $waiting ? ' '.$waiting.' '.str('player')->plural($waiting).' waiting.' : '' }}
                    @else
                        {{ $left }} of {{ $session->capacity }} {{ str('place')->plural($session->capacity) }} left.
                    @endif
                    @if ($price !== null) You pay {{ ClubSession::dollars($price) }} at the session. @endif
                </p>

                @error('booking') <p class="mt-4 rounded-xl bg-[#fde8e6] px-4 py-3 font-bold text-[#b42318]">{{ $message }}</p> @enderror

                @if ($mine?->isBooked())
                    <p class="mt-4 rounded-xl bg-gum-soft px-4 py-3 font-bold text-gum-text">You’re booked. See you on {{ $date->format('l') }}!</p>
                @elseif ($mine?->isWaiting())
                    <p class="mt-4 rounded-xl bg-ball-soft px-4 py-3 font-bold">You’re number {{ $mine->waitlistPosition() }} on the waitlist. If a place frees up it’s yours, and your account page shows it.</p>
                @endif

                @if ($started)
                    <p class="mt-4 text-muted">This session has started, so bookings are closed. Pick another date below.</p>
                @elseif ($mine)
                    <form method="POST" action="{{ route('sessions.cancel', [$session, $date->toDateString()]) }}" class="mt-4"
                        @submit="confirm(@js($mine->isBooked() ? 'Cancel your booking?' : 'Leave the waitlist?')) || $event.preventDefault()">
                        @csrf
                        @method('DELETE')
                        <button class="site-btn-outline">{{ $mine->isBooked() ? 'Cancel my booking' : 'Leave the waitlist' }}</button>
                    </form>
                @elseif (auth()->check())
                    <form method="POST" action="{{ route('sessions.book', [$session, $date->toDateString()]) }}" class="mt-4 flex flex-col gap-4">
                        @csrf
                        @if ($session->members_only)
                            <label class="flex cursor-pointer items-start gap-3">
                                <input type="checkbox" name="member" value="1" @checked(old('member')) required class="mt-0.5 size-6 shrink-0 accent-court">
                                <span>This session is for members. I’m a member of {{ $club->name }}.</span>
                            </label>
                            @error('member') <p class="font-bold text-[#b42318]">{{ $message }}</p> @enderror
                        @endif
                        <button class="site-btn-ball min-h-14 text-lg sm:self-start sm:px-10">{{ $full ? 'Join the waitlist' : 'Book my place' }}</button>
                        <p class="text-sm text-muted">Booking as {{ auth()->user()->name }}. You can cancel here or on your account page.</p>
                    </form>
                @else
                    <div class="mt-4 flex flex-wrap items-center gap-3">
                        <a href="{{ route('sessions.sign-in', [$session, $date->toDateString()]) }}" class="site-btn-ball min-h-14 px-8 text-lg">Sign in to book</a>
                        <span class="text-muted">New here? <a href="{{ route('register') }}" class="site-link">Create a free account</a>, then book.</span>
                    </div>
                @endif
            </section>
        </article>

        @if ($otherDates->isNotEmpty())
            <section class="mt-8" aria-labelledby="dates-h">
                <h2 id="dates-h" class="site-h2">Other dates</h2>
                <ul class="mt-3 flex flex-wrap gap-2">
                    @foreach ($otherDates as $other)
                        <li><a href="{{ $session->bookingUrl($other) }}" class="site-btn-outline min-h-11">{{ $other->format('D j M') }}</a></li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
</x-layout>
