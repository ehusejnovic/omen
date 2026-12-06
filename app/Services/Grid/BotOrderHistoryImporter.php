<?php

namespace App\Services\Grid;

use App\Enums\TradeSource;
use App\Models\FuturesSymbol;
use App\Models\GridTrade;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use UnexpectedValueException;

/**
 * Journals the bots in a Binance bot order history export without creating duplicates.
 *
 * Each bot is matched, in order, to the trade already linked to its Binance strategy ID, then to the closest unlinked
 * trade on the same symbol started within 15 minutes of it, then to one with about the same PnL started the same day
 * (hand-entered start times are often off by minutes or hours). A matched trade keeps everything the user entered and only
 * gains the Binance figures, plus its result once a bot that was journaled as running has finished. Unmatched bots
 * are created, and bots that never filled an order are skipped.
 */
class BotOrderHistoryImporter
{
    /**
     * Share of margin × leverage that Binance places in grid orders. The rest is held back as a buffer,
     * so margin ≈ grid notional / (leverage × this).
     */
    public const float GRID_MARGIN_UTILISATION = 0.77;

    private const int SAME_START_SECONDS = 15 * 60;

    private const int SAME_PNL_WINDOW_SECONDS = 12 * 3600;

    /**
     * PnL difference, in USDT or as a share of the PnL whichever is larger, still taken as the same bot.
     */
    private const float SAME_PNL_TOLERANCE = 1.0;

    private const float SAME_PNL_TOLERANCE_SHARE = 0.02;

    public function __construct(private BotOrderHistoryParser $parser) {}

    /**
     * @return array{created: int, updated: int, unchanged: int, skipped: int}
     *
     * @throws UnexpectedValueException when the file is not a bot order history export
     */
    public function import(User $user, string $path, string $utcOffset, int $leverage): array
    {
        $bots = collect($this->parser->parse($path, $utcOffset));
        $summary = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0];

        DB::transaction(function () use ($user, $bots, $leverage, &$summary): void {
            $this->registerMissingSymbols($bots->where('has_fills', true)->pluck('symbol')->unique());

            $linked = $user->gridTrades()
                ->whereIn('binance_strategy_id', $bots->pluck('strategy_id'))
                ->get()
                ->keyBy('binance_strategy_id');
            $unlinked = $user->gridTrades()->whereNull('binance_strategy_id')->get()->keyBy('id');

            foreach ($bots as $bot) {
                if (! $bot['has_fills']) {
                    $summary['skipped']++;

                    continue;
                }

                $trade = $linked->get($bot['strategy_id']) ?? $this->matchUnlinkedTrade($unlinked, $bot);

                if ($trade === null) {
                    $user->gridTrades()->create($this->newTradeAttributes($bot, $leverage));
                    $summary['created']++;

                    continue;
                }

                $unlinked->forget($trade->id);
                $trade->fill($this->enrichedAttributes($trade, $bot));

                if ($trade->isDirty()) {
                    $trade->save();
                    $summary['updated']++;
                } else {
                    $summary['unchanged']++;
                }
            }
        });

        return $summary;
    }

    /**
     * Symbols Binance no longer lists are registered as not trading so imported trades can reference them.
     *
     * @param  Collection<int, string>  $symbols
     */
    private function registerMissingSymbols(Collection $symbols): void
    {
        FuturesSymbol::query()->insertOrIgnore($symbols->map(fn (string $symbol): array => [
            'symbol' => $symbol,
            'base_asset' => Str::beforeLast($symbol, 'USDT') ?: $symbol,
            'is_trading' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ])->values()->all());
    }

    /**
     * @param  Collection<int, GridTrade>  $unlinked
     * @param  array<string, mixed>  $bot
     */
    private function matchUnlinkedTrade(Collection $unlinked, array $bot): ?GridTrade
    {
        $candidates = $unlinked
            ->filter(fn (GridTrade $trade): bool => $trade->symbol === $bot['symbol'])
            ->map(fn (GridTrade $trade): array => [
                'trade' => $trade,
                'seconds_apart' => abs($trade->started_at->diffInSeconds($bot['started_at'])),
            ])
            ->sortBy('seconds_apart');

        $sameStart = $candidates->first(fn (array $candidate): bool => $candidate['seconds_apart'] <= self::SAME_START_SECONDS);

        $samePnl = $candidates->first(fn (array $candidate): bool => $candidate['seconds_apart'] <= self::SAME_PNL_WINDOW_SECONDS
            && $bot['pnl'] !== null
            && $candidate['trade']->pnl !== null
            && abs($candidate['trade']->pnl - $bot['pnl']) <= max(self::SAME_PNL_TOLERANCE, abs($bot['pnl']) * self::SAME_PNL_TOLERANCE_SHARE));

        return ($sameStart ?? $samePnl)['trade'] ?? null;
    }

    /**
     * @param  array<string, mixed>  $bot
     * @return array<string, mixed>
     */
    private function newTradeAttributes(array $bot, int $leverage): array
    {
        return [
            ...$this->binanceAttributes($bot),
            ...$this->resultAttributes($bot),
            'symbol' => $bot['symbol'],
            'mode' => $bot['mode'],
            'source' => TradeSource::Manual,
            'margin' => max(0.01, round($bot['grid_notional'] / ($leverage * self::GRID_MARGIN_UTILISATION), 2)),
            'leverage' => $leverage,
            'lower_price' => $bot['lower_price'],
            'upper_price' => $bot['upper_price'],
            'grid_count' => $bot['grid_count'],
            'started_at' => $bot['started_at'],
        ];
    }

    /**
     * Binance figures for an existing trade, keeping what the user entered except a result still pending.
     *
     * @param  array<string, mixed>  $bot
     * @return array<string, mixed>
     */
    private function enrichedAttributes(GridTrade $trade, array $bot): array
    {
        return [
            ...$this->binanceAttributes($bot),
            'lower_price' => $trade->lower_price ?? $bot['lower_price'],
            'upper_price' => $trade->upper_price ?? $bot['upper_price'],
            'grid_count' => $trade->grid_count ?? $bot['grid_count'],
            'matched_profit' => $trade->matched_profit ?? $bot['matched_profit'],
            ...($trade->ended_at === null ? $this->resultAttributes($bot) : []),
        ];
    }

    /**
     * @param  array<string, mixed>  $bot
     * @return array<string, mixed>
     */
    private function binanceAttributes(array $bot): array
    {
        return [
            'binance_strategy_id' => $bot['strategy_id'],
            'qty_per_grid' => $bot['qty_per_grid'],
            'buy_fills' => $bot['buy_fills'],
            'sell_fills' => $bot['sell_fills'],
            'volume' => $bot['volume'],
            'fees' => $bot['fees'],
            'close_price' => $bot['close_price'],
            'close_reason' => $bot['close_reason'],
            'grids_held_at_close' => $bot['grids_held_at_close'],
        ];
    }

    /**
     * @param  array<string, mixed>  $bot
     * @return array<string, mixed>
     */
    private function resultAttributes(array $bot): array
    {
        return [
            'matched_trades' => $bot['matched_trades'],
            'matched_profit' => $bot['matched_profit'],
            'pnl' => $bot['pnl'],
            'ended_at' => $bot['ended_at'],
        ];
    }
}
