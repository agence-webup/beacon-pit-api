<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('display_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('display_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->string('content_name')->nullable();
            $table->text('message')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->foreignId('display_history_id')->nullable()->constrained('display_histories')->nullOnDelete();

            $table->index(['display_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('display_events');
    }
};
