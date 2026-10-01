<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('display_streams', function (Blueprint $table) {
            $table->unsignedInteger('duration_seconds')->nullable()->change();
            $table->unsignedSmallInteger('refresh_interval_seconds')->nullable()->change();
            $table->timestamp('expires_at')->nullable()->change();

            $table->boolean('needs_refresh')->default(false)->after('last_refreshed_at');
            $table->foreignId('previous_content_id')->nullable()->after('content_id')
                ->constrained('contents')->nullOnDelete();
            $table->timestamp('previous_expires_at')->nullable()->after('previous_content_id');
        });
    }

    public function down(): void
    {
        Schema::table('display_streams', function (Blueprint $table) {
            $table->dropConstrainedForeignId('previous_content_id');
            $table->dropColumn(['previous_expires_at', 'needs_refresh']);
        });
    }
};
