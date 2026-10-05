<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The history entry (exact image) of a broadcast or an alert; emptied when that entry is purged.
        Schema::table('display_events', function (Blueprint $table) {
            $table->foreignId('display_history_id')->nullable()->constrained('display_histories')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('display_events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('display_history_id');
        });
    }
};
