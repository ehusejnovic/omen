<?php

use App\Enums\CloseReason;
use App\Enums\GridMode;
use App\Enums\TradeSource;
use App\Models\FuturesSymbol;
use App\Models\GridTrade;
use App\Models\User;
use Illuminate\Http\UploadedFile;

const BOT_HISTORY_FILENAME = 'Binance-Trading-Bot-Order-History-202611011300(UTC+1)-part1-of1.csv';

/**
 * A Binance bot order history export, with its mislabelled header, holding three bots (times in UTC+1):
 * a BTCUSDT grid that sold out below its range, an ETHUSDT grid cancelled before anything filled, and a
 * NEWUSDT grid on a symbol the app does not know that stopped without a position two days earlier.
 */
function botHistoryCsv(): string
{
    $rows = [
        ['2026-11-01 10:00:00', '1', 'BTCUSDT', 'LIMIT', 'BUY', '9001', 'BOTH', '99', '99', '1', 'false', '0'],
        ['2026-11-01 10:00:00', '2', 'BTCUSDT', 'LIMIT', 'BUY', '9001', 'BOTH', '98', '98', '1', 'false', '0'],
        ['2026-11-01 10:00:00', '3', 'BTCUSDT', 'LIMIT', 'SELL', '9001', 'BOTH', '101', '101', '1', 'false', '0'],
        ['2026-11-01 10:00:00', '4', 'BTCUSDT', 'LIMIT', 'SELL', '9001', 'BOTH', '102', '', '1', 'false', '0'],
        ['2026-11-01 12:00:00', '5', 'BTCUSDT', 'MARKET', 'SELL', '9001', 'BOTH', '0', '97', '1', 'false', '0'],
        ['2026-11-01 11:00:00', '6', 'ETHUSDT', 'LIMIT', 'BUY', '9002', 'BOTH', '10', '', '1', 'false', '0'],
        ['2026-11-01 11:00:00', '7', 'ETHUSDT', 'LIMIT', 'SELL', '9002', 'BOTH', '12', '', '1', 'false', '0'],
        ['2026-10-30 08:00:00', '8', 'NEWUSDT', 'LIMIT', 'BUY', '9003', 'BOTH', '5', '5', '2', 'false', '0'],
        ['2026-10-30 08:00:00', '9', 'NEWUSDT', 'LIMIT', 'SELL', '9003', 'BOTH', '6', '6', '2', 'false', '0'],
    ];

    return collect($rows)
        ->map(fn (array $row): string => implode(',', $row))
        ->prepend('Time,Order No,Symbol,Type,Side,Position Side,Price,Average Price,Amount,Executed Amount,Update Time,Status')
        ->implode("\n");
}

function botHistoryUpload(?string $content = null, string $filename = BOT_HISTORY_FILENAME): UploadedFile
{
    return UploadedFile::fake()->createWithContent($filename, $content ?? botHistoryCsv());
}

beforeEach(function () {
    FuturesSymbol::factory()->create(['symbol' => 'BTCUSDT', 'base_asset' => 'BTC']);
    FuturesSymbol::factory()->create(['symbol' => 'ETHUSDT', 'base_asset' => 'ETH']);
});

it('redirects guests to the login page', function () {
    $this->post(route('grid-trades.import'), ['file' => botHistoryUpload(), 'leverage' => 5])
        ->assertRedirect(route('login'));

    expect(GridTrade::query()->count())->toBe(0);
});

