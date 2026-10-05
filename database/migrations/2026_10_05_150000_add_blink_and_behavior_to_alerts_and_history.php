<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // How a sender wants its alert to look: null leaves it to the level (critical blinks).
        Schema::table('alerts', function (Blueprint $table) {
            $table->string('behavior', 10)->nullable()->after('level');
        });

        // The blinking of a stored display, so a replayed alert blinks like the original.
        Schema::table('display_histories', function (Blueprint $table) {
            $table->json('blink')->nullable()->after('mode');
        });
    }

    public function down(): void
    {
        Schema::table('alerts', function (Blueprint $table) {
            $table->dropColumn('behavior');
        });

        Schema::table('display_histories', function (Blueprint $table) {
            $table->dropColumn('blink');
        });
    }
};
