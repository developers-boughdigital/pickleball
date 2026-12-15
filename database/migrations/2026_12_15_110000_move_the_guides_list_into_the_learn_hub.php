<?php

use App\Support\Articles\Studio;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Learn hub now lives at the section address (/university), so the list of every guide moved
 * to /university/articles. Menu links and page text saved as "/university" meant that list.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->move('/'.Studio::section(), '/'.Studio::section().'/'.Studio::folder());
    }

    public function down(): void
    {
        $this->move('/'.Studio::section().'/'.Studio::folder(), '/'.Studio::section());
    }

    private function move(string $from, string $to): void
    {
        foreach (['menu_items' => 'url', 'page_texts' => 'value'] as $table => $column) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            DB::table($table)->where($column, $from)->update([$column => $to]);
            DB::table($table)->where($column, 'like', $from.'?%')->get(['id', $column])
                ->each(fn ($row) => DB::table($table)->where('id', $row->id)->update([$column => $to.substr($row->{$column}, strlen($from))]));
        }

        Cache::forget('menus');
        Cache::forget('page_texts');
    }
};
