<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('authorized_sender_id')->constrained()->cascadeOnDelete();
            $table->string('external_id')->nullable();
            $table->string('level');
            $table->string('behavior', 10)->nullable();
            $table->string('title');
            $table->text('detail')->nullable();
            $table->boolean('all_displays')->default(true);
            $table->timestamp('occurred_at');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->unique(['authorized_sender_id', 'external_id']);
            $table->index(['level', 'occurred_at']);
            $table->index('resolved_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alerts');
    }
};
