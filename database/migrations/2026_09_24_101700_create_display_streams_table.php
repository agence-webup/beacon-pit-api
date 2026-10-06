<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('display_streams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('display_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('source')->default('manual');
            $table->foreignId('content_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('display_history_id')->nullable()->constrained('display_histories')->nullOnDelete();
            $table->foreignId('playlist_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('playlist_item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('display_playlist_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('item_ends_at')->nullable();
            $table->foreignId('previous_content_id')->nullable()->constrained('contents')->nullOnDelete();
            $table->foreignId('previous_history_id')->nullable()->constrained('display_histories')->nullOnDelete();
            $table->foreignId('previous_playlist_id')->nullable()->constrained('playlists')->nullOnDelete();
            $table->timestamp('previous_expires_at')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->unsignedSmallInteger('refresh_interval_seconds')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('last_refreshed_at')->nullable();
            $table->boolean('needs_refresh')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('display_streams');
    }
};
