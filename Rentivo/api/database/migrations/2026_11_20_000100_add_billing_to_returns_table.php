<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A return is billed on save: the calculated rental, what was actually charged, and its invoice. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('returns', function (Blueprint $table) {
            $table->decimal('calculated_amount', 18, 2)->nullable()->after('remarks');
            $table->decimal('actual_amount', 18, 2)->nullable()->after('calculated_amount');
            $table->foreignId('invoice_id')->nullable()->after('actual_amount')->constrained('invoices')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('returns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('invoice_id');
            $table->dropColumn(['calculated_amount', 'actual_amount']);
        });
    }
};
