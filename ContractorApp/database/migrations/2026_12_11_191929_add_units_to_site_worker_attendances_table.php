<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_worker_attendances', function (Blueprint $table): void {
            // Numeric day-units: 0=absent, 0.5=half, 1=full day, 1.5=one-and-half, 2=double shift
            $table->decimal('units', 4, 2)->nullable()->after('status');
        });

        // Back-fill units from existing status values
        DB::statement("UPDATE site_worker_attendances SET units = CASE status WHEN 'full' THEN 1 WHEN 'half' THEN 0.5 ELSE 0 END WHERE units IS NULL");
    }

    public function down(): void
    {
        Schema::table('site_worker_attendances', function (Blueprint $table): void {
            $table->dropColumn('units');
        });
    }
};
