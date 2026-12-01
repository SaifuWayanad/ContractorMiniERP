<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Vehicles no longer have a MAINTENANCE status; existing ones become ACTIVE. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('vehicles')->where('status', 'MAINTENANCE')->update(['status' => 'ACTIVE']);
    }

    public function down(): void
    {
        //
    }
};
