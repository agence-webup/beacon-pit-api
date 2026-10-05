<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Settings an administrator changes from the admin; a key that is absent uses its default.
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->json('value');
            $table->timestamps();
        });

        // A display can have its own default transition; null means "use the system one".
        Schema::table('displays', function (Blueprint $table) {
            $table->string('transition_type', 10)->nullable();
            $table->string('transition_direction', 10)->nullable();
            $table->unsignedSmallInteger('transition_duration_ms')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('displays', function (Blueprint $table) {
            $table->dropColumn(['transition_type', 'transition_direction', 'transition_duration_ms']);
        });

        Schema::dropIfExists('settings');
    }
};
