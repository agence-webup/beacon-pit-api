<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pixel_arts', function (Blueprint $table) {
            $table->id();
            // `website` for the drawings pushed by the website, else drawn in the admin.
            $table->string('source', 20)->default('website')->index();
            $table->string('name', 100)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->json('pixels');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pixel_arts');
    }
};
