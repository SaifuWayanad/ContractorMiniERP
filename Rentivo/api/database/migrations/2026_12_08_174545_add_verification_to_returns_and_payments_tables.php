<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Posted returns and receipts can be checked and marked verified, like dispatches.
     */
    public function up(): void
    {
        foreach (['returns', 'payments'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->boolean('is_verified')->default(false)->after('status');
                $table->foreignId('verified_by')->nullable()->after('posted_by')->constrained('users')->nullOnDelete();
                $table->timestamp('verified_at')->nullable()->after('posted_at');
            });
        }
    }

    public function down(): void
    {
        foreach (['returns', 'payments'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropConstrainedForeignId('verified_by');
                $table->dropColumn(['is_verified', 'verified_at']);
            });
        }
    }
};
