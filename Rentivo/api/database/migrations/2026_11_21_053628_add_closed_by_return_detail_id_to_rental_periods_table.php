<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Links a rental period to the return line that closed it, so a posted return can be undone and edited.
     */
    public function up(): void
    {
        Schema::table('rental_periods', function (Blueprint $table) {
            $table->foreignId('closed_by_return_detail_id')->nullable()->after('closed_by')
                ->constrained('return_details')->nullOnDelete();
        });

        // Existing returns: invoices already record which return line billed which period.
        $links = DB::table('invoice_details')
            ->join('rental_periods', 'rental_periods.id', '=', 'invoice_details.rental_period_id')
            ->where('rental_periods.end_reason', 'RETURN')
            ->whereNotNull('invoice_details.return_detail_id')
            ->pluck('invoice_details.return_detail_id', 'invoice_details.rental_period_id');

        foreach ($links as $periodId => $returnDetailId) {
            DB::table('rental_periods')->where('id', $periodId)->update(['closed_by_return_detail_id' => $returnDetailId]);
        }
    }

    public function down(): void
    {
        Schema::table('rental_periods', function (Blueprint $table) {
            $table->dropConstrainedForeignId('closed_by_return_detail_id');
        });
    }
};
