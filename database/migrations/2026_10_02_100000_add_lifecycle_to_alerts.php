<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('alerts', function (Blueprint $table) {
            $table->string('external_id')->nullable()->after('authorized_sender_id');
            $table->timestamp('resolved_at')->nullable()->after('occurred_at');

            $table->unique(['authorized_sender_id', 'external_id']);
            $table->index('resolved_at');
        });
    }

    public function down(): void
    {
        Schema::table('alerts', function (Blueprint $table) {
            $table->dropUnique(['authorized_sender_id', 'external_id']);
            $table->dropIndex(['resolved_at']);
            $table->dropColumn(['external_id', 'resolved_at']);
        });
    }
};
