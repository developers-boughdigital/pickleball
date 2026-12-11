<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// The Video hub under /learn/videos: YouTube videos and tournament replays, sorted by the same
// topics (article categories) and level bands as the guides, so the two hubs line up.
return new class extends Migration
{
    public function up(): void
    {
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
            // "Read the full guide" under the video.
            $table->foreignId('article_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('featured')->default(false);
            $table->string('status', 20)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'published_at']);
        });

        // A site that's already set up gets the Videos permissions now (Platform admin straight away).
        if (Schema::hasTable('roles') && DB::table('roles')->exists()) {
            (new RolesAndPermissionsSeeder)->run();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('videos');
        if (Schema::hasTable('permissions')) {
            DB::table('permissions')->where('name', 'like', 'videos.%')->delete();
        }
    }
};
