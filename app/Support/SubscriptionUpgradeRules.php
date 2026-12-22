<?php

namespace App\Support;

use App\Models\RecurringEnrollment;

class SubscriptionUpgradeRules
{
    public static function allowsAnnualTarget(RecurringEnrollment $source, string $kind, ?string $type): bool
    {
        if ($source->kind === 'founders') return false;
        if ($source->delivery_type === 'digital') return $kind === 'founders' || ($kind === 'magazine' && $type === 'both');
        return $source->delivery_type === 'both' && $kind === 'founders';
    }
}