it('journals each bot that filled orders, rebuilt from its orders', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('grid-trades.import'), ['file' => botHistoryUpload(), 'leverage' => 5])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('grid-trades.index'))
        ->assertInertiaFlash('toast.message', 'Import finished: 2 new, 0 updated, 0 already up to date, 1 skipped (never filled).');

    expect($user->gridTrades()->pluck('binance_strategy_id')->sort()->values()->all())->toBe(['9001', '9003']);

    $trade = $user->gridTrades()->where('binance_strategy_id', '9001')->sole();

    expect($trade)
        ->symbol->toBe('BTCUSDT')
        ->mode->toBe(GridMode::Normal)
        ->source->toBe(TradeSource::Manual)
        ->started_at->toIso8601String()->toBe('2026-11-01T09:00:00+00:00')
        ->ended_at->toIso8601String()->toBe('2026-11-01T11:00:00+00:00')
        ->grid_count->toBe(4)
        ->lower_price->toBe(98.0)
        ->upper_price->toBe(102.0)
        ->qty_per_grid->toBe(1.0)
        ->buy_fills->toBe(2)
        ->sell_fills->toBe(1)
        ->matched_trades->toBe(1)
        ->matched_profit->toBe(1.96)
        ->volume->toBe(395.0)
        ->fees->toBe(0.1081)
        ->pnl->toBe(0.89)
        ->close_price->toBe(97.0)
        ->close_reason->toBe(CloseReason::BelowRange)
        ->grids_held_at_close->toBe(1.0)
        ->leverage->toBe(5)
        ->margin->toBe(103.9);
});

it('ends a bot that stopped without a position at its last order', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('grid-trades.import'), ['file' => botHistoryUpload(), 'leverage' => 5]);

    expect($user->gridTrades()->where('binance_strategy_id', '9003')->sole())
        ->ended_at->toIso8601String()->toBe('2026-10-30T07:00:00+00:00')
        ->pnl->toBe(2.0)
        ->close_price->toBeNull()
        ->close_reason->toBeNull();
});

it('registers symbols Binance no longer lists as not trading', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('grid-trades.import'), ['file' => botHistoryUpload(), 'leverage' => 5]);

    expect(FuturesSymbol::query()->find('NEWUSDT'))
        ->base_asset->toBe('NEW')
        ->is_trading->toBeFalse();
});

it('reads the export times in the offset named in the file name', function (string $filename, string $startedAt) {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('grid-trades.import'), ['file' => botHistoryUpload(filename: $filename), 'leverage' => 5]);

    expect($user->gridTrades()->where('binance_strategy_id', '9001')->sole()->started_at->toIso8601String())->toBe($startedAt);
})->with([
    'UTC+1' => ['Binance-Trading-Bot-Order-History-202611011300(UTC+1)-part1-of1.csv', '2026-11-01T09:00:00+00:00'],
    'UTC-5' => ['Binance-Trading-Bot-Order-History-202611011300(UTC-5)-part1-of1.csv', '2026-11-01T15:00:00+00:00'],
    'no offset, so UTC' => ['bots.csv', '2026-11-01T10:00:00+00:00'],
]);

it('does not duplicate bots when the same export is uploaded again', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->post(route('grid-trades.import'), ['file' => botHistoryUpload(), 'leverage' => 5]);

    $this->actingAs($user)
        ->post(route('grid-trades.import'), ['file' => botHistoryUpload(), 'leverage' => 5])
        ->assertInertiaFlash('toast.message', 'Import finished: 0 new, 0 updated, 2 already up to date, 1 skipped (never filled).');

    expect($user->gridTrades()->count())->toBe(2);
});

it('links a hand-journaled bot started within minutes of it, keeping what the user entered', function () {
    $user = User::factory()->create();
    $journaled = GridTrade::factory()->for($user)->fromScanner()->create([
        'symbol' => 'BTCUSDT',
        'margin' => 500,
        'leverage' => 3,
        'grid_count' => 5,
        'matched_trades' => 2,
        'matched_profit' => null,
        'pnl' => 4.2,
        'started_at' => '2026-11-01 09:14:00',
        'ended_at' => '2026-11-01 11:05:00',
        'notes' => 'Sold out on the dump.',
    ]);

    $this->actingAs($user)
        ->post(route('grid-trades.import'), ['file' => botHistoryUpload(), 'leverage' => 5])
        ->assertInertiaFlash('toast.message', 'Import finished: 1 new, 1 updated, 0 already up to date, 1 skipped (never filled).');

    expect($user->gridTrades()->count())->toBe(2)
        ->and($journaled->refresh())
        ->binance_strategy_id->toBe('9001')
        ->source->toBe(TradeSource::Scanner)
        ->margin->toBe(500.0)
        ->leverage->toBe(3)
        ->grid_count->toBe(5)
        ->matched_trades->toBe(2)
        ->pnl->toBe(4.2)
        ->started_at->toIso8601String()->toBe('2026-11-01T09:14:00+00:00')
        ->notes->toBe('Sold out on the dump.')
        ->matched_profit->toBe(1.96)
        ->fees->toBe(0.1081)
        ->close_reason->toBe(CloseReason::BelowRange);
});

