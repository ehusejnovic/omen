# Grid Bot History: Analysis and Conclusions

Source: Binance Trading Bot Order History export of 6 Dec 2026, with 11,752 orders from 23 Oct to 5 Dec 2026. It was checked against the 78 journal entries.

---

## 1. What the CSV contains

**The header row is wrong**: Binance's labels don't line up with the data, so read the columns by position.

| # | Header says | Actually is |
|---|---|---|
| 1 | Time | When the order was **created**, in UTC+1. It is not the fill time. |
| 2 | Order No | Binance order ID |
| 3 | Symbol | Symbol |
| 4 | Type | `LIMIT` is a grid order; `MARKET` is the bot closing its position |
| 5 | Side | BUY / SELL |
| 6 | Position Side | **Bot strategy ID**: one ID per bot, which is one journal row |
| 7 | Price | Limit price (0 for MARKET) |
| 8 | Average Price | Fill price. **Empty means the order was cancelled and never filled** |
| 9 | Amount | Quantity per grid |
| 10–12 | — | Always `false` / `0`, so they can be ignored |

### How a bot is rebuilt from its orders

| Journal field | How it's derived | Accuracy vs journal |
|---|---|---|
| started_at | First order time minus 1h (UTC+1 to UTC) | exact |
| grid_count | Number of LIMIT orders placed at the start | exact |
| lower / upper price | Min / max of those initial orders | exact |
| matched_trades | min(filled buys, filled sells) | exact |
| pnl | sells − buys − estimated fees, with any remaining position valued at the close price | within ~$0.50 |
| matched_profit | matched trades × average step profit | ~3% high, because Binance subtracts fees |
| ended_at | Time of the closing MARKET order | approximate, because the CSV only has creation times |

### What the CSV doesn't contain
- **Margin and leverage.** These have to come from you or the journal.
- **Exact fill times.** The CSV only has order creation times.
- **Funding fees, and actual fees.** The fees in this analysis are estimates: 0.02% maker and 0.05% taker.
- **Bots started before the export window.** For example, the two ARC bots from 23–24 Oct are cut off.

### The 204 bots in the file
- **147** closed normally, with a MARKET close order.
- **24** stopped without holding a position, so there was nothing to close. Buys and sells were equal. Their end time can only be estimated.
- **33** were created and cancelled without a single fill. They should be ignored.

---

## 2. Journal errors found

| Journal ID | Issue |
|---|---|
| #10 ENA | Start time wrong. The real start was 28 Oct 04:06, not 27 Oct 21:08. The PnL of 19.52 matches. |
| #60 QNT | Start time wrong. The real start was 07:59, not 12:44. The PnL of 6.38 matches. |
| #88 LIT | Start time wrong. The real start was 14:45, not 08:53. The PnL of 1.35 matches. |
| #38 QNT | Probably a duplicate of #41: same PnL (13.48) and same trade count (32). The bot at #38's start time never filled anything. |
| #1 QNT | The journal has 23 grids and 19:37; the CSV has 25 grids and 18:57. |
| #15 SOL, #31 NEAR, #45 BCH, #43 MEGA, #24 ENA, #28 XLM, #68 QNT | `matched_trades` differs from the CSV (e.g. 15 vs 49, 5 vs 42), probably because a different number was copied from the Binance screen. |
| #25 ZEC, #33 ONDO, #35 ENA, #99 ETHFI | PnL differs by more than $3 |

**82 bots with fills are not in the journal at all.** Together they made **+$1,530 of the +$1,971 total**, so the journal currently shows less than a quarter of the actual result.

---

## 3. Conclusions: what works

### Overall
147 closed bots: **+$1,971 total, 83% winners**, median **+$18** per bot.

The total splits into three parts:

| Component | Amount |
|---|---|
| Grid profit (buy-low/sell-high pairs) | **+$10,589** |
| Loss on the position still held at close | **−$7,853** |
| Fees (estimated) | −$764 |

**The grid itself earns money. Almost all losses come from closing while holding a position after the price has moved through the range.**

### 3.1 Where the price is at close decides the outcome

