<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('authorized_senders', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('identifier')->unique();
            $table->string('type')->default('other');
            $table->string('token_hash', 64)->unique();
            $table->string('token_prefix', 12)->nullable();
            $table->timestamp('token_expires_at')->nullable();
            // During a rotation the replaced key keeps working for a short while, so the sender can switch over.
            $table->string('previous_token_hash', 64)->nullable();
            $table->timestamp('previous_token_expires_at')->nullable();
            $table->json('abilities');
            $table->json('allowed_ips')->nullable();
            $table->boolean('enabled')->default(true);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('authorized_senders');
    }
};
