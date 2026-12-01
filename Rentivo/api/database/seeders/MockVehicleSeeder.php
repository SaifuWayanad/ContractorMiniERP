<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Seeder;

/**
 * Seeds fictional delivery vehicles for demo/testing.
 * Idempotent: rows are matched by registration number and updated in place.
 *
 * Run: php artisan db:seed --class=MockVehicleSeeder
 */
class MockVehicleSeeder extends Seeder
{
    /**
     * @var array<int, array{registration_number: string, vehicle_type: string, make_model: string, capacity: string, status: string, notes: string}>
     */
    private const VEHICLES = [
        ['registration_number' => 'KL-07-ZZ-0001', 'vehicle_type' => 'Light Goods Vehicle', 'make_model' => 'Tata Ace Gold', 'capacity' => '750 kg', 'status' => 'ACTIVE', 'notes' => 'Small tools and short city runs'],
        ['registration_number' => 'KL-07-ZZ-0002', 'vehicle_type' => 'Pickup Truck', 'make_model' => 'Mahindra Bolero Pik-Up', 'capacity' => '1.5 ton', 'status' => 'ACTIVE', 'notes' => 'Mixers, generators, ladders'],
        ['registration_number' => 'KL-07-ZZ-0003', 'vehicle_type' => 'Medium Truck', 'make_model' => 'Eicher Pro 2049', 'capacity' => '5 ton', 'status' => 'ACTIVE', 'notes' => 'Scaffolding and shuttering loads'],
        ['registration_number' => 'KL-11-ZZ-0004', 'vehicle_type' => 'Medium Truck', 'make_model' => 'Tata 1109g LPT', 'capacity' => '7 ton', 'status' => 'ACTIVE', 'notes' => 'Based at Kozhikode warehouse'],
        ['registration_number' => 'KL-07-ZZ-0005', 'vehicle_type' => 'Low-bed Trailer', 'make_model' => 'Ashok Leyland 2518 with trailer', 'capacity' => '25 ton', 'status' => 'ACTIVE', 'notes' => 'Excavator and backhoe transport'],
        ['registration_number' => 'KL-01-ZZ-0006', 'vehicle_type' => 'Pickup Truck', 'make_model' => 'Tata Yodha', 'capacity' => '1.7 ton', 'status' => 'ACTIVE', 'notes' => null],
    ];

    public function run(): void
    {
        $createdBy = User::where('email', 'admin@rentivo.com')->value('id');

        foreach (self::VEHICLES as $vehicle) {
            Vehicle::updateOrCreate(
                ['registration_number' => $vehicle['registration_number']],
                [
                    ...$vehicle,
                    'notes' => $vehicle['notes'].' (mock data)',
                    'is_active' => true,
                    'created_by' => $createdBy,
                ],
            );
        }

        $this->command?->info(count(self::VEHICLES).' mock vehicles seeded.');
    }
}
