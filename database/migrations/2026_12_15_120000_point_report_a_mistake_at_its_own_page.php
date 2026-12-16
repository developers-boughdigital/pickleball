<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Report a mistake" in the footer went to the folded form at the foot of /play, which read like a
 * broken link. It now has its own page, /report.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->point('/play#tell-us', '/report');
    }

    public function down(): void
    {
        $this->point('/report', '/play#tell-us');
    }

    private function point(string $from, string $to): void
    {
        if (! Schema::hasTable('menu_items')) {
            return;
        }

        DB::table('menu_items')->whereIn('url', [$from, ltrim($from, '/')])->update(['url' => $to]);
        Cache::forget('menus');
    }
};
