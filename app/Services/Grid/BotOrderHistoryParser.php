<?php

namespace App\Services\Grid;

use App\Enums\CloseReason;
use App\Enums\GridMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Throwable;
use UnexpectedValueException;

/**
 * Rebuilds grid bots from a Binance "Trading Bot Order History" CSV export.
 *
 * The export's header row is mislabelled, so columns are read by position: creation time, order ID, symbol,
 * type (LIMIT grid order or MARKET open/close), side, bot strategy ID, position side, limit price,
 * average fill price (empty when the order never filled) and quantity. Times are in the export's
 * local offset, which Binance writes into the file name, e.g. "(UTC+1)".
 */
class BotOrderHistoryParser
{
    /**
     * Estimated maker fee rate charged on grid limit fills.
     */
    public const float MAKER_FEE_RATE = 0.0002;

    /**
     * Estimated taker fee rate charged on market fills.
     */
    public const float TAKER_FEE_RATE = 0.0005;

    /**
     * A bot with no closing order whose last order is more recent than this, before the export's last order,
     * is taken to still be running.
     */
    private const int RUNNING_WINDOW_HOURS = 24;

    /**
     * The export's UTC offset as written in its file name, or UTC when the name carries none.
     */
    public static function utcOffsetFromFilename(string $filename): string
    {
        if (preg_match('/\(UTC([+-])(\d{1,2})(?::?(\d{2}))?\)/', $filename, $matches) !== 1) {
            return '+00:00';
        }

        return sprintf('%s%02d:%s', $matches[1], (int) $matches[2], $matches[3] ?? '00');
    }

