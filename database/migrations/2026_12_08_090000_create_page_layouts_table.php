<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Layouts made in the page builder (Content > Pages > Build). A page without a published
        // layout shows its built-in design. Pages made from scratch have a path of their own.
        Schema::create('page_layouts', function (Blueprint $table) {
            $table->id();
            $table->string('key', 80)->unique(); // home, club, venue... or page-{slug} for new pages
            $table->string('path', 80)->nullable()->unique(); // new pages only, e.g. "about"
            $table->string('title', 160)->nullable();
            $table->string('description', 300)->nullable();

            // What the builder last saved. Visitors never see it until it's published.
            $table->longText('draft_project')->nullable(); // GrapesJS project data, to reopen the editor
            $table->longText('draft_html')->nullable();
            $table->longText('draft_css')->nullable();

            // What visitors see.
            $table->longText('html')->nullable();
            $table->longText('css')->nullable();
            $table->timestamp('published_at')->nullable();

            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('page_layouts');
    }
};
