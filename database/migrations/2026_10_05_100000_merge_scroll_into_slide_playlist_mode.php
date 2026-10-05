<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** The scroll mode did the same thing as slide: items that used it now slide. */
    public function up(): void
    {
        DB::table('playlist_items')->where('display_mode', 'scroll')->update(['display_mode' => 'slide']);
    }

    public function down(): void
    {
        // The two modes cannot be told apart again.
    }
};
