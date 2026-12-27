export interface LiquidityPoint {
    date: string;
    cutoff: number | null;
    effective: number | null;
    qualifying: number;
    universe: number;
}

export interface BacktestDailySnapshot {
    id: number;
    backtest_id: number;
    date: string;
    nav: number;
    portfolio_value: number;
    cash: number;
    total_value: number;
    holdings_count: number;
    liquidity: LiquidityPoint | null;
}
