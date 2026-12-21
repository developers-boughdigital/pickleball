<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A square picture (a photo or logo) for each venue and club, like coaches already have.
 * A path in the public folder, or the full address of a file on S3 (App\Support\Media\MediaStorage).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['venues', 'clubs'] as $table) {
            if (! Schema::hasColumn($table, 'photo')) {
                Schema::table($table, fn (Blueprint $table) => $table->string('photo', 500)->nullable());
            }
        }
    }

    public function down(): void
    {
        foreach (['venues', 'clubs'] as $table) {
            if (Schema::hasColumn($table, 'photo')) {
                Schema::table($table, fn (Blueprint $table) => $table->dropColumn('photo'));
            }
        }
    }
};
