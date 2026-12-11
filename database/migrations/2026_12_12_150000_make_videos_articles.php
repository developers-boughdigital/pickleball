<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

/**
 * A video is now an article whose type is "video", so it gets everything an article has: the
 * studio editor, the AI, categories, tags, SEO, scheduling, revisions and the same permissions.
 * The video itself comes from YouTube, from a link (a video file or Vimeo), or is uploaded here.
 *
 * Videos already added through the old Videos screen move across, then that table goes,
 * along with its videos.* permissions (articles.* covers them now).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->string('type', 10)->default('text')->index();
            $table->string('video_source', 10)->nullable();
            $table->string('video_url', 500)->nullable();
            $table->string('video_path')->nullable();
            $table->string('video_presenter')->nullable();
            $table->json('video_chapters')->nullable();
            $table->longText('video_transcript')->nullable();
            $table->boolean('video_replay')->default(false);
            $table->boolean('video_featured')->default(false);
            // "Read the full guide" under a video.
            $table->foreignId('guide_id')->nullable()->constrained('articles')->nullOnDelete();
        });

        if (Schema::hasTable('videos')) {
            $taken = DB::table('articles')->pluck('slug')->flip();

            foreach (DB::table('videos')->orderBy('id')->get() as $video) {
                $slug = $video->slug;
                for ($i = 2; isset($taken[$slug]); $i++) {
                    $slug = "{$video->slug}-video".($i > 2 ? '-'.($i - 1) : '');
                }
                $taken[$slug] = true;

                $summary = trim((string) $video->summary);
                DB::table('articles')->insert([
                    'type' => 'video',
                    'title' => $video->title,
                    'slug' => $slug,
                    'excerpt' => $summary !== '' ? Str::limit($summary, 497) : null,
                    'body' => collect(preg_split('/\R{2,}/', $summary))->filter()->map(fn ($paragraph) => '<p>'.e($paragraph).'</p>')->implode("\n") ?: null,
                    'status' => $video->status === 'published' ? 'published' : 'draft',
                    'published_at' => $video->status === 'published' ? $video->published_at : null,
                    'author_id' => $video->created_by,
                    'article_category_id' => $video->article_category_id,
                    'level' => $video->level,
                    'video_source' => 'youtube',
                    'video_url' => 'https://www.youtube.com/watch?v='.$video->youtube_id,
                    'video_presenter' => $video->presenter,
                    'video_chapters' => $video->chapters,
                    'video_transcript' => $video->transcript,
                    'video_replay' => $video->kind === 'replay',
                    'video_featured' => (bool) $video->featured,
                    'guide_id' => $video->article_id,
                    'created_at' => $video->created_at,
                    'updated_at' => $video->updated_at,
                ]);
            }

            Schema::drop('videos');
        }

        if (Schema::hasTable('permissions')) {
            DB::table('permissions')->where('name', 'like', 'videos.%')->delete();
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    /** Back to a separate (empty) videos table; video articles go with the columns. */
    public function down(): void
    {
        DB::table('articles')->where('type', 'video')->delete();

        Schema::table('articles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('guide_id');
            $table->dropIndex(['type']);
            $table->dropColumn(['type', 'video_source', 'video_url', 'video_path', 'video_presenter', 'video_chapters', 'video_transcript', 'video_replay', 'video_featured']);
        });

        Schema::create('videos', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('youtube_id', 20);
            $table->string('kind', 20)->default('video');
            $table->foreignId('article_category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('level', 20)->nullable();
            $table->string('presenter')->nullable();
            $table->text('summary')->nullable();
            $table->json('chapters')->nullable();
            $table->longText('transcript')->nullable();
            $table->foreignId('article_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('featured')->default(false);
            $table->string('status', 20)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'published_at']);
        });
    }
};
