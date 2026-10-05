<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What the Raspberry last reported about itself (its `status` message).
        Schema::table('displays', function (Blueprint $table) {
            $table->string('client_version', 32)->nullable();
            $table->json('client_status')->nullable();
            $table->timestamp('client_status_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('displays', function (Blueprint $table) {
            $table->dropColumn(['client_version', 'client_status', 'client_status_at']);
        });
    }
};
