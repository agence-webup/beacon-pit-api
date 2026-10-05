<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The alert a panel is showing over its normal display, and a signature of what was sent
        // (id and last update) to notice when the alert is raised again with other text.
        Schema::table('displays', function (Blueprint $table) {
            $table->foreignId('alert_id')->nullable()->constrained()->nullOnDelete();
            $table->string('alert_signature')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('displays', function (Blueprint $table) {
            $table->dropConstrainedForeignId('alert_id');
            $table->dropColumn('alert_signature');
        });
    }
};
