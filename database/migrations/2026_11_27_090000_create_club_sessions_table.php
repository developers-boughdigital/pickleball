<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Weekly repeating sessions; the venue page builds the next two weeks from them.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('club_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('club_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('venue_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday'); // ISO: 1 is Monday, 7 is Sunday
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
