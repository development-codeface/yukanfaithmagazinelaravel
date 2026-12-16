<?php

namespace App\Support;

use InvalidArgumentException;

class RecurringInvoiceAdjustment
{
    /** Calculate the additional amount needed to make a shortened first period a full-price period. */
    public static function forFirstPeriod(int $fullAmountMinor, int $proratedAmountMinor): int
    {
        if ($fullAmountMinor <= 0 || $proratedAmountMinor < 0 || $proratedAmountMinor > $fullAmountMinor) {
            throw new InvalidArgumentException('Unexpected first-period invoice amount.');
        }

        return $fullAmountMinor - $proratedAmountMinor;
    }
}
