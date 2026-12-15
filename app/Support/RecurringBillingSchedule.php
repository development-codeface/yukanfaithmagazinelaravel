<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

class RecurringBillingSchedule
{
    public static function forStart(CarbonImmutable $start, string $interval): array
    {
        if (!in_array($interval, ['month', 'year'], true)) {
            throw new InvalidArgumentException('Unsupported billing interval.');
        }

        return [
            'trial_end' => $start->addDays(7),
            'first_renewal' => $interval === 'month' ? $start->addMonthNoOverflow() : $start->addYearNoOverflow(),
        ];
    }
}
