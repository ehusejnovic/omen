export type GridMode = "normal" | "long" | "short";

export type GridStrategy = "swing" | "volatile";

export type GridGrade = "A+" | "A" | "B+" | "B" | "C+" | "C";

export type TradeSource = "scanner" | "manual";

export type EntryTrigger = "immediate" | "below" | "above";

export type GridScan = {
    id: number;
    symbols_scanned: number;
    suggestions_count: number;
    spacing_multiplier: number | null;
    range_horizon_days: number | null;
    started_at: string;
    finished_at: string | null;
};

export type GridSuggestion = {
    id: number;
    symbol: string;
    is_tradfi: boolean;
    mode: GridMode;
    grade: GridGrade;
    score: number;
    last_price: number;
    lower_price: number;
    upper_price: number;
    range_width_pct: number;
    grid_count: number;
    grid_type: "arithmetic" | "geometric";
    grid_spacing_pct: number;
    profit_per_grid_pct: number;
    leverage: number;
    margin_allocation_pct: number;
    margin: number;
    notional_per_grid: number;
    trailing_up: boolean;
    trailing_down: boolean;
    trailing_limit_price: number | null;
    below_min_notional: boolean;
    entry_trigger: EntryTrigger;
    entry_trigger_price: number | null;
    take_profit_pnl_pct: number;
    take_profit_usdt: number;
    stop_loss_pnl_pct: number;
    stop_loss_usdt: number;
    estimated_daily_roi_pct: number;
    quote_volume_24h: number;
    price_change_24h_pct: number;
    funding_rate_pct: number;
    metrics: {
        daily_volatility_pct: number;
        atr_pct: number;
        adx_4h: number;
        efficiency_ratio: number;
        rsi_1h: number;
        trend_signal: number;
        drift_per_day_pct: number;
        crossings_per_day: number;
        range_horizon_days?: number;
        daily_trend?: "bearish" | "bullish" | "neutral" | null;
        daily_ema20_slope_pct?: number | null;
        daily_close_vs_ema20_pct?: number | null;
        daily_return_30d_pct?: number | null;
        support: number;
        resistance: number;
        ema20_4h: number;
        ema50_4h: number;
        breakout_down_price: number;
        breakout_up_price: number;
        tick_size: number;
        min_notional: number;
        btc_beta?: number | null;
        btc_correlation?: number | null;
        btc_shock_beta_down?: number | null;
        btc_shock_beta_up?: number | null;
        btc_shock_hours_down?: number | null;
        btc_shock_hours_up?: number | null;
        btc_shock_pct?: number | null;
        btc_shock_move_pct?: number | null;
        btc_shock_loss_pct?: number | null;
        runtime_minutes?: number;
        runtime_roi_pct?: number;
        start_price?: number;
        fair_value?: number;
        daily_atr_pct?: number | null;
        day_range_pct?: number;
        day_low?: number;
        day_high?: number;
        box_low?: number;
        box_high?: number;
        box_ratio?: number;
        contraction_ratio?: number;
        runtime_sigma_pct?: number;
        crossings?: number;
        lean_signal?: number;
        score_breakdown: Record<string, number>;
    };
    reasons: string[];
};

export type CloseReason = "in_range" | "above_range" | "below_range";

export type GridTrade = {
    id: number;
    symbol: string;
    mode: GridMode;
    source: TradeSource;
    binance_strategy_id: string | null;
    suggested_grade: GridGrade | null;
    margin: number;
    leverage: number;
    lower_price: number | null;
    upper_price: number | null;
    grid_count: number | null;
    trailing_up: boolean;
    trailing_down: boolean;
    range_horizon_days: number | null;
    matched_trades: number;
    matched_profit: number | null;
    buy_fills: number | null;
    sell_fills: number | null;
    volume: number | null;
    fees: number | null;
    pnl: number | null;
    close_price: number | null;
    close_reason: CloseReason | null;
    grids_held_at_close: number | null;
    roi_pct: number | null;
    started_at: string;
    ended_at: string | null;
    duration_seconds: number;
    notes: string | null;
};

export type TradeSummaryItem = {
    id: number;
    symbol: string;
    pnl: number;
    roi_pct: number;
};

export type AnalyticsSummary = {
    total_trades: number;
    running_trades: number;
    closed_trades: number;
    total_pnl: number;
    wins: number;
    losses: number;
    win_rate_pct: number | null;
    gross_profit: number;
    gross_loss: number;
    profit_factor: number | null;
    average_win: number | null;
    average_loss: number | null;
    expectancy: number | null;
    average_roi_pct: number | null;
    daily_return_pct: number | null;
    max_drawdown: number;
    longest_win_streak: number;
    longest_loss_streak: number;
    best_trade: TradeSummaryItem | null;
    worst_trade: TradeSummaryItem | null;
    total_matched_trades: number;
    average_duration_seconds: number | null;
};

export type PnlBreakdown = {
    trades: number;
    profitable: number;
    pnl: number;
    matched_profit: number;
    position_pnl: number;
    unsplit_trades: number;
    unsplit_pnl: number;
};

export type AnalyticsRow = {
    label: string;
    trades: number;
    closed_with_pnl: number;
    total_pnl: number;
    win_rate_pct: number | null;
    average_roi_pct: number | null;
    profit_factor: number | null;
    matched_per_day: number | null;
};

export type AnalyticsBreakdowns = Record<
    "grade" | "source" | "leverage" | "horizon" | "duration" | "mode",
    AnalyticsRow[]
>;

export type PortfolioExposure = {
    btc_shock_pct: number | null;
    net_beta_exposure: number;
    down_shock_pnl: number;
    up_shock_pnl: number;
    worst_shock_pnl: number;
    worst_shock_pct_of_margin: number | null;
    exceeds_limit: boolean;
    measured_trades: number;
    unmeasured_symbols: string[];
    betas: Record<number, number>;
};
