<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A club's regular weekly sessions, each at one of its venues: "Mondays 10am to 12pm,
 * social play, all levels, $13". The venue page builds the next two weeks from them
 * (Narrandjeri design, TDC007 / TDC009 / TDC018).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('club_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('club_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('venue_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday'); // 1 Monday … 7 Sunday (ISO)
            $table->time('starts_at');
            $table->time('ends_at');
            $table->string('name')->nullable(); // "Social play", "Come and try"
            $table->string('setting')->nullable(); // indoor or outdoor courts, when the venue has both
            $table->json('levels')->nullable(); // Club::LEVELS keys; empty means all levels
            $table->decimal('dupr_min', 3, 2)->nullable();
            $table->decimal('dupr_max', 3, 2)->nullable();
            $table->unsignedInteger('casual_cents')->nullable();
            $table->unsignedInteger('member_cents')->nullable();
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->string('booking_url')->nullable(); // else the club's booking link
            $table->string('notes', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['venue_id', 'weekday']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('club_sessions');
    }
};
