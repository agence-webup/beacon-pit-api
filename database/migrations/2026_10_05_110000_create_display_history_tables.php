<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The pixels of an image, stored once however many times it was shown (a playlist loops over the same few).
        Schema::create('display_snapshots', function (Blueprint $table) {
            $table->id();
            $table->char('hash', 40)->unique();
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->json('pixels');
            $table->timestamps();
        });

        Schema::create('display_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('display_id')->constrained()->cascadeOnDelete();
            $table->foreignId('snapshot_id')->constrained('display_snapshots')->restrictOnDelete();
            $table->foreignId('content_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('playlist_id')->nullable()->constrained()->nullOnDelete();
            $table->string('content_name')->nullable();
            $table->string('playlist_name')->nullable();
            $table->string('source');
            $table->string('mode');
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['display_id', 'created_at']);
        });

        // A replayed image stays on the panel as it was: it is not re-rendered from a content.
        Schema::table('display_streams', function (Blueprint $table) {
            $table->foreignId('content_id')->nullable()->change();
            $table->foreignId('display_history_id')->nullable()->after('content_id')
                ->constrained('display_histories')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('display_streams', function (Blueprint $table) {
            $table->dropConstrainedForeignId('display_history_id');
        });

        Schema::dropIfExists('display_histories');
        Schema::dropIfExists('display_snapshots');
    }
};
