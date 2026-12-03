<?php

namespace Database\Seeders;

use App\Models\Location;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Seeds the company's single stock location (Kochi Main Warehouse).
 * Idempotent: rows are matched by code and updated in place.
 *
 * Run: php artisan db:seed --class=MockLocationSeeder
 */
class MockLocationSeeder extends Seeder
{
    /**
     * @var array<int, array{code: string, name: string, location_type: string, address: string, contact_person: string, phone: string}>
     */
    private const LOCATIONS = [
        ['code' => 'WH-KOC', 'name' => 'Kochi Main Warehouse', 'location_type' => 'WAREHOUSE', 'address' => 'Plot 21, Industrial Estate, Kalamassery, Kochi 683104', 'contact_person' => 'Biju Thomas', 'phone' => '9800000101'],
    ];

    public function run(): void
    {
        $createdBy = User::where('email', 'admin@rentivo.com')->value('id');

        foreach (self::LOCATIONS as $location) {
            Location::updateOrCreate(
                ['code' => $location['code']],
                [
                    ...$location,
                    'email' => strtolower($location['code']).'@example.com',
                    'is_active' => true,
                    'created_by' => $createdBy,
                ],
            );
        }

        $this->command?->info(count(self::LOCATIONS).' mock locations seeded.');
    }
}
