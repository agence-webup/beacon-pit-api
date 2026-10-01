<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('display_streams', function (Blueprint $table) {
            // manual: sent from the admin or display:send. scheduled: started by a display-playlist assignment.
            $table->string('source')->default('manual')->after('display_id');
            $table->foreignId('display_playlist_id')->nullable()->after('playlist_item_id')
                ->constrained('display_playlists')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('display_streams', function (Blueprint $table) {
            $table->dropConstrainedForeignId('display_playlist_id');
            $table->dropColumn('source');
        });
    }
};
