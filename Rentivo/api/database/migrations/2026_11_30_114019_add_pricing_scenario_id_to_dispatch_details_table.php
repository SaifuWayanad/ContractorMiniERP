<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The pricing scenario a dispatch line's rates were taken from.
     */
    public function up(): void
    {
        Schema::table('dispatch_details', function (Blueprint $table) {
            $table->foreignId('pricing_scenario_id')->nullable()->after('product_id')->constrained('pricing_scenarios')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('dispatch_details', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pricing_scenario_id');
        });
    }
};
