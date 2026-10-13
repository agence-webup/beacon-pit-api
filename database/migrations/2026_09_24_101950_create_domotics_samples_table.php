<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('domotics_samples', function (Blueprint $table) {
            $table->id();
            $table->foreignId('authorized_sender_id')->constrained()->cascadeOnDelete();
            $table->string('location', 100);
            $table->string('metric', 20);
            $table->decimal('value', 8, 2);
            $table->decimal('min_value', 8, 2);
            $table->decimal('max_value', 8, 2);
            $table->unsignedInteger('samples_count')->default(1);
            $table->timestamp('sampled_at');
            $table->timestamps();

            // One sample per sender, place, metric and time slot: pushes landing in the same slot are merged.
            $table->unique(['authorized_sender_id', 'location', 'metric', 'sampled_at'], 'domotics_sample_unique');
            $table->index(['metric', 'sampled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('domotics_samples');
    }
};
