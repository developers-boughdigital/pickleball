<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The gear section: paddles with their specs and scores, the brands that make them, the shops
 * that sell them in Australia and today's price at each, "best paddles" guides, and the
 * questions and reviews players send in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('paddle_brands', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('origin')->nullable(); // "Australian brand, Sunshine Coast"
            $table->boolean('is_australian')->default(false);
            $table->string('website')->nullable();
            $table->timestamps();
        });

        Schema::create('paddle_shops', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            // Set when the shop is a brand's own store; its links are shown first on a tie.
            $table->foreignId('brand_id')->nullable()->constrained('paddle_brands')->nullOnDelete();
            $table->string('location')->nullable(); // "QLD", "Sunshine Coast"
            $table->string('website')->nullable();
            $table->string('promo_code', 40)->nullable();
            $table->string('promo_text', 120)->nullable(); // "10% off"
            $table->timestamps();
        });

        Schema::create('paddles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained('paddle_brands')->restrictOnDelete();
            $table->string('name'); // without the brand: "Quartz"
            $table->string('slug')->unique();
            $table->string('status', 20)->default('draft');
            $table->string('summary')->nullable(); // one line: "Quickest hands, most forgiving, lowest price"
            $table->text('intro')->nullable();
            $table->json('levels')->nullable(); // Club::LEVELS keys
            $table->string('shape', 20)->nullable();
            $table->unsignedSmallInteger('weight_g')->nullable();
            $table->unsignedTinyInteger('weight_tolerance_g')->nullable();
            $table->decimal('core_mm', 4, 1)->nullable();
            $table->string('core_type', 20)->nullable();
            $table->string('core_detail')->nullable(); // "polypropylene honeycomb"
            $table->string('face', 20)->nullable();
            $table->string('face_detail')->nullable(); // "Raw T300 textured carbon"
            $table->decimal('length_in', 4, 2)->nullable();
            $table->decimal('width_in', 4, 2)->nullable();
            $table->decimal('handle_in', 4, 2)->nullable();
            $table->decimal('grip_in', 5, 3)->nullable();
            $table->unsignedSmallInteger('swing_weight')->nullable();
            $table->decimal('twist_weight', 4, 1)->nullable();
            $table->string('approvals')->nullable(); // "USAP, UPA-A"
            $table->boolean('usap_approved')->default(false);
            $table->boolean('cover_included')->nullable();
            $table->boolean('elbow_friendly')->default(false);
            $table->string('colours', 500)->nullable();
            $table->unsignedInteger('rrp_cents')->nullable();
            // Out of 10, in halves.
            foreach (['power', 'control', 'spin', 'hand_speed', 'forgiveness'] as $score) {
                $table->decimal("score_{$score}", 3, 1)->nullable();
            }
            $table->json('pros')->nullable();
            $table->json('cons')->nullable();
            $table->json('good_for')->nullable();
            $table->json('look_elsewhere')->nullable();
            $table->longText('review')->nullable();
            $table->text('who_uses')->nullable();
            $table->json('faqs')->nullable();
            $table->string('image')->nullable();
            $table->json('gallery')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'brand_id']);
        });

        Schema::create('paddle_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('paddle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shop_id')->constrained('paddle_shops')->cascadeOnDelete();
            $table->unsignedInteger('price_cents');
            $table->string('url', 500);
            $table->boolean('in_stock')->default(true);
            $table->boolean('on_sale')->default(false);
            $table->date('checked_at')->nullable();
            $table->timestamps();

            $table->unique(['paddle_id', 'shop_id']);
        });

        Schema::create('paddle_guides', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('short_title', 80); // for breadcrumbs: "Beginners on a budget"
            $table->string('slug')->unique();
            $table->string('status', 20)->default('draft');
            $table->string('standfirst', 500)->nullable();
            $table->text('intro')->nullable();
            $table->text('method')->nullable(); // empty: the shared "How we picked" text
            $table->string('closing_title')->nullable();
            $table->text('closing')->nullable();
            $table->json('faqs')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        Schema::create('paddle_guide_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('paddle_guide_id')->constrained()->cascadeOnDelete();
            $table->foreignId('paddle_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('label', 120); // "best overall"
            $table->text('writeup')->nullable();
            $table->timestamps();
        });

        Schema::create('paddle_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('paddle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('question', 500);
            $table->text('answer')->nullable();
            $table->boolean('published')->default(false);
            $table->timestamps();
        });

        Schema::create('paddle_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('paddle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('level', 20);
            $table->string('used_for', 20);
            $table->string('state', 3);
            $table->unsignedTinyInteger('rating');
            $table->text('body');
            $table->boolean('published')->default(false);
            $table->timestamps();
        });

        // A site that's already set up gets the Gear permissions now (Platform admin straight away).
        // A new install gets them from the installer, like every other permission.
        if (Schema::hasTable('roles') && DB::table('roles')->exists()) {
            (new RolesAndPermissionsSeeder)->run();
        }
    }

    public function down(): void
    {
        foreach (['paddle_reviews', 'paddle_questions', 'paddle_guide_items', 'paddle_guides', 'paddle_prices', 'paddles', 'paddle_shops', 'paddle_brands'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
