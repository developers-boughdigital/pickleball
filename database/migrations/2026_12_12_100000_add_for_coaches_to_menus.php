<?php

use App\Models\MenuItem;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

// "For coaches" beside "For clubs" in the header, and under "Clubs and coaches" in the footer.
// Menus are edited in the admin, so only add the link where it isn't already, and leave the rest as it is.
return new class extends Migration
{
    private const URL = '/for-coaches';

    public function up(): void
    {
        if (! Schema::hasTable('menu_items')) {
            return;
        }

        if (! MenuItem::where('menu', 'header_link')->where('url', self::URL)->exists()) {
            MenuItem::create([
                'menu' => 'header_link', 'label' => 'For coaches', 'url' => self::URL,
                'position' => (int) MenuItem::where('menu', 'header_link')->whereNull('parent_id')->max('position') + 1,
            ]);
        }

        $column = MenuItem::where('menu', 'footer')->whereNull('parent_id')->where('label', 'Clubs and coaches')->first();
        if ($column && ! MenuItem::where('menu', 'footer')->where('url', self::URL)->exists()) {
            // Straight after "Coaches", moving the links below it down one.
            $after = MenuItem::where('parent_id', $column->id)->where('url', '/explore/coaches')->value('position');
            $position = $after === null ? (int) MenuItem::where('parent_id', $column->id)->max('position') + 1 : $after + 1;
            MenuItem::where('parent_id', $column->id)->where('position', '>=', $position)->increment('position');
            MenuItem::create(['menu' => 'footer', 'parent_id' => $column->id, 'label' => 'For coaches', 'url' => self::URL, 'position' => $position]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('menu_items')) {
            MenuItem::where('url', self::URL)->get()->each->delete();
        }
    }
};
