<?php

namespace Database\Seeders;

use App\Models\Addon;
use App\Models\Client;
use App\Models\PricingTier;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Sample pricing tiers and clients for trying out the system.
 * Run: php artisan db:seed --class=SampleDataSeeder   (safe to run again, no duplicates)
 */
class SampleDataSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $tiers = collect([
                ['name' => 'Silver', 'color' => 'gray', 'adjustment_type' => 'fixed', 'direction' => 'discount', 'value' => 10,
                    'description' => 'Regular clients: ₱10 off per bed per day'],
                ['name' => 'Gold', 'color' => 'amber', 'adjustment_type' => 'percent', 'direction' => 'discount', 'value' => 10,
                    'description' => 'Frequent clients: 10% off'],
                ['name' => 'Platinum', 'color' => 'purple', 'adjustment_type' => 'percent', 'direction' => 'discount', 'value' => 15,
                    'description' => 'Partner hotels with yearly contract: 15% off'],
            ])->mapWithKeys(fn ($tier) => [
                $tier['name'] => PricingTier::updateOrCreate(['name' => $tier['name']], [...$tier, 'is_active' => true]),
            ]);

            $clients = [
                [
                    'name' => 'Seaside Grand Hotel', 'tier' => 'Silver',
                    'contact_person' => 'Maria Santos', 'phone' => '0917 123 4567', 'email' => 'purchasing@seasidegrand.example',
                    'notes' => 'Usually books for weekend events.',
                    'payment_terms' => '50% downpayment, balance on delivery',
                    'terms' => "Client is liable for lost or damaged beds at replacement cost.\nCancellation less than 3 days before delivery is charged 20% of the total.",
                    'addresses' => [
                        ['label' => 'Main Hotel', 'address' => '101 Roxas Boulevard, Pasay City, Metro Manila', 'contact_person' => 'Front Office', 'phone' => '02 8123 4567', 'is_default' => true],
                        ['label' => 'Events Pavilion', 'address' => '115 Roxas Boulevard, Pasay City, Metro Manila', 'contact_person' => 'Events Team', 'phone' => '0917 765 4321', 'is_default' => false],
                    ],
                ],
                [
                    'name' => 'Mountain View Resort', 'tier' => 'Gold',
                    'contact_person' => 'Jose Reyes', 'phone' => '0918 222 3344', 'email' => 'operations@mountainview.example',
                    'notes' => 'Peak season: March to May.',
                    'payment_terms' => 'Full payment before delivery',
                    'terms' => "Delivery outside Metro Manila may need 2 days' notice.\nClient is liable for lost or damaged beds at replacement cost.",
                    'addresses' => [
                        ['label' => 'Resort', 'address' => 'Km 5 Aguinaldo Highway, Tagaytay City, Cavite', 'contact_person' => 'Housekeeping', 'phone' => '046 413 0000', 'is_default' => true],
                    ],
                ],
                [
                    'name' => 'Metro Business Inn', 'tier' => 'Platinum',
                    'contact_person' => 'Ana Cruz', 'phone' => '0919 555 6677', 'email' => 'admin@metrobusinessinn.example',
                    'notes' => 'Yearly contract partner.',
                    'payment_terms' => 'Net 30 days',
                    'terms' => "Per yearly service agreement.\nBeds must be returned clean and complete; missing items are billed at cost.",
                    'addresses' => [
                        ['label' => 'Makati Branch', 'address' => '200 Ayala Avenue, Makati City, Metro Manila', 'contact_person' => 'Ana Cruz', 'phone' => '0919 555 6677', 'is_default' => true],
                        ['label' => 'Ortigas Branch', 'address' => '25 ADB Avenue, Ortigas Center, Pasig City', 'contact_person' => 'Leo Garcia', 'phone' => '0920 888 9900', 'is_default' => false],
                        ['label' => 'Warehouse Drop-off', 'address' => '8 Industrial Road, Taguig City', 'contact_person' => 'Receiving', 'phone' => '02 8555 0101', 'is_default' => false],
                    ],
                ],
            ];

            // Extra charges you can add to a quotation (price is a default, editable per quotation).
            $addons = [
                ['name' => 'Delivery Fee', 'charge_type' => 'flat', 'price' => 1500, 'description' => 'Truck delivery to the client location (Metro Manila)'],
                ['name' => 'Pickup Fee', 'charge_type' => 'flat', 'price' => 1500, 'description' => 'Collecting the beds after the rental'],
                ['name' => 'Provincial Delivery', 'charge_type' => 'flat', 'price' => 4500, 'description' => 'Delivery outside Metro Manila'],
                ['name' => 'Setup & Installation', 'charge_type' => 'flat', 'price' => 50, 'description' => 'Per bed: unloading and setting up in rooms (use quantity = number of beds)'],
                ['name' => 'Extra Linen Set', 'charge_type' => 'per_day', 'price' => 25, 'description' => 'Bedsheet, pillowcase and blanket, per set per day'],
                ['name' => 'Rush Delivery', 'charge_type' => 'flat', 'price' => 2000, 'description' => 'Same-day or next-day delivery'],
            ];

            foreach ($addons as $addon) {
                Addon::updateOrCreate(['name' => $addon['name']], [...$addon, 'is_active' => true]);
            }

            foreach ($clients as $data) {
                $client = Client::updateOrCreate(['name' => $data['name']], [
                    'contact_person' => $data['contact_person'],
                    'phone' => $data['phone'],
                    'email' => $data['email'],
                    'notes' => $data['notes'],
                    'payment_terms' => $data['payment_terms'],
                    'terms' => $data['terms'],
                    'pricing_tier_id' => $tiers[$data['tier']]->id,
                    'is_active' => true,
                ]);

                foreach ($data['addresses'] as $address) {
                    $client->addresses()->updateOrCreate(['label' => $address['label']], $address);
                }
            }
        });
    }
}
