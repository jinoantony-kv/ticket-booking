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
        Schema::table('events', function (Blueprint $table) {
            $table->unsignedInteger('available_seats')->default(0)->after('capacity');
        });

        DB::table('events')->update(['available_seats' => DB::raw('capacity')]);

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE events ADD CONSTRAINT events_available_seats_check CHECK (available_seats >= 0 AND available_seats <= capacity)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE events DROP CONSTRAINT IF EXISTS events_available_seats_check');
        }

        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('available_seats');
        });
    }
};
