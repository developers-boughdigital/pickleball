{{-- [coach-finder level="beginner"]: opens the coach directory, filtered to one level when given. --}}
<aside class="not-prose site-card my-8 flex flex-wrap items-center justify-between gap-4 p-6">
    <div>
        <p class="site-h3">Find a coach{{ $level ? ' for '.strtolower(\App\Models\Club::LEVELS[$level]).' players' : '' }}</p>
        <p class="text-muted">Private lessons, small groups and clinics near you.</p>
    </div>
    <a href="{{ route('explore.coaches', $level ? ['levels' => [$level]] : []) }}" class="site-btn-primary">See coaches</a>
</aside>
