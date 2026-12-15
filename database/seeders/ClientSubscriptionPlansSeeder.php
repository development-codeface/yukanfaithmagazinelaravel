<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ClientSubscriptionPlansSeeder extends Seeder
{
    public function run(): void
    {
        $offerings = [
            ['key' => 'b824a789-21b9-47a2-aac8-53b4324543d1', 'name' => 'Digital', 'format' => 'digital', 'monthly' => '4.99', 'annual' => '49.00', 'description' => '<ul><li>Six new digital issues a year and the digital archive.</li><li>Author videos, links and bonus content in select stories.</li></ul>'],
            ['key' => 'dca15da1-53c5-40da-8779-472c370d8b6e', 'name' => 'Print + Digital', 'format' => 'both', 'monthly' => '24.17', 'annual' => '145.00', 'description' => '<ul><li>All digital benefits and six print issues delivered every other month.</li><li>Standard U.S. shipping included. Contact us for an international shipping quote before ordering.</li></ul>'],
        ];
        DB::transaction(function () use ($offerings) {
            foreach ($offerings as $offering) {
                foreach (['months' => 'monthly', 'years' => 'annual'] as $period => $priceKey) {
                    $price = $offering[$priceKey];
                    $type = $offering['format'];
                    $attributes = [
                        'name' => $offering['name'], 'duration' => 1,
                        'price' => $price, 'digital_price' => $type === 'digital' ? $price : null,
                        'both_price' => $type === 'both' ? $price : null, 'print_enabled' => $type === 'both',
                        'description' => strip_tags($offering['description']),
                        'format_content' => [$type => ['description' => $offering['description']]],
                        'support_amount' => 0, 'status' => 1,
                    ];
                    if (Schema::hasColumn('plans', 'duration_days')) $attributes['duration_days'] = $period === 'months' ? 30 : 365;
                    if (Schema::hasColumn('plans', 'is_active')) $attributes['is_active'] = 1;
                    Plan::firstOrCreate(['offering_key' => $offering['key'], 'duration_type' => $period], $attributes);
                }
            }
        });
    }
}
