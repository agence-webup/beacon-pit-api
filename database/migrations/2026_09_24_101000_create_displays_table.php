<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('displays', function (Blueprint $table) {
            $table->id();
            // Displays are shared by every user: this only remembers who created one.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('identifier')->unique();
            $table->string('token_hash')->nullable();
            $table->string('token_prefix', 12)->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->unsignedSmallInteger('width')->default(64);
            $table->unsignedSmallInteger('height')->default(32);
            $table->unsignedTinyInteger('brightness')->default(100);
            $table->boolean('night_mode_enabled')->default(false);
            $table->string('night_starts_at', 5)->nullable();
            $table->string('night_ends_at', 5)->nullable();
            $table->unsignedTinyInteger('night_brightness')->default(0);
            $table->unsignedTinyInteger('applied_brightness')->nullable();
            // A display can have its own default transition; null means "use the system one".
            $table->string('transition_type', 10)->nullable();
            $table->string('transition_direction', 10)->nullable();
            $table->unsignedSmallInteger('transition_duration_ms')->nullable();
            $table->foreignId('alert_id')->nullable()->constrained()->nullOnDelete();
            $table->string('alert_signature')->nullable();
            $table->boolean('enabled')->default(true);
            $table->timestamp('last_seen_at')->nullable();
            $table->string('client_version', 32)->nullable();
            $table->json('client_status')->nullable();
            $table->timestamp('client_status_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('displays');
    }
};
