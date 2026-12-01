<?php

namespace Database\Seeders;

use App\Models\Operator;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Seeds fictional vehicle operators (drivers) for demo/testing.
 * Idempotent: rows are matched by license number and updated in place.
 *
 * Run: php artisan db:seed --class=MockOperatorSeeder
 */
class MockOperatorSeeder extends Seeder
{
    /**
     * @var array<int, array{name: string, phone: string, license_number: string, license_expiry: string, status: string, notes: string}>
     */
    private const OPERATORS = [
        ['name' => 'Rajesh Pillai', 'phone' => '9800000201', 'license_number' => 'KL07 20120000001', 'license_expiry' => '2032-03-15', 'status' => 'ACTIVE', 'notes' => 'Heavy vehicle licence; drives low-bed trailer'],
        ['name' => 'Saji Mathew', 'phone' => '9800000202', 'license_number' => 'KL07 20150000002', 'license_expiry' => '2030-08-01', 'status' => 'ACTIVE', 'notes' => 'Medium trucks, Kochi routes'],
        ['name' => 'Abdul Nazar', 'phone' => '9800000203', 'license_number' => 'KL11 20140000003', 'license_expiry' => '2029-11-20', 'status' => 'ACTIVE', 'notes' => 'Based at Kozhikode warehouse'],
        ['name' => 'Binu Chandran', 'phone' => '9800000204', 'license_number' => 'KL07 20180000004', 'license_expiry' => '2026-12-31', 'status' => 'ACTIVE', 'notes' => 'Licence renewal due soon'],
        ['name' => 'Sreejith R', 'phone' => '9800000205', 'license_number' => 'KL01 20190000005', 'license_expiry' => '2031-05-10', 'status' => 'ACTIVE', 'notes' => 'Light goods vehicle, Thiruvananthapuram'],
        ['name' => 'Joseph Antony', 'phone' => '9800000206', 'license_number' => 'KL08 20100000006', 'license_expiry' => '2028-02-28', 'status' => 'INACTIVE', 'notes' => 'On extended leave'],
    ];

    public function run(): void
    {
        $createdBy = User::where('email', 'admin@rentivo.com')->value('id');

        foreach (self::OPERATORS as $operator) {
            Operator::updateOrCreate(
                ['license_number' => $operator['license_number']],
                [
                    ...$operator,
                    'notes' => $operator['notes'].' (mock data)',
                    'is_active' => $operator['status'] === 'ACTIVE',
                    'created_by' => $createdBy,
                ],
            );
        }

        $this->command?->info(count(self::OPERATORS).' mock operators seeded.');
    }
}
