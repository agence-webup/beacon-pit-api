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
            $table->decimal('value', 12, 3);
            $table->string('unit', 16);
            $table->timestamp('measured_at');
            $table->timestamps();

            $table->index(['authorized_sender_id', 'location', 'measured_at'], 'consumption_sender_location_measured_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consumption_readings');
    }
};
