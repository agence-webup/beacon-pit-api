<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consumption_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('authorized_sender_id')->constrained()->cascadeOnDelete();
            $table->string('location');
            $table->string('kind');
            $table->string('metric')->default('instant');
            $table->decimal('value', 12, 3);
            $table->string('unit', 16);
            $table->unsignedInteger('samples_count')->default(1);
            $table->timestamp('measured_at');
            $table->timestamp('sampled_at');
            $table->timestamps();

            // One sample per sender, place, kind and time slot: pushes landing in the same slot are merged.
            $table->unique(['authorized_sender_id', 'location', 'kind', 'metric', 'sampled_at'], 'consumption_sample_unique');
            $table->index(['authorized_sender_id', 'location', 'measured_at'], 'consumption_sender_location_measured_index');
            $table->index('sampled_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consumption_readings');
    }
};
