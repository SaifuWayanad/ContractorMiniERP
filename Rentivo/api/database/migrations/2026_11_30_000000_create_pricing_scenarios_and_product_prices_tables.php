<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pricing_scenarios', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('product_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('pricing_scenario_id')->constrained('pricing_scenarios');
            $table->decimal('minimum_rental_days', 10, 2)->default(1);
            $table->decimal('minimum_rental_amount', 18, 2)->default(0);
            $table->decimal('addon_amount_per_day', 18, 2)->default(0);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['product_id', 'pricing_scenario_id']);
        });

        // Carry each existing product's single price over as a "Standard" scenario row.
        if (DB::table('products')->exists()) {
            $now = now();
            $standardId = DB::table('pricing_scenarios')->insertGetId([
                'name' => 'Standard', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);

            DB::table('products')->orderBy('id')->each(function ($p) use ($standardId, $now) {
                DB::table('product_prices')->insert([
                    'product_id' => $p->id,
                    'pricing_scenario_id' => $standardId,
                    'minimum_rental_days' => $p->minimum_rental_days,
                    'minimum_rental_amount' => $p->minimum_rental_amount,
                    'addon_amount_per_day' => $p->addon_amount_per_day,
                    'sort_order' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_prices');
        Schema::dropIfExists('pricing_scenarios');
    }
};
