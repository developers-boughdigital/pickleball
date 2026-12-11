<?php

use App\Models\MenuItem;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

// "For clubs" now has its own page. Links that jumped to the home page section go there instead,
// and the footer's "Claim your page" becomes "For clubs", just before "For coaches".
// Menus are edited in the admin, so only links still pointing at the old address are touched.
return new class extends Migration
{
    private const OLD = '/#for-clubs';

    private const NEW = '/for-clubs';

    public function up(): void
    {
        if (! Schema::hasTable('menu_items')) {
            return;
        }

        $claim = MenuItem::where('menu', 'footer')->where('url', self::OLD)->where('label', 'Claim your page')->first();
        if ($claim) {
            $claim->update(['label' => 'For clubs']);

            $coaches = MenuItem::where('parent_id', $claim->parent_id)->where('url', '/for-coaches')->first();
            if ($coaches && $coaches->position < $claim->position) {
                [$coaches->position, $claim->position] = [$claim->position, $coaches->position];
                $coaches->save();
                $claim->save();
            }
        }

        MenuItem::where('url', self::OLD)->update(['url' => self::NEW]);
        Cache::forget('menus'); // a bulk update skips the model's own cache clearing
    }

    public function down(): void
    {
        if (! Schema::hasTable('menu_items')) {
            return;
        }

        MenuItem::where('menu', 'footer')->where('url', self::NEW)->where('label', 'For clubs')->update(['label' => 'Claim your page']);
        MenuItem::where('url', self::NEW)->update(['url' => self::OLD]);
        Cache::forget('menus');
    }
};
