<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/** Calculates the billing terms for a proposed recurring-plan change. */
class RecurringUpgradeQuote
{
    public static function calculate(
        string $currentInterval,
        string $targetInterval,
        int $currentAmount,
        int $targetAmount,
        CarbonImmutable $periodStart,
        CarbonImmutable $periodEnd,
        CarbonImmutable $now,
        bool $trialing = false,
    ): array {
        if (!in_array($currentInterval, ['month', 'year'], true)
            || !in_array($targetInterval, ['month', 'year'], true)
            || $currentAmount <= 0 || $targetAmount <= 0 || !$periodEnd->greaterThan($periodStart)
            || !$periodEnd->greaterThan($now) || $now->lessThan($periodStart)) {
            throw new InvalidArgumentException('The subscription or requested plan is not eligible for an upgrade.');
        }
        if ($currentInterval === 'year' && $targetInterval !== 'year') {
            throw new InvalidArgumentException('An annual plan cannot be changed to a monthly plan.');
        }

        if ($trialing) {
            return ['mode' => 'trial_change', 'amount_due_now' => $targetAmount, 'next_amount' => $targetAmount,
                'effective_at' => $now, 'period_start' => $periodStart,
                'period_end' => $targetInterval === 'month' ? $periodStart->addMonthNoOverflow() : $periodStart->addYearNoOverflow()];
        }
        if ($currentInterval === 'month' && $targetInterval === 'year') {
            return ['mode' => 'scheduled', 'amount_due_now' => $targetAmount, 'next_amount' => $targetAmount, 'effective_at' => $periodEnd];
        }
        if ($currentInterval !== 'year' || $targetInterval !== 'year' || $targetAmount <= $currentAmount) {
            throw new InvalidArgumentException('The selected plan is not an eligible upgrade.');
        }

        $remaining = $periodEnd->timestamp - $now->timestamp;
        $total = $periodEnd->timestamp - $periodStart->timestamp;
        return ['mode' => 'prorated', 'amount_due_now' => (int) round(($targetAmount - $currentAmount) * $remaining / $total),
            'next_amount' => $targetAmount, 'effective_at' => $now];
    }
}
