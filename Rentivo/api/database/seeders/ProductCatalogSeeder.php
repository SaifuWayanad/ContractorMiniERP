<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Imports categories and products from data/construction_equipment_rental_products.csv.
 * Idempotent: rows are matched by code and updated in place.
 *
 * Run: php artisan db:seed --class=ProductCatalogSeeder
 */
class ProductCatalogSeeder extends Seeder
{
    private const CSV_PATH = __DIR__.'/../../../data/construction_equipment_rental_products.csv';

    public function run(): void
    {
        $rows = $this->readCsv(self::CSV_PATH);
        $createdBy = User::where('email', 'admin@rentivo.com')->value('id');

        DB::transaction(function () use ($rows, $createdBy) {
            $categoryIds = [];

            foreach ($rows as $row) {
                $categoryName = trim($row['Category']);
                $productCode = trim($row['Product Code']);
                $categoryCode = strtok($productCode, '-');

                $categoryIds[$categoryName] ??= Category::updateOrCreate(
                    ['code' => $categoryCode],
                    ['name' => $categoryName, 'is_active' => true, 'created_by' => $createdBy],
                )->id;

                Product::updateOrCreate(
                    ['code' => $productCode],
                    [
                        'category_id' => $categoryIds[$categoryName],
                        'name' => trim($row['Product Name']),
                        'unit_of_measure' => trim($row['Rental Unit']),
                        'tracking_method' => 'QUANTITY',
                        'minimum_rental_days' => (float) $row['Minimum Rental Days'],
                        'minimum_rental_amount' => (float) $row['Minimum Rental Amount (INR)'],
                        'addon_amount_per_day' => (float) $row['Additional Day Charge (INR)'],
                        'is_active' => true,
                        'created_by' => $createdBy,
                    ],
                );
            }

            $this->command?->info(count($categoryIds).' categories and '.count($rows).' products imported.');
        });
    }

    private function readCsv(string $path): array
    {
        if (! is_readable($path)) {
            throw new RuntimeException("CSV not found: {$path}");
        }

        $handle = fopen($path, 'r');
        $header = fgetcsv($handle, escape: '');
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);

        $rows = [];
        while (($values = fgetcsv($handle, escape: '')) !== false) {
            if ($values === [null]) {
                continue;
            }
            $rows[] = array_combine($header, $values);
        }
        fclose($handle);

        return $rows;
    }
}