it('links a hand-journaled bot with a mistyped start time by its PnL', function () {
    $user = User::factory()->create();
    $journaled = GridTrade::factory()->for($user)->create([
        'symbol' => 'BTCUSDT',
        'pnl' => 1.5,
        'started_at' => '2026-11-01 14:00:00',
    ]);

    $this->actingAs($user)->post(route('grid-trades.import'), ['file' => botHistoryUpload(), 'leverage' => 5]);

    expect($journaled->refresh()->binance_strategy_id)->toBe('9001')
        ->and($user->gridTrades()->count())->toBe(2);
});

it('creates a new trade when a same-symbol bot neither started nearby nor matches its PnL', function () {
    $user = User::factory()->create();
    $journaled = GridTrade::factory()->for($user)->create([
        'symbol' => 'BTCUSDT',
        'pnl' => 25,
        'started_at' => '2026-11-01 14:00:00',
    ]);

    $this->actingAs($user)->post(route('grid-trades.import'), ['file' => botHistoryUpload(), 'leverage' => 5]);

    expect($journaled->refresh()->binance_strategy_id)->toBeNull()
        ->and($user->gridTrades()->count())->toBe(3);
});

it('fills in the result of a bot journaled while it was still running', function () {
    $user = User::factory()->create();
    $running = GridTrade::factory()->for($user)->running()->create([
        'symbol' => 'BTCUSDT',
        'matched_trades' => 0,
        'started_at' => '2026-11-01 09:00:00',
    ]);

    $this->actingAs($user)->post(route('grid-trades.import'), ['file' => botHistoryUpload(), 'leverage' => 5]);

    expect($running->refresh())
        ->ended_at->toIso8601String()->toBe('2026-11-01T11:00:00+00:00')
        ->pnl->toBe(0.89)
        ->matched_trades->toBe(1)
        ->matched_profit->toBe(1.96);
});

it('never links another user\'s trades', function () {
    $user = User::factory()->create();
    $othersTrade = GridTrade::factory()->create(['symbol' => 'BTCUSDT', 'started_at' => '2026-11-01 09:00:00']);

    $this->actingAs($user)->post(route('grid-trades.import'), ['file' => botHistoryUpload(), 'leverage' => 5]);

    expect($othersTrade->refresh()->binance_strategy_id)->toBeNull()
        ->and($user->gridTrades()->where('binance_strategy_id', '9001')->exists())->toBeTrue();
});

it('rejects a file that is not a Binance bot order history export', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('grid-trades.import'), [
            'file' => botHistoryUpload("Date,Pair,Amount\n2026-11-01,BTCUSDT,1"),
            'leverage' => 5,
        ])
        ->assertSessionHasErrors(['file' => 'Line 2 is not a Binance bot order history row.']);

    expect(GridTrade::query()->count())->toBe(0);
});

it('requires a CSV file and a leverage for new bots', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('grid-trades.import'), [])
        ->assertSessionHasErrors(['file', 'leverage']);
});

it('rejects files that are not CSV', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('grid-trades.import'), [
            'file' => UploadedFile::fake()->create('history.xlsx', 10),
            'leverage' => 5,
        ])
        ->assertSessionHasErrors(['file' => 'Upload the CSV file exported from Binance.']);
});
