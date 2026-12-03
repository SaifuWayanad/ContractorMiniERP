<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            // Which employee paid this expense on the company's behalf (null = company paid directly)
            $table->foreignId('paid_by_employee_id')->nullable()->constrained('employees')->nullOnDelete()->after('work_id');
            // Reimbursement lifecycle: null = not employee-paid, pending/approved/paid/rejected
            $table->string('reimbursement_status', 20)->nullable()->after('paid_by_employee_id');
            // Which salary payment settled this reimbursement (prevents double-processing)
            $table->foreignId('reimbursed_in_salary_payment_id')->nullable()->constrained('salary_payments')->nullOnDelete()->after('reimbursement_status');
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropForeign(['paid_by_employee_id']);
            $table->dropForeign(['reimbursed_in_salary_payment_id']);
            $table->dropColumn(['paid_by_employee_id', 'reimbursement_status', 'reimbursed_in_salary_payment_id']);
        });
    }
};
