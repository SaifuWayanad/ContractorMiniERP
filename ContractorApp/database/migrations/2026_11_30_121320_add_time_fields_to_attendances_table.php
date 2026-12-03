<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->time('start_time')->nullable()->after('evening_status');
            $table->time('end_time')->nullable()->after('start_time');
            $table->unsignedSmallInteger('total_minutes')->nullable()->after('end_time')->comment('Total working minutes (computed from start/end time)');
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropColumn(['start_time', 'end_time', 'total_minutes']);
        });
    }
};
