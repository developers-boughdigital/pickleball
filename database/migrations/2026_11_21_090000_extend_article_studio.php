<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The article studio to the client's brief and designs (21 Nov): the article
 * fields the article page needs (key answer, FAQ, sources, level), the "In
 * review" step and the launch batch, extra categories, categories with
 * parents and their own page settings, and tags sorted into groups.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            // The 2 to 3 sentences shown in a box at the top, used for featured snippets.
            $table->text('key_answer')->nullable()->after('excerpt');
            // [{question, answer}] and [{title, url}].
            $table->json('faq')->nullable()->after('body');
            $table->json('sources')->nullable()->after('faq');
            $table->string('level', 20)->nullable()->after('article_category_id');
            $table->string('format', 40)->nullable()->after('level');
            // ED-001 to ED-516: the editorial calendar row this article was written from.
            $table->string('calendar_id', 12)->nullable()->unique()->after('format');
            $table->string('primary_keyword', 150)->nullable()->after('calendar_id');
            $table->text('secondary_keywords')->nullable()->after('primary_keyword');
            $table->string('featured_image_alt', 200)->nullable()->after('featured_image');
            // Scheduled to go live with the site, on a launch date not set yet.
            $table->boolean('launch_batch')->default(false)->after('published_at');
            // Shown as "Updated": set when a live article's words change.
            $table->dateTime('content_updated_at')->nullable()->after('launch_batch');
        });

        // A saved version keeps everything a reader sees, the new parts included.
        Schema::table('article_revisions', function (Blueprint $table) {
            $table->text('key_answer')->nullable()->after('excerpt');
            $table->json('faq')->nullable()->after('body');
            $table->json('sources')->nullable()->after('faq');
        });

        // The main category stays on articles.article_category_id; these are the others.
        Schema::create('article_category_links', function (Blueprint $table) {
            $table->foreignId('article_id')->constrained()->cascadeOnDelete();
            $table->foreignId('article_category_id')->constrained()->cascadeOnDelete();
            $table->primary(['article_id', 'article_category_id']);
        });

        Schema::table('article_categories', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->after('id')->constrained('article_categories')->nullOnDelete();
            $table->unsignedInteger('position')->default(0)->after('parent_id');
            $table->text('intro')->nullable()->after('description');
            $table->string('meta_title', 70)->nullable()->after('intro');
            $table->string('meta_description', 170)->nullable()->after('meta_title');
            $table->boolean('in_menu')->default(true)->after('meta_description');
        });

        Schema::table('article_tags', function (Blueprint $table) {
            // Pillar, topic, level, audience, location, paddle, venue, club, event.
            $table->string('group', 20)->default('topic')->after('parent_id')->index();
            // Within a group: country, state, city, council or suburb; brand or model.
            $table->string('type', 20)->nullable()->after('group');
            // A venue or club tag points at its listing, so tagged articles can show on that page.
            $table->nullableUuidMorphs('listing');
            $table->boolean('show_on_parents')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('article_tags', function (Blueprint $table) {
            $table->dropMorphs('listing');
            $table->dropIndex(['group']);
            $table->dropColumn(['group', 'type', 'show_on_parents']);
        });

        Schema::table('article_categories', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
            $table->dropColumn(['position', 'intro', 'meta_title', 'meta_description', 'in_menu']);
        });

        Schema::dropIfExists('article_category_links');

        Schema::table('article_revisions', function (Blueprint $table) {
            $table->dropColumn(['key_answer', 'faq', 'sources']);
        });

        Schema::table('articles', function (Blueprint $table) {
            $table->dropUnique(['calendar_id']);
            $table->dropColumn(['key_answer', 'faq', 'sources', 'level', 'format', 'calendar_id', 'primary_keyword',
                'secondary_keywords', 'featured_image_alt', 'launch_batch', 'content_updated_at']);
        });
    }
};
