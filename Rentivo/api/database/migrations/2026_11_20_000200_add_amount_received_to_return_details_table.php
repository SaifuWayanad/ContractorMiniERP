<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Money received against each returned line; the lines add up to the payment taken on the return. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('return_details', function (Blueprint $table) {
            $table->decimal('amount_received', 18, 2)->default(0)->after('remarks');
        });
    }

    public function down(): void
    {
        Schema::table('return_details', function (Blueprint $table) {
            $table->dropColumn('amount_received');
        });
    }
};
