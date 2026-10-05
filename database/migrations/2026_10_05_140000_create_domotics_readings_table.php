<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Only the latest value of each measure is kept: the panel shows "now", not a curve.
        Schema::create('domotics_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('authorized_sender_id')->constrained()->cascadeOnDelete();
            $table->string('location', 100);
            $table->string('metric', 20);
            $table->decimal('value', 8, 2);
            $table->timestamp('measured_at');
            $table->timestamps();

            $table->unique(['authorized_sender_id', 'location', 'metric']);
            $table->index(['metric', 'measured_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('domotics_readings');
    }
};
