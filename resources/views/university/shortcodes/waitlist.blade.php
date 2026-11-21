{{-- A shortcode whose tool isn't live yet (or is switched off) shows this instead of breaking the page. --}}
<aside class="not-prose site-card my-8 flex flex-wrap items-center justify-between gap-4 border-2 border-dashed border-line-strong p-6">
    <div>
        <p class="font-bold text-gum-text">Coming soon</p>
        <p class="site-h3">{{ $code['label'] }}</p>
        <p class="text-muted">{{ $code['about'] }}</p>
    </div>
    @guest
        <a href="{{ route('register') }}" class="site-btn-outline">Sign up to hear first</a>
    @endguest
</aside>
