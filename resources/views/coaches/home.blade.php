{{-- For coaches: what listing involves, and the ways in: register, log in, or the coach dashboard. --}}
@php
    use App\Models\Club;
    use App\Models\Coach;

    $steps = [
        ['Register', 'Your account and the basics in a couple of minutes: where you coach, the levels you teach and your prices.'],
        ['We check it', 'A real person looks at every coach profile before it goes live.'],
        ['Players find you', 'Your profile shows to players looking for a coach, with your levels, prices and where you coach.'],
    ];
    $dashboard = [
        ['pencil', 'Change your details any time', 'Prices, levels, lessons and the suburbs you cover. Changes to a live profile go up straight away.'],
        ['user', 'Add your photo and bio', 'Players are far more likely to get in touch with a coach they can see.'],
        ['check', 'See where your profile is up to', 'Waiting for review or live, and a checklist of what’s still missing.'],
        ['eye-off', 'Take it down whenever you like', 'One button takes your profile off the site. Your details stay, in case you come back.'],
    ];
    $questions = [
        ['Does it cost anything?', 'No. Listing yourself as a coach is free.'],
        ['I think you already list me. What do I do?', 'Register anyway, with the same name. We may have your public details from your website or club, and we’ll join your registration to that profile so there’s only one of you.'],
        ['Do I need to be accredited?', 'No. Tell us what you have, from Pickleball Australia levels to a tennis coaching background, and players see it on your profile.'],
        ['Who sees my phone and email?', 'Players do, once your profile is live, so they can get in touch. Your Working With Children Check number is only ever seen by our team.'],
        ['I coach juniors. What do you need?', 'Your Working With Children Check number and its expiry. Juniors show on your profile once we’ve sighted it.'],
    ];
@endphp

