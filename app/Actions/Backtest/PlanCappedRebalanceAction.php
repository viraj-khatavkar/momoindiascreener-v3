<?php

namespace App\Actions\Backtest;

use App\Models\Backtest;

class PlanCappedRebalanceAction
{
    public function __construct(private CalculateTransactionCostsAction $costs) {}

    /**
     * The portfolio value includes cash and frozen holdings. Only positions with a
     * tradable quote enter the plan. Negative quantities are sales.
     *
     * @param  array<string, array{price: float, quantity: int, canBuy: bool}>  $positions
     * @param  array<string, float>|null  $targets  Uncapped targets, or null for plain Equal Weight.
     * @return array<string, int>
     */
    public function execute(Backtest $backtest, float $totalValue, float $availableCash, array $positions, ?array $targets): array
    {
        $values = [];
        foreach ($positions as $symbol => $position) {
            $values[$symbol] = $position['quantity'] * $position['price'];
        }

        // Charges reduce NAV. Reprice the plan until the orders cover their own
        // fees. Whole-share rounding can alternate between two plans, so retain
        // the affordable one if the next estimate falls outside the bounds.
        $fees = 0.0;
        $lower = 0.0;
        $upper = INF;
        $affordableOrders = [];
        do {
            $reserved = $fees;
            $limit = max(0, $totalValue - $reserved) * (float) $backtest->max_stock_weight / 100;
            $limits = $retained = [];
            foreach ($positions as $symbol => $position) {
                $price = $position['price'];
                $capacity = floor(round($limit / $price, 8)) * $price;
                $retained[$symbol] = min($capacity, $values[$symbol]);
                $limits[$symbol] = $position['canBuy'] ? $capacity : $retained[$symbol];
            }

            if ($targets === null) {
                $proceeds = array_sum($values) - array_sum($retained);
                $desired = $this->equalWeight($availableCash, $proceeds, $reserved, $retained, $limits, $values);
            } else {
                // A retained stock without a weighting factor can only be trimmed to the cap.
                $fixed = array_diff_key($retained, $targets);
                $released = array_sum(array_diff_key($values, $targets)) - array_sum($fixed);
                $desired = $fixed + $this->distribute(array_sum($targets) + $released - $reserved, $targets, $limits);
            }

            $orders = [];
            $fees = 0.0;
            foreach ($positions as $symbol => $position) {
                $price = $position['price'];
                $quantity = (int) floor(round($desired[$symbol] / $price, 8)) - $position['quantity'];
                if ($quantity === 0) {
                    continue;
                }

                $orders[$symbol] = $quantity;
                $fees += $this->costs->execute(abs($quantity) * $price, $quantity > 0 ? 'buy' : 'sell', $backtest)['total_charges'];
            }
            $fees = round($fees, 2);
            if ($fees <= $reserved) {
                $affordableOrders = $orders;
                $upper = $reserved;
            } else {
                $lower = $reserved;
            }
        } while ($fees > $lower && $fees < $upper);

        return $affordableOrders;
    }

    /**
     * Ordinary cash goes to new entries first. Split trim proceeds and excess
     * entry budgets equally among selected stocks with remaining capacity.
     *
     * @param  array<string, float>  $retained
     * @param  array<string, float>  $limits
     * @param  array<string, float>  $values
     * @return array<string, float>
     */
    private function equalWeight(float $cash, float $proceeds, float $fees, array $retained, array $limits, array $values): array
    {
        $budget = max(0, $cash + $proceeds - $fees);
        $new = array_keys($values, 0.0);
        $entry = $this->distribute(min($cash, $budget), array_fill_keys($new, 1.0), $limits);
        $room = [];
        foreach ($retained as $symbol => $value) {
            $retained[$symbol] += $entry[$symbol] ?? 0;
            $room[$symbol] = $limits[$symbol] - $retained[$symbol];
        }

        $adds = $this->distribute($budget - array_sum($entry), array_fill_keys(array_keys($room), 1.0), $room);
        foreach ($adds as $symbol => $amount) {
            $retained[$symbol] += $amount;
        }

        return $retained;
    }

    /**
     * Fix every saturated stock, then renormalise the original factors over
     * the remaining stocks. Any budget left when all limits bind stays in cash.
     *
     * @param  array<string, float>  $weights
     * @param  array<string, float>  $limits
     * @return array<string, float>
     */
    private function distribute(float $budget, array $weights, array $limits): array
    {
        $result = array_fill_keys(array_keys($weights), 0.0);
        while ($budget > 0 && ($sum = array_sum($weights)) > 0) {
            $unit = $budget / $sum;
            $saturated = false;
            foreach ($weights as $symbol => $weight) {
                $result[$symbol] = min($unit * $weight, $limits[$symbol]);
                if ($result[$symbol] >= $limits[$symbol]) {
                    $budget -= $result[$symbol];
                    unset($weights[$symbol]);
                    $saturated = true;
                }
            }

            if (! $saturated) {
                break;
            }
        }

        return $result;
    }
}