| Price at close | Bots | Total PnL | Winners | Worst |
|---|---|---|---|---|
| Inside the range | 138 | **+$6,470** | 88% | −$71 |
| Below the range | 4 | −$3,035 | 0% | −$2,439 |
| Above the range | 5 | −$1,464 | 20% | −$1,052 |

Just 9 breakout bots lost $4,499, more than twice the final profit.

### 3.2 How many grids you hold at close predicts losses

| Grids held at close | Bots | Total PnL | Winners |
|---|---|---|---|
| 0–2 | 73 | +$2,992 | 94% |
| 3–6 | 53 | +$2,749 | 81% |
| 7–12 | 16 | **−$902** | 56% |
| more than 12 | 5 | **−$2,868** | 20% |

> **Rule:** once a bot holds about 6 grids of position, stop it or tighten the stop loss. Everything past that point lost money.

### 3.3 Short sessions beat long ones

| Duration | Bots | Total PnL | Avg per bot |
|---|---|---|---|
| under 1h | 39 | **+$1,838** | $47 |
| 1–6h | 31 | +$912 | $29 |
| 6–24h | 51 | **−$677** | −$13 |
| 1–3 days | 23 | −$96 | −$4 |

Bots left running overnight are where the price trends out of the range. The shift from multi-day bots in October to sub-hour bots in late November/December is clearly the right direction.

### 3.4 New listings: highest returns, biggest risk

| Asset type | Bots | Total PnL | Median per bot | Worst |
|---|---|---|---|---|
| Established coins | 90 | +$902 | $14 | −$398 |
| New / small listings | 50 | +$1,072 | **$49** | **−$2,439** |
| TradFi (NVDA, SOXL/SOXS, …) | 7 | −$3 | $2.5 | −$112 |

- **Best symbols:**
  - BTW +$1,508 across 11 bots
  - BIGTIME +$333
  - FIGHT +$321 (5 bots, all winners)
  - QNT +$257
  - APR +$229
  - EVAA +$212
  - ZEC +$201
  - IDOL +$195
- **Worst symbols:**
  - RIVER −$2,439 (one bot)
  - INJ −$382
  - HYPE −$283
  - XRP −$114
  - NVDA −$112
  - SOL −$76
- **Reliable established coins:** QNT, ZEC and LIT each made small gains with only small losses.
- **Fast-moving established coins** (HYPE, INJ, XRP, SOL) lost money.

### 3.5 Grid settings

| Grid count | Bots | Total PnL | Winners |
|---|---|---|---|
| under 20 | 7 | −$82 | 57% |
| 20–29 | 79 | +$42 | 77% |
| **30–39** | 51 | **+$1,551** | **92%** |
| 40+ | 10 | +$459 | 100% |

| Step between grids | Bots | Total PnL |
|---|---|---|
| under 0.3% | 3 | −$93 |
| 0.3–0.6% | 16 | −$157 |
| **0.6–1.2%** | 114 | **+$2,059** |
| over 1.2% | 14 | +$161 |

Steps under 0.6% don't earn enough per trade to cover the occasional loss on the position.

### 3.6 Leverage (journal rows only)
- 4–6×: 65 bots, +$1,029, 89–100% winners
- 7–9×: 6 bots, **−$502**, 2 of 6 winners

Above 6× leverage, the same breakout loses more money.

### 3.7 Scanner grade (journal rows only)
- A: 37 bots, +$571, 89% winners
- A+: 28 bots, −$56, 82% winners. The HYPE −$302 bot was graded A+.

So far an A+ grade doesn't mean a better result. The grading may be favouring high volatility, which is also what causes breakouts.

### Summary rules
1. Run short sessions, ideally under 6h, and avoid leaving bots running overnight.
2. Use 30–39 grids with a step of about 0.6–1.2%.
3. Stop the bot when it holds 6 or more grids of position, or when the price leaves the range. Don't wait for a recovery.
4. Keep leverage at 6× or below.
5. New listings can earn several times more per bot. Use smaller margin on them, because they produce the largest single losses.

---

## 4. Automating the journal via the Binance API

### What Binance offers

