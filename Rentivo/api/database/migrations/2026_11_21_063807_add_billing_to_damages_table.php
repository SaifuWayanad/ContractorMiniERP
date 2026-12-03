<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Damages now work like returns: rental stops and is billed, plus a typed damage charge per item.
     */
    public function up(): void
    {
        Schema::table('damages', function (Blueprint $table) {
            $table->foreignId('warehouse_location_id')->nullable()->after('project_id')->constrained('locations')->nullOnDelete();
            $table->decimal('rental_amount', 14, 2)->nullable()->after('remarks');
            $table->decimal('damage_amount', 14, 2)->nullable()->after('rental_amount');
            $table->decimal('total_amount', 14, 2)->nullable()->after('damage_amount');
            $table->foreignId('invoice_id')->nullable()->after('total_amount')->constrained('invoices')->nullOnDelete();
        });

        Schema::table('damage_details', function (Blueprint $table) {
            $table->decimal('rental_amount', 14, 2)->nullable()->after('estimated_repair_cost');
            $table->decimal('damage_amount', 14, 2)->default(0)->after('rental_amount');
        });

        Schema::table('rental_periods', function (Blueprint $table) {
            $table->foreignId('closed_by_damage_detail_id')->nullable()->after('closed_by_return_detail_id')
                ->constrained('damage_details')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('rental_periods', function (Blueprint $table) {
            $table->dropConstrainedForeignId('closed_by_damage_detail_id');
        });
        Schema::table('damage_details', function (Blueprint $table) {
            $table->dropColumn(['rental_amount', 'damage_amount']);
        });
        Schema::table('damages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('invoice_id');
            $table->dropConstrainedForeignId('warehouse_location_id');
            $table->dropColumn(['rental_amount', 'damage_amount', 'total_amount']);
        });
    }
};
