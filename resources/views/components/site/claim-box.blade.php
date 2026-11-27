{{-- Under the name on a club or venue page: "Claim this listing", "your claim is with us", or "you manage this". --}}
@props(['listing', 'kind'])

@php
    $user = auth()->user();
    $manages = $listing->isEditableBy($user);
    $waiting = ! $manages && $user && $listing->claims()->pending()->where('user_id', $user->id)->exists();
    $noun = $kind === 'club' ? 'club' : 'venue';
@endphp

@if ($manages)
    <div {{ $attributes->class('flex flex-wrap items-center justify-between gap-3 rounded-xl bg-gum-soft px-4 py-3') }}>
        <p class="inline-flex items-center gap-2 font-bold text-gum-text"><x-icon name="check" class="size-5" /> You manage this {{ $noun }}. Changes go live straight away.</p>
        <a href="{{ route('manage.edit', [$kind, $listing]) }}" class="site-btn-primary">Edit this listing</a>
    </div>
@elseif ($waiting)
    <div {{ $attributes->class('flex flex-wrap items-center justify-between gap-3 rounded-xl bg-ball-soft px-4 py-3') }}>
        <p class="font-bold">Your claim for this {{ $noun }} is with our team. We’ll email you once it’s checked.</p>
        <a href="{{ route('account') }}" class="site-link">See your claims</a>
    </div>
@elseif ($listing->canBeClaimed())
    {{-- TDC017 in the Narrandjeri venue page design. --}}
    <div {{ $attributes->class('flex flex-wrap items-center justify-between gap-4 rounded-xl bg-court-soft px-4 py-[18px] sm:px-6 sm:py-[22px]') }}>
        <div>
            <h3 class="font-display text-[22px] leading-7 font-bold">Do you run {{ $listing->name }}?</h3>
            <p class="text-muted">Claim this page free to add your {{ $kind === 'club' ? 'sessions, fees and contacts' : 'courts, hours, hire prices and photos' }}.</p>
        </div>
        <a href="{{ route('claims.create', [$kind, $listing]) }}" class="site-btn-primary w-full sm:w-auto" rel="nofollow">Claim your {{ $noun }} page</a>
    </div>
@elseif ($listing->listing_status === 'claimed')
    <p {{ $attributes->class('inline-flex items-center gap-2 text-muted') }}><x-icon name="check" class="size-4 text-gum-text" /> Managed by the {{ $noun }}</p>
@endif
