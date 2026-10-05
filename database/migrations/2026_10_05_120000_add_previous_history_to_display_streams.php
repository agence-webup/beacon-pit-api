<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A replay covered by a temporary display, so the panel can go back to it.
        Schema::table('display_streams', function (Blueprint $table) {
            $table->foreignId('previous_history_id')->nullable()->after('previous_content_id')
                ->constrained('display_histories')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('display_streams', function (Blueprint $table) {
            $table->dropConstrainedForeignId('previous_history_id');
        });
    }
};
