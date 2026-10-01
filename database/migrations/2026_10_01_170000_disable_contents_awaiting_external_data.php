<?php

use App\Support\ContentType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Events, orders and home automation only had sample data. Their contents are switched off until
     * the external sources push real data; nothing is deleted.
     */
    public function up(): void
    {
        DB::table('contents')
            ->whereIn('content_type', ContentType::awaitingExternalData())
            ->update(['enabled' => false]);
    }

    public function down(): void
    {
        // Contents are not switched back on: some may have been disabled by hand.
    }
};
