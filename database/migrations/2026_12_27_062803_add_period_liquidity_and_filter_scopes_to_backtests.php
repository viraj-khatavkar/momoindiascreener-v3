<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('backtests', function (Blueprint $table) {
            $table->date('end_date')->nullable();
            $table->boolean('apply_worst_rank_held')->default(true);
            $table->json('filter_scopes')->nullable();
            $table->unsignedTinyInteger('liquidity_top_percent')->nullable();
            $table->unsignedBigInteger('liquidity_floor')->nullable();
        });

        Schema::table('backtest_daily_snapshots', function (Blueprint $table) {
            $table->json('liquidity')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('backtests', function (Blueprint $table) {
            $table->dropColumn(['end_date', 'apply_worst_rank_held', 'filter_scopes', 'liquidity_top_percent', 'liquidity_floor']);
        });

        Schema::table('backtest_daily_snapshots', function (Blueprint $table) {
            $table->dropColumn('liquidity');
        });
    }
};