    /**
     * One entry per bot strategy found in the export.
     *
     * @return list<array{
     *     strategy_id: string,
     *     symbol: string,
     *     mode: GridMode,
     *     has_fills: bool,
     *     started_at: Carbon,
     *     ended_at: Carbon|null,
     *     lower_price: float,
     *     upper_price: float,
     *     grid_count: int,
     *     qty_per_grid: float,
     *     grid_notional: float,
     *     matched_trades: int,
     *     matched_profit: float,
     *     buy_fills: int,
     *     sell_fills: int,
     *     volume: float,
     *     fees: float,
     *     pnl: float|null,
     *     close_price: float|null,
     *     close_reason: CloseReason|null,
     *     grids_held_at_close: float|null,
     * }>
     *
     * @throws UnexpectedValueException when the file is not a bot order history export
     */
    public function parse(string $path, string $utcOffset): array
    {
        $orders = $this->readOrders($path, $utcOffset);

        if ($orders->isEmpty()) {
            throw new UnexpectedValueException(__('The file contains no bot orders.'));
        }

        $exportEnd = $orders->max('time');

        return $orders->groupBy('strategy_id')
            ->map(fn (Collection $botOrders): array => $this->rebuildBot($botOrders->sortBy('time')->values(), $exportEnd))
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, array{time: Carbon, symbol: string, type: string, side: string, strategy_id: string, price: float, avg_price: float|null, qty: float}>
     */
    private function readOrders(string $path, string $utcOffset): Collection
    {
        $handle = fopen($path, 'r');

        if ($handle === false) {
            throw new UnexpectedValueException(__('The file could not be read.'));
        }

        $orders = collect();
        $line = 0;

        try {
            while (($row = fgetcsv($handle, escape: '')) !== false) {
                $line++;

                if ($line === 1 || $row === [null]) {
                    continue;
                }

                $orders->push($this->parseRow($row, $line, $utcOffset));
            }
        } finally {
            fclose($handle);
        }

        return $orders;
    }

    /**
     * @param  list<string|null>  $row
     * @return array{time: Carbon, symbol: string, type: string, side: string, strategy_id: string, price: float, avg_price: float|null, qty: float}
     */
    private function parseRow(array $row, int $line, string $utcOffset): array
    {
        $invalid = new UnexpectedValueException(__('Line :line is not a Binance bot order history row.', ['line' => $line]));

        if (count($row) < 10) {
            throw $invalid;
        }

        [$time, , $symbol, $type, $side, $strategyId, , $price, $avgPrice, $qty] = array_map(fn (?string $value): string => trim((string) $value), $row);

        if (! in_array($type, ['LIMIT', 'MARKET'], true) || ! in_array($side, ['BUY', 'SELL'], true)
            || ! ctype_digit($strategyId) || preg_match('/^[A-Z0-9]{1,32}$/', $symbol) !== 1
            || ! is_numeric($price) || ! is_numeric($qty) || ($avgPrice !== '' && ! is_numeric($avgPrice))) {
            throw $invalid;
        }

        try {
            $createdAt = Carbon::createFromFormat('Y-m-d H:i:s', $time, $utcOffset)->utc();
        } catch (Throwable) {
            throw $invalid;
        }

        return [
            'time' => $createdAt,
            'symbol' => $symbol,
            'type' => $type,
            'side' => $side,
            'strategy_id' => $strategyId,
            'price' => (float) $price,
            'avg_price' => $avgPrice === '' ? null : (float) $avgPrice,
            'qty' => (float) $qty,
        ];
    }

    /**
     * @param  Collection<int, array{time: Carbon, symbol: string, type: string, side: string, strategy_id: string, price: float, avg_price: float|null, qty: float}>  $orders
     * @return array<string, mixed>
     */
    private function rebuildBot(Collection $orders, Carbon $exportEnd): array
    {
        $first = $orders->first();
        $startedAt = $first['time'];
        $atStart = $orders->filter(fn (array $order): bool => $order['time']->equalTo($startedAt));
        $limitOrders = $orders->where('type', 'LIMIT');
        $initialGrid = $atStart->where('type', 'LIMIT')->whenEmpty(fn (): Collection => $limitOrders);
        $openingOrder = $atStart->firstWhere('type', 'MARKET');
        $closingOrders = $orders->filter(fn (array $order): bool => $order['type'] === 'MARKET'
            && $order['avg_price'] !== null && $order['time']->greaterThan($startedAt));
        $filled = $orders->whereNotNull('avg_price');
        $buys = $filled->where('type', 'LIMIT')->where('side', 'BUY');
        $sells = $filled->where('type', 'LIMIT')->where('side', 'SELL');

        $lowerPrice = (float) $initialGrid->min('price');
        $upperPrice = (float) $initialGrid->max('price');
        $gridCount = $initialGrid->count();
        $qtyPerGrid = (float) ($initialGrid->first()['qty'] ?? $first['qty']);
        $matchedTrades = min($buys->count(), $sells->count());

        $cashFlow = $filled->sum(fn (array $order): float => $order['avg_price'] * $order['qty'] * ($order['side'] === 'SELL' ? 1 : -1));
        $netQty = $filled->sum(fn (array $order): float => $order['qty'] * ($order['side'] === 'BUY' ? 1 : -1));
        $fees = $filled->sum(fn (array $order): float => $order['avg_price'] * $order['qty']
            * ($order['type'] === 'MARKET' ? self::TAKER_FEE_RATE : self::MAKER_FEE_RATE));

        $closePrice = $closingOrders->isEmpty() ? null : (float) $closingOrders->last()['avg_price'];
        $lastOrderAt = $orders->last()['time'];
        $endedAt = match (true) {
            $closePrice !== null => $closingOrders->last()['time'],
            $lastOrderAt->lessThan($exportEnd->copy()->subHours(self::RUNNING_WINDOW_HOURS)) => $lastOrderAt,
            default => null,
        };
        $valuationPrice = $closePrice ?? $filled->last()['avg_price'] ?? 0.0;

        return [
            'strategy_id' => $first['strategy_id'],
            'symbol' => $first['symbol'],
            'mode' => match ($openingOrder['side'] ?? null) {
                'BUY' => GridMode::Long,
                'SELL' => GridMode::Short,
                default => GridMode::Normal,
            },
            'has_fills' => $filled->isNotEmpty(),
            'started_at' => $startedAt,
            'ended_at' => $endedAt,
            'lower_price' => $lowerPrice,
            'upper_price' => $upperPrice,
            'grid_count' => $gridCount,
            'qty_per_grid' => $qtyPerGrid,
            'grid_notional' => $qtyPerGrid * $gridCount * ($lowerPrice + $upperPrice) / 2,
            'matched_trades' => $matchedTrades,
            'matched_profit' => round($matchedTrades * $this->averageGridProfit($sells, $limitOrders->pluck('price')), 2),
            'buy_fills' => $buys->count(),
            'sell_fills' => $sells->count(),
            'volume' => round($filled->sum(fn (array $order): float => $order['avg_price'] * $order['qty']), 2),
            'fees' => round($fees, 4),
            'pnl' => $endedAt === null ? null : round($cashFlow - $fees + $netQty * $valuationPrice, 2),
            'close_price' => $closePrice,
            'close_reason' => match (true) {
                $closePrice === null => null,
                $closePrice < $lowerPrice => CloseReason::BelowRange,
                $closePrice > $upperPrice => CloseReason::AboveRange,
                default => CloseReason::InRange,
            },
            'grids_held_at_close' => $closePrice === null || $qtyPerGrid <= 0
                ? null
                : round($closingOrders->sum('qty') / $qtyPerGrid, 2),
        ];
    }

    /**
     * Average profit, after maker fees on both legs, of a filled sell over the grid level just below it.
     *
     * @param  Collection<int, array{time: Carbon, symbol: string, type: string, side: string, strategy_id: string, price: float, avg_price: float|null, qty: float}>  $sells
     * @param  Collection<int, float>  $levelPrices
     */
    private function averageGridProfit(Collection $sells, Collection $levelPrices): float
    {
        $levels = $levelPrices->unique()->sort()->values();

        $profits = $sells->map(function (array $sell) use ($levels): ?float {
            $below = $levels->last(fn (float $level): bool => $level < $sell['price']);

            if ($below === null) {
                return null;
            }

            return ($sell['price'] - $below) * $sell['qty'] - self::MAKER_FEE_RATE * ($sell['price'] + $below) * $sell['qty'];
        })->filter(fn (?float $profit): bool => $profit !== null);

        return $profits->isEmpty() ? 0.0 : (float) $profits->avg();
    }
}
