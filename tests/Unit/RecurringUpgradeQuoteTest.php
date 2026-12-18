<?php

namespace Tests\Unit;

use App\Support\RecurringUpgradeQuote;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class RecurringUpgradeQuoteTest extends TestCase
{
    public function test_monthly_to_annual_is_paid_now_and_starts_at_the_end_of_the_month(): void
    {
        $start = CarbonImmutable::parse('2026-12-15 00:00:00', 'UTC');
        $end = $start->addMonth();
        $quote = RecurringUpgradeQuote::calculate('month', 'year', 499, 14500, $start, $end, $start->addDays(10));
        $this->assertSame('scheduled', $quote['mode']);
        $this->assertSame(14500, $quote['amount_due_now']);
        $this->assertTrue($quote['effective_at']->equalTo($end));
    }

    public function test_annual_upgrade_charges_the_difference_for_time_remaining(): void
    {
        $start = CarbonImmutable::parse('2026-01-01 00:00:00', 'UTC');
        $end = $start->addDays(360);
        $quote = RecurringUpgradeQuote::calculate('year', 'year', 4900, 14500, $start, $end, $start->addDays(180));
        $this->assertSame('prorated', $quote['mode']);
        $this->assertSame(4800, $quote['amount_due_now']);
    }

    public function test_trial_change_charges_the_full_new_price_and_keeps_the_original_start(): void
    {
        $start = CarbonImmutable::parse('2026-12-15 00:00:00', 'UTC');
        $quote = RecurringUpgradeQuote::calculate('month', 'year', 499, 14500, $start, $start->addMonth(), $start->addDay(), true);
        $this->assertSame('trial_change', $quote['mode']);
        $this->assertSame(14500, $quote['amount_due_now']);
        $this->assertSame(14500, $quote['next_amount']);
        $this->assertTrue($quote['effective_at']->equalTo($start->addDay()));
        $this->assertTrue($quote['period_start']->equalTo($start));
        $this->assertTrue($quote['period_end']->equalTo($start->addYearNoOverflow()));
    }

    public function test_annual_to_monthly_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $start = CarbonImmutable::parse('2026-01-01 00:00:00', 'UTC');
        RecurringUpgradeQuote::calculate('year', 'month', 4900, 2417, $start, $start->addYear(), $start->addDay());
    }

    public function test_monthly_trial_upgrade_ends_on_the_original_monthly_anniversary(): void
    {
        $start = CarbonImmutable::parse('2027-01-31 12:00:00', 'UTC');
        $quote = RecurringUpgradeQuote::calculate('month', 'month', 499, 2417, $start, $start->addMonthNoOverflow(), $start->addDays(2), true);
        $this->assertSame(2417, $quote['amount_due_now']);
        $this->assertSame('2027-02-28 12:00:00', $quote['period_end']->format('Y-m-d H:i:s'));
    }
}
