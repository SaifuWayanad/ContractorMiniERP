<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Seeds 10 fictional individual customers for demo/testing.
 * Idempotent: rows are matched by code and updated in place.
 *
 * Run: php artisan db:seed --class=MockCustomerSeeder
 */
class MockCustomerSeeder extends Seeder
{
    /**
     * @var array<int, array{name: string, phone: string, address: string, area: string, pincode: string, credit_limit: int, payment_terms: string}>
     */
    private const CUSTOMERS = [
        ['name' => 'Arjun Menon', 'phone' => '9800000001', 'address' => '12/4 Temple Road', 'area' => 'Edappally, Kochi', 'pincode' => '682024', 'credit_limit' => 50000, 'payment_terms' => 'Net 15'],
        ['name' => 'Priya Nair', 'phone' => '9800000002', 'address' => 'Flat 3B, Green Residency', 'area' => 'Kakkanad, Kochi', 'pincode' => '682030', 'credit_limit' => 25000, 'payment_terms' => 'Cash'],
        ['name' => 'Mohammed Rafeeq', 'phone' => '9800000003', 'address' => '45 Market Street', 'area' => 'Palayam, Kozhikode', 'pincode' => '673002', 'credit_limit' => 75000, 'payment_terms' => 'Net 30'],
        ['name' => 'Suresh Kumar', 'phone' => '9800000004', 'address' => '8 Gandhi Nagar', 'area' => 'Kowdiar, Thiruvananthapuram', 'pincode' => '695003', 'credit_limit' => 40000, 'payment_terms' => 'Net 15'],
        ['name' => 'Anitha Joseph', 'phone' => '9800000005', 'address' => '22 Church Lane', 'area' => 'Thrissur Town', 'pincode' => '680001', 'credit_limit' => 20000, 'payment_terms' => 'Cash'],
        ['name' => 'Vishnu Prasad', 'phone' => '9800000006', 'address' => '67 MG Road', 'area' => 'Ernakulam South', 'pincode' => '682016', 'credit_limit' => 100000, 'payment_terms' => 'Net 30'],
        ['name' => 'Fathima Beevi', 'phone' => '9800000007', 'address' => '5 Beach Road', 'area' => 'Kollam', 'pincode' => '691001', 'credit_limit' => 30000, 'payment_terms' => 'Net 7'],
        ['name' => 'Thomas Varghese', 'phone' => '9800000008', 'address' => '19 Hill View', 'area' => 'Kottayam', 'pincode' => '686001', 'credit_limit' => 60000, 'payment_terms' => 'Net 15'],
        ['name' => 'Lakshmi Devi', 'phone' => '9800000009', 'address' => '31 Station Road', 'area' => 'Palakkad', 'pincode' => '678001', 'credit_limit' => 15000, 'payment_terms' => 'Cash'],
        ['name' => 'Rahul Krishnan', 'phone' => '9800000010', 'address' => '14 Lake View Colony', 'area' => 'Alappuzha', 'pincode' => '688001', 'credit_limit' => 45000, 'payment_terms' => 'Net 7'],
    ];

    public function run(): void
    {
        $createdBy = User::where('email', 'admin@rentivo.com')->value('id');

        foreach (self::CUSTOMERS as $index => $customer) {
            $code = sprintf('CUST-%03d', $index + 1);
            $emailLocalPart = strtolower(str_replace(' ', '.', $customer['name']));

            Customer::updateOrCreate(
                ['code' => $code],
                [
                    'name' => $customer['name'],
                    'contact_person' => $customer['name'],
                    'phone' => $customer['phone'],
                    'email' => "{$emailLocalPart}@example.com",
                    'billing_address' => $customer['address'],
                    'area' => $customer['area'],
                    'pincode' => $customer['pincode'],
                    'credit_limit' => $customer['credit_limit'],
                    'payment_terms' => $customer['payment_terms'],
                    'status' => 'ACTIVE',
                    'notes' => 'Mock customer (demo data)',
                    'created_by' => $createdBy,
                ],
            );
        }

        $this->command?->info(count(self::CUSTOMERS).' mock customers seeded.');
    }
}
