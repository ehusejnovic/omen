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
        Schema::table('grid_trades', function (Blueprint $table) {
            $table->string('binance_strategy_id', 32)->nullable()->after('source');
            $table->decimal('qty_per_grid', 24, 10)->nullable()->after('grid_count');
            $table->unsignedInteger('buy_fills')->nullable()->after('matched_profit');
            $table->unsignedInteger('sell_fills')->nullable()->after('buy_fills');
            $table->decimal('volume', 20, 2)->nullable()->after('sell_fills');
            $table->decimal('fees', 18, 4)->nullable()->after('volume');
            $table->decimal('close_price', 24, 10)->nullable()->after('pnl');
            $table->string('close_reason', 16)->nullable()->after('close_price');
            $table->decimal('grids_held_at_close', 8, 2)->nullable()->after('close_reason');

            $table->unique(['user_id', 'binance_strategy_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('grid_trades', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'binance_strategy_id']);
            $table->dropColumn(['binance_strategy_id', 'qty_per_grid', 'buy_fills', 'sell_fills', 'volume', 'fees', 'close_price', 'close_reason', 'grids_held_at_close']);
        });
    }
};
