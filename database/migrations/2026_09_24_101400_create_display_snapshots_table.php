<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('display_snapshots', function (Blueprint $table) {
            $table->id();
            $table->char('hash', 40)->unique();
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->json('pixels');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('display_snapshots');
    }
};
