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
            $table->foreignId('content_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('duration_seconds');
            $table->unsignedSmallInteger('refresh_interval_seconds');
            $table->timestamp('expires_at');
            $table->timestamp('last_refreshed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('display_streams');
    }
};
