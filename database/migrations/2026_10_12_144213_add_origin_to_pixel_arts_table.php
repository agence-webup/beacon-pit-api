<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pixel_arts', function (Blueprint $table) {
            $table->string('source', 20)->default('website')->after('id')->index();
            $table->string('name', 100)->nullable()->after('source');
            $table->foreignId('user_id')->nullable()->after('name')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pixel_arts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn(['source', 'name']);
        });
    }
};
