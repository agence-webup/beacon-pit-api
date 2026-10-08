<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('authorized_senders', function (Blueprint $table) {
            $table->timestamp('token_expires_at')->nullable()->after('token_prefix');
            $table->json('allowed_ips')->nullable()->after('abilities');
            // During a rotation the replaced key keeps working for a short while, so the sender can switch over.
            $table->string('previous_token_hash', 64)->nullable()->after('token_expires_at');
            $table->timestamp('previous_token_expires_at')->nullable()->after('previous_token_hash');
        });

        Schema::table('displays', function (Blueprint $table) {
            $table->timestamp('token_expires_at')->nullable()->after('token_prefix');
        });
    }

    public function down(): void
    {
        Schema::table('authorized_senders', function (Blueprint $table) {
            $table->dropColumn(['token_expires_at', 'allowed_ips', 'previous_token_hash', 'previous_token_expires_at']);
        });

        Schema::table('displays', function (Blueprint $table) {
            $table->dropColumn('token_expires_at');
        });
    }
};