| Option | What it provides | Status |
|---|---|---|
| REST endpoint that lists grid bots | — | **None found.** Binance has no public grid-strategy history endpoint, and bots can't be started or stopped through the API. |
| `GET /fapi/v1/userTrades` | Per fill: `orderId`, price, qty, `realizedPnl`, `commission`, exact `time` | **Unverified for bot orders.** Max 7 days per request and 3 months back. On spot, users report that grid-bot fills do *not* show up here. |
| `GET /fapi/v1/allOrders` | Per order: status, prices, qty, created/updated time | Same question. It also drops cancelled orders with no fills after 3 days. |
| `GET /fapi/v1/income` | Funding fees, commissions, realized PnL | Same question. |
| User data stream (WebSocket) `STRATEGY_UPDATE` | Bot created, working, cancelled or expired, with reason codes (e.g. 8002 user cancelled, 8015 position liquidated) | **Documented.** Live only; past events can't be fetched again. |
| User data stream `GRID_UPDATE` | Per grid fill: realized PnL, matched PnL, unmatched qty/fee | Documented but **marked deprecated** |
| CSV export (this file) | Everything except margin, leverage and fill times | **Works today** |

### How to find out which option works for your account
Use a **read-only** API key with no trading permission. Call `GET /fapi/v1/userTrades?symbol=BTWUSDT&orderId=<an order ID from the CSV>` for one recent bot order.
- If the fill comes back, the REST route works and scheduled fetching becomes possible.
- If it returns nothing, bot activity is kept separate and only the WebSocket or CSV routes are left.

### Recommended path

1. **Now: CSV upload in the app.** It works for certain. You export the CSV from Binance and upload it. The importer then:
   - creates new bots and updates the matching existing rows,
   - skips bots that never filled,
   - doesn't create duplicates, because it keys on the strategy ID.

   You would only add notes, plus margin and leverage. Those could be defaults set at upload time, or taken from an existing row.
2. **If the test above succeeds:** a scheduled job, e.g. hourly, fetches new fills from `userTrades`. Once a row exists from a CSV upload, its fill data is filled in automatically, with exact fees, realized PnL and fill times. Bots still need a CSV upload or a manual entry to be created, because fills from the REST endpoints aren't labelled with which bot placed them.
3. **For a fully hands-off setup:** a long-running worker listening to the user data stream. It creates a journal row on `STRATEGY_UPDATE` (NEW) and closes it on CANCELLED/EXPIRED, with fills coming from `ORDER_TRADE_UPDATE`. This needs a process that stays up all the time and renews its listenKey every hour. Anything that happens while the worker is down is lost, so a periodic CSV upload is still needed to fill gaps.

In every option, **margin and leverage** are still unknown. Binance doesn't report a bot's margin through any of these routes. Defaults or a quick edit after import would cover it.

### New journal fields the import would add
| Field | Why |
|---|---|
| `binance_strategy_id` | Avoids duplicates; links the row to Binance |
| `fees` | Actual cost (fees were 39% of net profit here) |
| `volume` | Turnover |
| `buy_fills`, `sell_fills` | Shows how one-sided the activity was |
| `close_price`, `close_reason` (in / above / below range) | The best single predictor of loss |
| `grids_held_at_close`, `inventory_pnl` | Separates grid profit from the loss on the held position |
| `step_pct`, `qty_per_grid` | Settings to compare between bots |
| `status` (closed / stopped flat / never filled) | Covers bots that never filled and bots that stopped without a position |

### Sources
- [Binance forum: futures grid strategy API](https://dev.binance.vision/t/binance-strategy-futures-grid-api/15124)
- [Binance forum: spot grid trade history not in the API](https://dev.binance.vision/t/api-endpoint-for-grid-trading-spot-market-transaction-history/19566)
- [USDⓈ-M user data streams (STRATEGY_UPDATE / GRID_UPDATE)](https://developers.binance.com/en/docs/products/derivatives-trading-usds-futures/user-data-streams)
- [Account Trade List: /fapi/v1/userTrades](https://developers.binance.com/docs/derivatives/usds-margined-futures/trade/rest-api/Account-Trade-List)
- [All Orders: /fapi/v1/allOrders](https://developers.binance.com/docs/derivatives/usds-margined-futures/trade/rest-api/All-Orders)
