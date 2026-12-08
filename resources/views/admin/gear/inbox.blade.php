@php
    use App\Models\Club;
    use App\Models\PaddleReview;

    $canPublish = auth()->user()->can('gear.publish');
    $canDelete = auth()->user()->can('gear.delete');
@endphp

<x-admin.layout title="Questions and reviews" :breadcrumb="['Gear', 'Questions and reviews']">
    <x-admin.page-header title="Questions and reviews" subtitle="Sent by signed-in players from the paddle pages. Nothing shows on the site until you answer or approve it." />

    <nav class="mt-4 flex gap-2" aria-label="Show">
        @foreach (['waiting' => 'Waiting', 'all' => 'Everything'] as $key => $label)
            <a href="{{ route('admin.gear.inbox', $key === 'all' ? ['show' => 'all'] : []) }}" @class(['btn-outline', 'border-court bg-court-soft' => $show === $key])>{{ $label }}</a>
        @endforeach
    </nav>

    <div class="mt-3 grid gap-3 xl:grid-cols-2">
        <section class="card min-w-0 overflow-hidden">
            <h2 class="px-4 pt-4 font-display text-lg font-bold">Questions <span class="text-sm font-normal text-muted">· {{ $questions->count() }}</span></h2>
            <ul class="mt-2 divide-y divide-line border-t border-line">
                @forelse ($questions as $question)
                    @php($bag = $errors->getBag("question{$question->id}"))
                    <li class="p-4">
                        <p class="text-sm text-muted">
                            <a href="{{ $question->paddle->url() }}#questions" target="_blank" class="font-bold text-navy hover:underline">{{ $question->paddle->fullName() }}</a>
                            · {{ $question->user?->name ?? 'Deleted user' }} · {{ $question->created_at->format('j M Y') }}
                            @if ($question->published) <span class="badge-success">Shown</span> @endif
                        </p>
                        @if ($canPublish)
                            <form method="POST" action="{{ route('admin.gear.questions.answer', $question) }}" class="mt-2 space-y-2">
                                @csrf @method('PUT')
                                <input name="question" value="{{ $bag->any() ? old('question') : $question->question }}" required maxlength="500" class="field w-full font-bold" aria-label="Question">
                                <textarea name="answer" rows="3" maxlength="3000" class="field h-auto w-full py-2" placeholder="Our answer" aria-label="Answer">{{ $bag->any() ? old('answer') : $question->answer }}</textarea>
                                @if ($bag->any()) <p class="text-xs font-bold text-[#b42318]">{{ $bag->first() }}</p> @endif
                                <div class="flex flex-wrap items-center gap-2">
                                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="published" value="1" @checked($question->published) class="accent-brand-500"> Show on the paddle page</label>
                                    <button class="btn-gold ml-auto">Save</button>
                                    @if ($canDelete)
                                        <button form="delete-question-{{ $question->id }}" class="btn-quiet text-[#b42318]">Delete</button>
                                    @endif
                                </div>
                            </form>
                        @else
                            <p class="mt-1 font-bold">{{ $question->question }}</p>
                            @if ($question->answer) <p class="text-muted">{{ $question->answer }}</p> @endif
                        @endif
                        @if ($canDelete)
                            <form id="delete-question-{{ $question->id }}" method="POST" action="{{ route('admin.gear.questions.destroy', $question) }}" @submit="confirm('Delete this question?') || $event.preventDefault()" class="hidden">
                                @csrf @method('DELETE')
                            </form>
                        @endif
                    </li>
                @empty
                    <li class="p-4 text-muted">{{ $show === 'waiting' ? 'No questions waiting.' : 'No questions yet.' }}</li>
                @endforelse
            </ul>
        </section>

        <section class="card min-w-0 overflow-hidden">
            <h2 class="px-4 pt-4 font-display text-lg font-bold">Player reviews <span class="text-sm font-normal text-muted">· {{ $reviews->count() }}</span></h2>
            <ul class="mt-2 divide-y divide-line border-t border-line">
                @forelse ($reviews as $review)
                    <li class="p-4">
                        <p class="text-sm text-muted">
                            <a href="{{ $review->paddle->url() }}#reviews" target="_blank" class="font-bold text-navy hover:underline">{{ $review->paddle->fullName() }}</a>
                            · {{ $review->user?->name ?? 'Deleted user' }} · {{ $review->created_at->format('j M Y') }}
                            @if ($review->published) <span class="badge-success">Shown</span> @endif
                        </p>
                        <p class="mt-1"><span class="text-[#e0a800]">{{ str_repeat('★', $review->rating) }}</span><span class="text-line">{{ str_repeat('★', 5 - $review->rating) }}</span>
                            <span class="text-sm text-muted">{{ Club::LEVELS[$review->level] ?? $review->level }} · {{ PaddleReview::USED_FOR[$review->used_for] ?? '' }} · {{ $review->state }}</span></p>
                        <p class="mt-1 whitespace-pre-line">{{ $review->body }}</p>
                        <div class="mt-2 flex flex-wrap gap-2">
                            @if ($canPublish)
                                <form method="POST" action="{{ route('admin.gear.reviews.update', $review) }}">
                                    @csrf @method('PUT')
                                    <input type="hidden" name="published" value="{{ $review->published ? 0 : 1 }}">
                                    <button class="{{ $review->published ? 'btn-outline' : 'btn-gold' }}">{{ $review->published ? 'Hide' : 'Approve' }}</button>
                                </form>
                            @endif
                            @if ($canDelete)
                                <form method="POST" action="{{ route('admin.gear.reviews.destroy', $review) }}" @submit="confirm('Delete this review?') || $event.preventDefault()">
                                    @csrf @method('DELETE')
                                    <button class="btn-quiet text-[#b42318]">Delete</button>
                                </form>
                            @endif
                        </div>
                    </li>
                @empty
                    <li class="p-4 text-muted">{{ $show === 'waiting' ? 'No reviews waiting.' : 'No reviews yet.' }}</li>
                @endforelse
            </ul>
        </section>
    </div>
</x-admin.layout>
