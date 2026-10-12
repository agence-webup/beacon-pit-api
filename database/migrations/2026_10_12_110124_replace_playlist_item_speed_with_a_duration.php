<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A playlist item's transition is set in milliseconds, like a display's, instead of a speed (a rate) the
 * admin had to translate. Each item keeps the duration it had: 1000 ms divided by the speed, within 150–2000 ms.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('playlist_items', function (Blueprint $table) {
            $table->unsignedSmallInteger('transition_duration_ms')->nullable()->after('direction');
        });

        DB::table('playlist_items')->whereNotNull('speed')->orderBy('id')->each(function (object $item): void {
            DB::table('playlist_items')->where('id', $item->id)->update([
                'transition_duration_ms' => max(150, min(2000, intdiv(1000, max(1, (int) $item->speed)))),
            ]);
        });

        Schema::table('playlist_items', function (Blueprint $table) {
            $table->dropColumn('speed');
        });
    }

    public function down(): void
    {
        Schema::table('playlist_items', function (Blueprint $table) {
            $table->unsignedSmallInteger('speed')->nullable()->after('direction');
        });

        DB::table('playlist_items')->whereNotNull('transition_duration_ms')->orderBy('id')->each(function (object $item): void {
            DB::table('playlist_items')->where('id', $item->id)->update([
                'speed' => max(1, (int) round(1000 / max(1, (int) $item->transition_duration_ms))),
            ]);
        });

        Schema::table('playlist_items', function (Blueprint $table) {
            $table->dropColumn('transition_duration_ms');
        });
    }
};
