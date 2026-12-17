<?php

namespace Tests\Feature;

use App\Models\RecurringEnrollment;
use App\Models\RecurringPayment;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PrepaidFoundersAccessTest extends TestCase
{
    public function test_prepaid_access_requires_payment_and_only_starts_on_the_scheduled_date(): void
    {
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('email'); $t->string('password'); $t->timestamps(); });
        Schema::create('plans', function (Blueprint $t) { $t->id(); });
        (require database_path('migrations/2026_12_14_000002_create_recurring_enrollments_table.php'))->up();
        $user = User::create(['name' => 'Reader', 'email' => 'reader@example.com', 'password' => 'password']);
        $enrollment = RecurringEnrollment::create(['user_id' => $user->id, 'kind' => 'founders', 'interval' => 'year',
            'amount_minor' => 14900, 'currency' => 'usd', 'status' => 'prepaid', 'starts_at' => now()->addDays(3), 'period_ends_at' => now()->addYear()]);
        $this->assertFalse($user->activeFoundersEnrollments()->exists());
        RecurringPayment::create(['recurring_enrollment_id' => $enrollment->id, 'stripe_invoice_id' => 'in_prepaid',
            'amount_minor' => 14900, 'currency' => 'usd', 'paid_at' => now()]);
        $this->assertFalse($user->activeFoundersEnrollments()->exists());
        $this->travel(4)->days();
        $this->assertTrue($user->activeFoundersEnrollments()->exists());
        $this->travel(2)->years();
        $this->assertFalse($user->activeFoundersEnrollments()->exists());
    }
}
