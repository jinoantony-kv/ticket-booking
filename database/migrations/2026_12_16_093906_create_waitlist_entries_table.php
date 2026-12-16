<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('waitlist_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('status');
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();

            $table->index(['event_id', 'status']);
        });

        // A user can only be waiting once per event; after being notified they may join again.
        DB::statement("CREATE UNIQUE INDEX waitlist_entries_one_waiting_per_user_event ON waitlist_entries (user_id, event_id) WHERE status = 'waiting'");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('waitlist_entries');
    }
};
