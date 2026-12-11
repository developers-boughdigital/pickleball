<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\Video;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Videos: the YouTube videos and tournament replays in the Video hub (/learn/videos). */
class VideoController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:videos.view', only: ['index']),
            new Middleware('permission:videos.update', only: ['create', 'store', 'edit', 'update']),
            new Middleware('permission:videos.delete', only: ['destroy']),
        ];
    }

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q'));
        $status = array_key_exists((string) $request->query('status'), Video::STATUSES) ? $request->query('status') : null;

        return view('admin.videos.index', [
            'videos' => Video::with('category')
                ->when($search !== '', fn ($query) => $query->whereRaw('lower(title) like ?', ['%'.mb_strtolower($search).'%']))
                ->when($status, fn ($query) => $query->where('status', $status))
                ->orderByDesc('featured')->latest('updated_at')
                ->paginate(25)->withQueryString(),
            'search' => $search,
            'status' => $status,
            'counts' => ['all' => Video::count(), ...collect(Video::STATUSES)->map(fn ($label, $key) => Video::where('status', $key)->count())->all()],
        ]);
    }

    public function create(): View
    {
        return view('admin.videos.form', $this->formData(new Video(['status' => 'draft', 'kind' => 'video'])));
    }

    public function store(Request $request): RedirectResponse
    {
        $video = new Video(['created_by' => $request->user()->id]);
        $this->fill($request, $video);
        $video->save();

        ActivityLog::record('video.created', "Added video {$video->title}", $video, $video->title);

        return redirect()->route('admin.videos.edit', $video)->with('status', $video->status === 'published' ? 'Video added and published.' : 'Video saved as a draft.');
    }

    public function edit(Video $video): View
    {
        return view('admin.videos.form', $this->formData($video));
    }

    public function update(Request $request, Video $video): RedirectResponse
    {
        $this->fill($request, $video);
        $dirty = $video->isDirty();
        $changes = ActivityLog::diff($video, ['title', 'slug', 'youtube_id', 'status', 'featured']);
        $video->save();

        if ($dirty) {
            ActivityLog::record('video.updated', "Updated video {$video->title}", $video, $video->title, $changes ?: null);
        }

        return redirect()->route('admin.videos.edit', $video)->with('status', $dirty ? 'Video saved.' : 'Nothing to change.');
    }

    public function destroy(Video $video): RedirectResponse
    {
        $video->delete();
        ActivityLog::record('video.deleted', "Deleted video {$video->title}", subjectLabel: $video->title);

        return redirect()->route('admin.videos')->with('status', "Deleted {$video->title}.");
    }

    private function formData(Video $video): array
    {
        return [
            'video' => $video,
            // Sub-topics read "Parent › Child", so the list sorts by parent.
            'categories' => ArticleCategory::with('parent')->get()
                ->mapWithKeys(fn (ArticleCategory $category) => [$category->id => ($category->parent ? $category->parent->name.' › ' : '').$category->name.($category->isOn() ? '' : ' (hidden)')])
                ->sort()->all(),
            'articles' => Article::live()->orderBy('title')->pluck('title', 'id')->all(),
        ];
    }

    private function fill(Request $request, Video $video): void
    {
        $data = $request->validate([
            'youtube' => ['required', 'string', 'max:255'],
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:140', 'alpha_dash:ascii', Rule::unique('videos', 'slug')->ignore($video->id)],
            'kind' => ['required', Rule::in(array_keys(Video::KINDS))],
            'article_category_id' => ['nullable', 'exists:article_categories,id'],
            'level' => ['nullable', Rule::in(array_keys(Article::LEVELS))],
            'presenter' => ['nullable', 'string', 'max:255'],
            'summary' => ['nullable', 'string', 'max:3000'],
            'chapters' => ['nullable', 'string', 'max:5000'],
            'transcript' => ['nullable', 'string', 'max:100000'],
            'article_id' => ['nullable', 'exists:articles,id'],
            'featured' => ['boolean'],
            'status' => ['required', Rule::in(array_keys(Video::STATUSES))],
        ]);

        $id = Video::youtubeId($data['youtube']);
        if (! $id) {
            throw ValidationException::withMessages(['youtube' => 'That doesn’t look like a YouTube link. Paste the address from the video’s Share button.']);
        }
        if ($data['status'] !== ($video->status ?? 'draft') && ! $request->user()->can('videos.publish')) {
            abort(403, 'You can’t publish or unpublish videos.');
        }

        $video->fill([
            ...collect($data)->except(['youtube', 'slug', 'chapters'])->all(),
            'youtube_id' => $id,
            'chapters' => Video::parseChapters($data['chapters'] ?? null) ?: null,
            'featured' => $request->boolean('featured'),
            'updated_by' => $request->user()->id,
        ]);
        if (! empty($data['slug'])) {
            $video->slug = strtolower($data['slug']);
        }
        if ($video->status === 'published' && ! $video->published_at) {
            $video->published_at = now();
        }
    }
}