<x-site title="For coaches" description="Coach pickleball? List yourself for free and get found by players near you, with your levels, prices and where you coach."
    :canonical="route('coaches.home')">

    <section class="bg-court text-white" aria-labelledby="for-coaches-h">
        <div class="site-wrap grid items-center gap-10 py-12 sm:py-16 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)] lg:gap-14">
            <div class="min-w-0">
                <p class="font-bold text-ball">For coaches</p>
                <h1 id="for-coaches-h" class="mt-2 font-display text-[40px] leading-[44px] font-bold sm:text-[56px] sm:leading-[60px]">Coach pickleball? Get found by players near you.</h1>
                <p class="mt-4 max-w-[60ch] text-lg leading-7 text-court-soft">
                    List your coaching on {{ config('app.name') }} for free. Players looking for lessons see your levels, prices and where you coach, and get in touch with you.
                </p>

                <div class="mt-7 flex flex-wrap items-center gap-3">
                    @if ($coach)
                        <a href="{{ route('coach.dashboard') }}" class="site-btn-ball min-h-14 px-7 text-lg">Go to your coach dashboard</a>
                    @elseif ($user)
                        <a href="{{ route('coaches.join') }}" class="site-btn-ball min-h-14 px-7 text-lg">List yourself as a coach</a>
                        <span class="text-court-soft">Signed in as {{ $user->email }}</span>
                    @else
                        <a href="{{ route('coaches.join') }}" class="site-btn-ball min-h-14 px-7 text-lg">Register as a coach</a>
                        <a href="{{ route('coaches.login') }}" data-reload class="site-btn min-h-14 border-white px-7 text-lg text-white hover:bg-white hover:text-court">Coach login</a>
                    @endif
                </div>
            </div>

            {{-- What a profile looks like. A picture of the idea, so screen readers get one line. --}}
            <figure class="rounded-[24px] bg-white p-5 text-navy shadow-[0_20px_48px_rgb(15_27_45/0.30)] sm:p-6" role="img" aria-label="Example coach profile card with accreditation, levels and price">
                <div class="flex items-center gap-4" aria-hidden="true">
                    <span class="grid size-16 shrink-0 place-items-center rounded-full bg-court-soft font-display text-2xl font-bold text-court ring-4 ring-ball">YN</span>
                    <div class="min-w-0">
                        <b class="block font-display text-2xl leading-7">Your name</b>
                        <span class="text-muted">{{ Coach::ACCREDITATIONS['pa2'] }}</span>
                    </div>
                </div>
                <div class="mt-4 flex flex-wrap gap-2" aria-hidden="true">
                    @foreach (['beginner' => 'bg-level-beginner', 'intermediate' => 'bg-level-intermediate', 'advanced' => 'bg-level-advanced'] as $level => $colour)
                        <span class="{{ $colour }} rounded-full px-3 py-0.5 text-sm font-bold text-white">{{ Club::LEVELS[$level] }}</span>
                    @endforeach
                </div>
                <p class="mt-4 text-muted" aria-hidden="true">Private lessons and small groups. Doubles strategy, third shot drops and getting new players rallying.</p>
                <div class="mt-4 flex flex-wrap items-end justify-between gap-3 border-t border-line pt-4" aria-hidden="true">
                    <span><span class="text-muted">From</span> <b class="font-display text-[28px] leading-7">$70</b> <span class="text-muted">an hour</span></span>
                    <span class="rounded-xl bg-court px-4 py-2 font-bold text-white">Send an enquiry</span>
                </div>
            </figure>
        </div>
    </section>

    <section class="site-wrap py-12 sm:py-16" aria-labelledby="how-h">
        <h2 id="how-h" class="font-display text-[32px] leading-9 font-bold">How it works</h2>
        <ol class="mt-6 grid gap-3 md:grid-cols-3">
            @foreach ($steps as [$step, $what])
                <li class="site-card flex gap-4 p-5">
                    <b class="font-display text-[32px] leading-8 text-court">{{ $loop->iteration }}</b>
                    <span><b class="block text-lg">{{ $step }}</b><span class="text-muted">{{ $what }}</span></span>
                </li>
            @endforeach
        </ol>
    </section>

    <section class="bg-court-soft" aria-labelledby="dashboard-h">
        <div class="site-wrap py-12 sm:py-16">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h2 id="dashboard-h" class="font-display text-[32px] leading-9 font-bold">Your coach dashboard</h2>
                    <p class="mt-1 text-lg text-muted">Where you look after your profile, once you’ve registered.</p>
                </div>
                @if ($coach)
                    <a href="{{ route('coach.dashboard') }}" class="site-btn-primary min-h-12 px-6">Open your dashboard</a>
                @elseif (! $user)
                    <a href="{{ route('coaches.login') }}" data-reload class="site-btn-outline min-h-12 px-6">Already registered? Coach login</a>
                @endif
            </div>
            <ul class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($dashboard as [$icon, $title, $text])
                    <li class="rounded-xl bg-white p-5">
                        <span class="grid size-11 place-items-center rounded-full bg-court text-white"><x-icon :name="$icon" class="size-5" /></span>
                        <b class="mt-3 block text-lg">{{ $title }}</b>
                        <span class="text-muted">{{ $text }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>

    <section class="site-wrap py-12 sm:py-16" aria-labelledby="questions-h">
        <h2 id="questions-h" class="font-display text-[32px] leading-9 font-bold">Questions coaches ask</h2>
        <div class="mt-6 max-w-[820px] space-y-3">
            @foreach ($questions as [$question, $answer])
                <details class="site-card group p-0">
                    <summary class="flex min-h-14 cursor-pointer list-none items-center justify-between gap-4 px-5 py-3 font-bold [&::-webkit-details-marker]:hidden">
                        {{ $question }}
                        <x-icon name="plus" class="size-5 shrink-0 text-court transition group-open:rotate-45" />
                    </summary>
                    <p class="px-5 pb-5 text-muted">{{ $answer }}</p>
                </details>
            @endforeach
        </div>

        @unless ($coach)
            <div class="mt-10 flex flex-wrap items-center justify-between gap-6 rounded-[20px] bg-gum-soft p-8">
                <div class="min-w-0 flex-[1_1_360px]">
                    <h2 class="site-h2">Ready to be found?</h2>
                    <p class="mt-2">It’s free, and you stay in charge of your profile.</p>
                </div>
                <a href="{{ route('coaches.join') }}" class="site-btn-primary min-h-14 text-lg">{{ $user ? 'List yourself as a coach' : 'Register as a coach' }}</a>
            </div>
        @endunless
    </section>
</x-site>
