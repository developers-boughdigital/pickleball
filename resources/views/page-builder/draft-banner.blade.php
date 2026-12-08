{{-- Only people who can open the builder see drafts, and they get told it's one. --}}
<div class="site-wrap pt-4">
    <p class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-ball-soft px-4 py-3 ring-1 ring-ball">
        <span><strong>Previewing the draft layout.</strong> Visitors still see the published page.</span>
        <a href="{{ route('admin.pages.build', $key) }}" class="site-link">Back to the builder</a>
    </p>
</div>
