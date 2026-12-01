<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Vehicle and operator are typed in on the dispatch instead of picked from masters.
     */
    public function up(): void
    {
        Schema::table('dispatches', function (Blueprint $table) {
            $table->string('vehicle_number', 50)->nullable()->after('dispatch_date');
            $table->string('operator_name')->nullable()->after('vehicle_number');
            $table->string('operator_phone', 30)->nullable()->after('operator_name');
        });

        DB::table('dispatches')->whereNotNull('vehicle_id')->orWhereNotNull('operator_id')->orderBy('id')->each(function ($dispatch) {
            $vehicle = $dispatch->vehicle_id ? DB::table('vehicles')->find($dispatch->vehicle_id) : null;
            $operator = $dispatch->operator_id ? DB::table('operators')->find($dispatch->operator_id) : null;

            DB::table('dispatches')->where('id', $dispatch->id)->update([
                'vehicle_number' => $vehicle?->registration_number,
                'operator_name' => $operator?->name,
                'operator_phone' => $operator?->phone,
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('dispatches', function (Blueprint $table) {
            $table->dropColumn(['vehicle_number', 'operator_name', 'operator_phone']);
        });
    }
};
