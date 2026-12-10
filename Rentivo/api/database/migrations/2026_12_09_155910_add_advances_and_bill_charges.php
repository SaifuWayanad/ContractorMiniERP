<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Advances taken at dispatch (kept as receipts linked to the dispatch), the advance adjusted
     * on a return's bill, freight / loading charges on a return, and a G-Pay number for the bill.
     */
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('dispatch_id')->nullable()->after('project_id')->constrained('dispatches')->nullOnDelete();
            $table->foreignId('return_id')->nullable()->after('dispatch_id')->constrained('returns')->nullOnDelete();
        });

        Schema::table('returns', function (Blueprint $table) {
            $table->decimal('freight_amount', 12, 2)->default(0)->after('actual_amount');
            $table->decimal('loading_amount', 12, 2)->default(0)->after('freight_amount');
            $table->decimal('advance_adjusted', 12, 2)->default(0)->after('loading_amount');
        });

        Schema::table('company_profile', function (Blueprint $table) {
            $table->string('gpay_number', 50)->nullable()->after('phone');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('return_id');
            $table->dropConstrainedForeignId('dispatch_id');
        });

        Schema::table('returns', function (Blueprint $table) {
            $table->dropColumn(['freight_amount', 'loading_amount', 'advance_adjusted']);
        });

        Schema::table('company_profile', function (Blueprint $table) {
            $table->dropColumn('gpay_number');
        });
    }
};
