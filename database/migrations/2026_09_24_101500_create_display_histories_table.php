<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('display_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('display_id')->constrained()->cascadeOnDelete();
            $table->foreignId('snapshot_id')->constrained('display_snapshots')->restrictOnDelete();
            $table->foreignId('content_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('playlist_id')->nullable()->constrained()->nullOnDelete();
            $table->string('content_name')->nullable();
            $table->string('playlist_name')->nullable();
            $table->string('source');
            $table->string('mode');
            $table->json('blink')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['display_id', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('display_histories');
    }
};
