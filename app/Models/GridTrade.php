<?php

namespace App\Models;

use App\Enums\CloseReason;
use App\Enums\GridGrade;
use App\Enums\GridMode;
use App\Enums\TradeSource;
use Database\Factories\GridTradeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A grid bot the user actually ran, journaled by hand or imported from a Binance bot order history export.
 *
 * @property int $id
 * @property int $user_id
 * @property string $symbol
 * @property GridMode $mode
 * @property TradeSource $source
 * @property string|null $binance_strategy_id
 * @property GridGrade|null $suggested_grade
 * @property float $margin
 * @property int $leverage
 * @property float|null $lower_price
 * @property float|null $upper_price
 * @property int|null $grid_count
 * @property float|null $qty_per_grid
 * @property bool $trailing_up
 * @property bool $trailing_down
 * @property int|null $range_horizon_days
 * @property int $matched_trades
 * @property float|null $matched_profit
 * @property int|null $buy_fills
 * @property int|null $sell_fills
 * @property float|null $volume
 * @property float|null $fees
 * @property float|null $pnl
 * @property float|null $close_price
 * @property CloseReason|null $close_reason
 * @property float|null $grids_held_at_close
 * @property Carbon $started_at
 * @property Carbon|null $ended_at
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['symbol', 'mode', 'source', 'binance_strategy_id', 'suggested_grade', 'margin', 'leverage', 'lower_price', 'upper_price', 'grid_count', 'qty_per_grid', 'trailing_up', 'trailing_down', 'range_horizon_days', 'matched_trades', 'matched_profit', 'buy_fills', 'sell_fills', 'volume', 'fees', 'pnl', 'close_price', 'close_reason', 'grids_held_at_close', 'started_at', 'ended_at', 'notes'])]
class GridTrade extends Model
{
    /** @use HasFactory<GridTradeFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mode' => GridMode::class,
            'source' => TradeSource::class,
            'suggested_grade' => GridGrade::class,
            'margin' => 'float',
            'lower_price' => 'float',
            'upper_price' => 'float',
            'qty_per_grid' => 'float',
            'trailing_up' => 'boolean',
            'trailing_down' => 'boolean',
            'matched_profit' => 'float',
            'volume' => 'float',
            'fees' => 'float',
            'pnl' => 'float',
            'close_price' => 'float',
            'close_reason' => CloseReason::class,
            'grids_held_at_close' => 'float',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<FuturesSymbol, $this>
     */
    public function futuresSymbol(): BelongsTo
    {
        return $this->belongsTo(FuturesSymbol::class, 'symbol', 'symbol');
    }

    /**
     * Running time in seconds, up to now while the bot is still running.
     */
    public function durationInSeconds(): int
    {
        return (int) $this->started_at->diffInSeconds($this->ended_at ?? now());
    }
}
