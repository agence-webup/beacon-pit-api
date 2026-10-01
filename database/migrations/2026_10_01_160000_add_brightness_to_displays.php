<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('displays', function (Blueprint $table) {
            // Percentages. 0 switches the panel off.
            $table->unsignedTinyInteger('brightness')->default(100)->after('height');
            $table->boolean('night_mode_enabled')->default(false)->after('brightness');
            // Local times (display timezone) as HH:MM. The window may cross midnight.
            $table->string('night_starts_at', 5)->nullable()->after('night_mode_enabled');
            $table->string('night_ends_at', 5)->nullable()->after('night_starts_at');
            $table->unsignedTinyInteger('night_brightness')->default(0)->after('night_ends_at');
            // The brightness last queued for the panel, null while none was ever sent (the node starts at 100).
            $table->unsignedTinyInteger('applied_brightness')->nullable()->after('night_brightness');
        });
    }

    public function down(): void
    {
        Schema::table('displays', function (Blueprint $table) {
            $table->dropColumn([
                'brightness',
                'night_mode_enabled',
                'night_starts_at',
                'night_ends_at',
                'night_brightness',
                'applied_brightness',
            ]);
        });
    }
};
