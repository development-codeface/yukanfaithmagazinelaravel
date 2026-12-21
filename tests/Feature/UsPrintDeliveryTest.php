<?php

namespace Tests\Feature;

use App\Support\PrintDelivery;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class UsPrintDeliveryTest extends TestCase
{
    public function test_us_delivery_keeps_email_and_rejects_other_countries(): void
    {
        $address = ['name' => 'Reader', 'email' => 'reader@example.com', 'phone' => '5551234567',
            'line1' => '12 Main St', 'line2' => null, 'city' => 'Austin', 'state' => 'TX',
            'postal_code' => '78701', 'country' => 'US'];
        $this->assertEquals($address, PrintDelivery::address($address, true));
        $this->expectException(ValidationException::class);
        PrintDelivery::address(array_replace($address, ['country' => 'CA']), true);
    }

    public function test_us_delivery_rejects_invalid_state_and_zip(): void
    {
        $address = ['name' => 'Reader', 'phone' => '5551234567', 'line1' => '12 Main St',
            'city' => 'Austin', 'state' => 'XX', 'postal_code' => 'ABC', 'country' => 'US'];
        try {
            PrintDelivery::address($address, true);
            $this->fail('Invalid state and ZIP were accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('delivery_address.state', $e->errors());
            $this->assertArrayHasKey('delivery_address.postal_code', $e->errors());
        }
    }
}
