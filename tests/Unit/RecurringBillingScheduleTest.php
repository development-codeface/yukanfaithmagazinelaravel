<?php

namespace Tests\Unit;

use App\Support\RecurringBillingSchedule;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class RecurringBillingScheduleTest extends TestCase
{
    public function test_monthly_first_charge_and_renewal_use_signup_date(): void
    {
        $schedule = RecurringBillingSchedule::forStart(CarbonImmutable::parse('2026-12-14 12:00:00', 'UTC'), 'month');
        $this->assertSame('2026-12-21 12:00:00', $schedule['trial_end']->format('Y-m-d H:i:s'));
        $this->assertSame('2027-01-14 12:00:00', $schedule['first_renewal']->format('Y-m-d H:i:s'));
    }

    public function test_annual_and_end_of_month_dates_do_not_overflow(): void
    {
        $annual = RecurringBillingSchedule::forStart(CarbonImmutable::parse('2024-02-29 12:00:00', 'UTC'), 'year');
        $monthly = RecurringBillingSchedule::forStart(CarbonImmutable::parse('2027-01-31 12:00:00', 'UTC'), 'month');
        $this->assertSame('2025-02-28', $annual['first_renewal']->toDateString());
        $this->assertSame('2027-02-28', $monthly['first_renewal']->toDateString());
    }
}
