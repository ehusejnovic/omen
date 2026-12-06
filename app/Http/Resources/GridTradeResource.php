<?php

namespace App\Http\Resources;

use App\Models\GridTrade;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin GridTrade
 */
class GridTradeResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'symbol' => $this->symbol,
            'mode' => $this->mode,
            'source' => $this->source,
            'binance_strategy_id' => $this->binance_strategy_id,
            'suggested_grade' => $this->suggested_grade,
            'margin' => $this->margin,
            'leverage' => $this->leverage,
            'lower_price' => $this->lower_price,
            'upper_price' => $this->upper_price,
            'grid_count' => $this->grid_count,
            'trailing_up' => $this->trailing_up,
            'trailing_down' => $this->trailing_down,
            'range_horizon_days' => $this->range_horizon_days,
            'matched_trades' => $this->matched_trades,
            'matched_profit' => $this->matched_profit,
            'buy_fills' => $this->buy_fills,
            'sell_fills' => $this->sell_fills,
            'volume' => $this->volume,
            'fees' => $this->fees,
            'pnl' => $this->pnl,
            'close_price' => $this->close_price,
            'close_reason' => $this->close_reason,
            'grids_held_at_close' => $this->grids_held_at_close,
            'roi_pct' => $this->pnl === null ? null : round($this->pnl / $this->margin * 100, 2),
            'started_at' => $this->started_at->toIso8601String(),
            'ended_at' => $this->ended_at?->toIso8601String(),
            'duration_seconds' => $this->durationInSeconds(),
            'notes' => $this->notes,
        ];
    }
}
