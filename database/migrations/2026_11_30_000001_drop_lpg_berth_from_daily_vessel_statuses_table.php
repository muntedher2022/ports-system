<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasColumn('daily_vessel_statuses', 'lpg_berth')) {
            Schema::table('daily_vessel_statuses', function (Blueprint $table) {
                $table->dropColumn('lpg_berth');
            });
        }

        // إعادة احتساب إجمالي السفن الراسية والموقف الإجمالي للسجلات السابقة بعد إلغاء رصيف الغاز
        DB::table('daily_vessel_statuses')->update([
            'total_berthed' => DB::raw('COALESCE(um_qasr_north, 0) + COALESCE(um_qasr_south, 0) + COALESCE(khor_al_zubair, 0) + COALESCE(abu_flus, 0)'),
            'total_overall' => DB::raw('COALESCE(anchorage_waiting, 0) + COALESCE(um_qasr_north, 0) + COALESCE(um_qasr_south, 0) + COALESCE(khor_al_zubair, 0) + COALESCE(abu_flus, 0)'),
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('daily_vessel_statuses', 'lpg_berth')) {
            Schema::table('daily_vessel_statuses', function (Blueprint $table) {
                $table->unsignedInteger('lpg_berth')->default(0)->after('abu_flus')->comment('رصيف الغاز (LPG)');
            });
        }
    }
};
