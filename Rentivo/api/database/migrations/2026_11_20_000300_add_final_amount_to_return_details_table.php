<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What was actually charged for each returned line (null = the calculated rental). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('return_details', function (Blueprint $table) {
            $table->decimal('final_amount', 18, 2)->nullable()->after('remarks');
        });
    }

    public function down(): void
    {
        Schema::table('return_details', function (Blueprint $table) {
            $table->dropColumn('final_amount');
        });
    }
};
