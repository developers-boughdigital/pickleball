<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// The gear pages were set up with placeholder shop links (example.com) and brands marked
// "(test data)". Every "Buy" link now goes to a real Australian shop's paddle range, and the
// placeholder labels go. The paddles and prices themselves stay as they are.
return new class extends Migration
{
    /** Shop => its website (where its "Buy" links go). Pickleball Superstore had no Australian site. */
    private const SHOPS = [
        'JOOLA Australia' => 'https://joola.com.au/collections/pickleball-paddles',
        'Six Zero' => 'https://sixzeropickleball.com',
        'MyPickleball' => 'https://mypickleball.com.au',
        'TennisGear' => 'https://tennisgear.com.au/collections/pickleball-paddles',
        'Tennis Warehouse' => 'https://tenniswarehouse.com.au/racquets/pickleball-paddles.html',
    ];

    public function up(): void
    {
        $superstore = DB::table('paddle_shops')->where('name', 'Pickleball Superstore')->first();
        if ($superstore && ! DB::table('paddle_shops')->where('name', 'Tennis Warehouse')->exists()) {
            DB::table('paddle_shops')->where('id', $superstore->id)->update([
                'name' => 'Tennis Warehouse',
                'slug' => DB::table('paddle_shops')->where('slug', 'tennis-warehouse')->exists() ? $superstore->slug : 'tennis-warehouse',
                'location' => null,
            ]);
        }

        foreach (self::SHOPS as $name => $website) {
            DB::table('paddle_shops')->where('name', $name)->where(fn ($query) => $query->whereNull('website')->orWhere('website', 'like', '%example.com%'))
                ->update(['website' => $website]);
        }

        // Each placeholder link goes to its shop's website instead.
        DB::table('paddle_prices')->where('url', 'like', '%example.com%')->orderBy('id')->get(['id', 'shop_id'])
            ->each(function ($price) {
                $website = DB::table('paddle_shops')->where('id', $price->shop_id)->value('website');
                if ($website && ! str_contains($website, 'example.com')) {
                    DB::table('paddle_prices')->where('id', $price->id)->update(['url' => $website]);
                }
            });

        DB::table('paddle_brands')->where('website', 'https://example.com/joola')->update(['website' => 'https://joola.com.au']);
        DB::table('paddle_brands')->where('website', 'https://example.com/six-zero')->update(['website' => 'https://sixzeropickleball.com']);
        DB::table('paddle_brands')->where('website', 'like', '%example.com%')->update(['website' => null]);
        DB::table('paddle_brands')->where('origin', 'like', '%(test data)%')
            ->update(['origin' => DB::raw("trim(replace(origin, '(test data)', ''))")]);
    }

    public function down(): void
    {
        // Placeholder links aren't worth putting back.
    }
};
