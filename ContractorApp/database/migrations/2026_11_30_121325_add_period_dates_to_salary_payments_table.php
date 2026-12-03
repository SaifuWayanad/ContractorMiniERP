<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('salary_payments', function (Blueprint $table) {
            // Explicit start/end of the salary period (supports joining-date-based cycles)
            // Nullable so existing calendar-month records remain valid
            $table->date('period_start')->nullable()->after('period_year');
            $table->date('period_end')->nullable()->after('period_start');
            // Deductions and adjustments breakdown
            $table->decimal('base_amount', 12, 2)->nullable()->after('amount')->comment('Gross salary before deductions');
            $table->decimal('deductions', 12, 2)->nullable()->default(0)->after('base_amount');
            $table->decimal('reimbursements', 12, 2)->nullable()->default(0)->after('deductions')->comment('Approved employee expense reimbursements included');
            $table->text('calculation_notes')->nullable()->after('notes');
        });
    }

    public function down(): void
    {
        Schema::table('salary_payments', function (Blueprint $table) {
            $table->dropColumn(['period_start', 'period_end', 'base_amount', 'deductions', 'reimbursements', 'calculation_notes']);
        });
    }
};
