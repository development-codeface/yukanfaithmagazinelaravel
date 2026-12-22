<?php

namespace Tests\Unit;

use App\Models\RecurringEnrollment;
use App\Support\SubscriptionUpgradeRules;
use Tests\TestCase;

class SubscriptionUpgradeRulesTest extends TestCase
{
    public function test_annual_upgrade_paths_follow_plan_order(): void
    {
        $digital = new RecurringEnrollment(['kind' => 'magazine', 'delivery_type' => 'digital']);
        $print = new RecurringEnrollment(['kind' => 'magazine', 'delivery_type' => 'both']);
        $founders = new RecurringEnrollment(['kind' => 'founders']);
        $this->assertTrue(SubscriptionUpgradeRules::allowsAnnualTarget($digital, 'magazine', 'both'));
        $this->assertTrue(SubscriptionUpgradeRules::allowsAnnualTarget($digital, 'founders', null));
        $this->assertTrue(SubscriptionUpgradeRules::allowsAnnualTarget($print, 'founders', null));
        $this->assertFalse(SubscriptionUpgradeRules::allowsAnnualTarget($print, 'magazine', 'digital'));
        $this->assertFalse(SubscriptionUpgradeRules::allowsAnnualTarget($founders, 'magazine', 'both'));
    }
}
