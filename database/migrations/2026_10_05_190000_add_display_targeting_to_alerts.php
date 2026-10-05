<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // An alert shows on every display, unless its sender named some: then only on those (pivot).
        // The flag is explicit so that deleting the last targeted display never widens an alert to all.
        Schema::table('alerts', function (Blueprint $table) {
            $table->boolean('all_displays')->default(true)->after('detail');
        });

        Schema::create('alert_display', function (Blueprint $table) {
            $table->foreignId('alert_id')->constrained()->cascadeOnDelete();
            $table->foreignId('display_id')->constrained()->cascadeOnDelete();
            $table->primary(['alert_id', 'display_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_display');

        Schema::table('alerts', function (Blueprint $table) {
            $table->dropColumn('all_displays');
        });
    }
};
