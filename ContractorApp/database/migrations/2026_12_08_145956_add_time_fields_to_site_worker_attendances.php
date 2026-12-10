<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_worker_attendances', function (Blueprint $table) {
            $table->foreignId('project_id')->nullable()->change();
            $table->time('morning_start')->nullable()->after('status');
            $table->time('morning_end')->nullable()->after('morning_start');
            $table->time('evening_start')->nullable()->after('morning_end');
            $table->time('evening_end')->nullable()->after('evening_start');
        });
    }

    public function down(): void
    {
        Schema::table('site_worker_attendances', function (Blueprint $table) {
            $table->dropColumn(['morning_start', 'morning_end', 'evening_start', 'evening_end']);
            $table->foreignId('project_id')->nullable(false)->change();
        });
    }
};
