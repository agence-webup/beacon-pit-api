<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A reading becomes one sample per sender, place, kind and time slot: pushes landing in the same slot are
 * merged instead of stored one by one, and totals or averages are computed from the samples when needed.
 */
return new class extends Migration
{
    private const KEY = 'consumption_sample_unique';

    public function up(): void
    {
        Schema::table('consumption_readings', function (Blueprint $table) {
            $table->string('metric')->default('instant')->after('kind');
            $table->unsignedInteger('samples_count')->default(1)->after('unit');
            $table->timestamp('sampled_at')->nullable()->after('measured_at');
        });

        DB::table('consumption_readings')->update(['sampled_at' => DB::raw('measured_at')]);

        Schema::table('consumption_readings', function (Blueprint $table) {
            $table->timestamp('sampled_at')->nullable(false)->change();
            $table->unique(['authorized_sender_id', 'location', 'kind', 'metric', 'sampled_at'], self::KEY);
            $table->index('sampled_at');
        });
    }

    public function down(): void
    {
        Schema::table('consumption_readings', function (Blueprint $table) {
            $table->dropUnique(self::KEY);
            $table->dropIndex(['sampled_at']);
            $table->dropColumn(['metric', 'samples_count', 'sampled_at']);
        });
    }
};
