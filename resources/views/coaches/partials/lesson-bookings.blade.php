{{--
    A coach's upcoming lessons, with the player and a cancel button. Used on the coach
    dashboard and the admin's coach page. Needs $bookings and $cancel (booking => URL).
--}}
<section class="{{ $card ?? 'site-card p-6' }}" aria-labelledby="lessons-booked-h">
    <h2 id="lessons-booked-h" class="{{ $heading ?? 'site-h2' }}">Booked lessons</h2>
    @forelse ($bookings as $booking)
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line py-4 last:border-0 last:pb-0">
            <div class="min-w-0">
                <p class="font-bold">{{ $booking->when() }}</p>
                <p class="text-muted">
                    {{ $booking->user?->name ?? 'A player' }}@if ($booking->user) · <a href="mailto:{{ $booking->user->email }}" class="site-link font-normal">{{ $booking->user->email }}</a>@endif
                    · {{ $booking->lessonLabel() }}@if ($booking->venue) · {{ $booking->venue->name }}@endif
                </p>
                @if ($booking->message)
                    <p class="mt-1 rounded-lg bg-surface px-3 py-2">“{{ $booking->message }}”</p>
                @endif
            </div>
            <form method="POST" action="{{ $cancel($booking) }}" @submit="confirm('Cancel this lesson? We’ll email the player.') || $event.preventDefault()">
                @csrf
                @method('DELETE')
                <button class="{{ $button ?? 'site-btn-outline' }}">Cancel</button>
            </form>
        </div>
    @empty
        <p class="mt-2 text-muted">No lessons booked yet.</p>
    @endforelse
</section>
