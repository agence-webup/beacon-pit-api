<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('display_streams', function (Blueprint $table) {
            // A deleted content must not drop the stream: a playlist moves on to its next item.
            $table->dropForeign(['content_id']);
        });

        Schema::table('display_streams', function (Blueprint $table) {
            $table->unsignedBigInteger('content_id')->nullable()->change();
            $table->foreign('content_id')->references('id')->on('contents')->nullOnDelete();

            $table->foreignId('playlist_id')->nullable()->after('content_id')
                ->constrained('playlists')->nullOnDelete();
            $table->foreignId('playlist_item_id')->nullable()->after('playlist_id')
                ->constrained('playlist_items')->nullOnDelete();
            $table->timestamp('item_ends_at')->nullable()->after('playlist_item_id');
            $table->foreignId('previous_playlist_id')->nullable()->after('previous_content_id')
                ->constrained('playlists')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('display_streams', function (Blueprint $table) {
            $table->dropConstrainedForeignId('previous_playlist_id');
            $table->dropColumn('item_ends_at');
            $table->dropConstrainedForeignId('playlist_item_id');
            $table->dropConstrainedForeignId('playlist_id');
        });
    }
};
