<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // French until another language is chosen (and for a null, which falls back to it): the admin of a user and the
        // texts of a display follow it.
        Schema::table('users', function (Blueprint $table) {
            $table->string('locale', 5)->nullable()->default('fr')->after('email');
        });

        Schema::table('displays', function (Blueprint $table) {
            $table->string('locale', 5)->nullable()->default('fr')->after('identifier');
        });
    }

    public function down(): void
    {
        Schema::table('displays', function (Blueprint $table) {
            $table->dropColumn('locale');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('locale');
        });
    }
};
