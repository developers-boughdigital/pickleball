<?php

use App\Models\MenuItem;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Text edited in Content > Pages. A missing row means the page shows its built-in wording.
        Schema::create('page_texts', function (Blueprint $table) {
            $table->id();
            $table->string('page', 40);
            $table->string('key', 60);
            $table->text('value');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['page', 'key']);
        });

        Schema::create('menu_items', function (Blueprint $table) {
            $table->id();
            $table->string('menu', 30)->index(); // main, header_link, footer
            $table->foreignId('parent_id')->nullable()->constrained('menu_items')->cascadeOnDelete();
            $table->string('label', 60);
            $table->string('url', 500)->nullable(); // empty for a footer column heading
            $table->string('active_on', 255)->nullable(); // more addresses that highlight it, comma separated
            $table->boolean('new_tab')->default(false);
            $table->boolean('visible')->default(true);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('faqs', function (Blueprint $table) {
            $table->id();
            $table->string('question', 255);
            $table->text('answer');
            $table->json('pages'); // addresses, e.g. ["/", "play/*"]
            $table->boolean('published')->default(true);
            $table->unsignedInteger('position')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Start with the menus the site has today.
        foreach (array_keys(MenuItem::MENUS) as $menu) {
            MenuItem::restoreDefaults($menu);
        }

        // A site that's already set up gets the new permissions now (Platform admin straight away).
        // A new install gets them from the installer, like every other permission.
        if (Schema::hasTable('roles') && DB::table('roles')->exists()) {
            (new RolesAndPermissionsSeeder)->run();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('faqs');
        Schema::dropIfExists('menu_items');
        Schema::dropIfExists('page_texts');
    }
};
