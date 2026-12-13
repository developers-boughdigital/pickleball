<?php

use App\Models\MenuItem;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

// "FAQs" under "Learn and gear" in the footer, straight after "Videos", as in the design.
// Menus are edited in the admin, so only add it where it isn't already.
return new class extends Migration
{
    private const URL = '/learn/faqs';

    public function up(): void
    {
        if (! Schema::hasTable('menu_items') || MenuItem::where('menu', 'footer')->where('url', self::URL)->exists()) {
            return;
        }

        $column = MenuItem::where('menu', 'footer')->whereNull('parent_id')->where('label', 'Learn and gear')->first();
        if (! $column) {
            return;
        }
        $after = MenuItem::where('parent_id', $column->id)->where('url', '/learn/videos')->value('position');
        $position = $after === null ? (int) MenuItem::where('parent_id', $column->id)->max('position') + 1 : $after + 1;
        MenuItem::where('parent_id', $column->id)->where('position', '>=', $position)->increment('position');
        MenuItem::create(['menu' => 'footer', 'parent_id' => $column->id, 'label' => 'FAQs', 'url' => self::URL, 'position' => $position]);
    }

    public function down(): void
    {
        if (Schema::hasTable('menu_items')) {
            MenuItem::where('menu', 'footer')->where('url', self::URL)->get()->each->delete();
        }
    }
};
