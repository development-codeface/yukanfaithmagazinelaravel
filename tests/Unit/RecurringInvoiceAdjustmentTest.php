<?php

namespace Tests\Unit;

use App\Support\RecurringInvoiceAdjustment;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class RecurringInvoiceAdjustmentTest extends TestCase
{
    public function test_adjustment_makes_short_first_period_the_full_price(): void
    {
        $this->assertSame(120, RecurringInvoiceAdjustment::forFirstPeriod(499, 379));
        $this->assertSame(0, RecurringInvoiceAdjustment::forFirstPeriod(499, 499));
    }

    public function test_unexpected_invoice_amount_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        RecurringInvoiceAdjustment::forFirstPeriod(499, 500);
    }
}
