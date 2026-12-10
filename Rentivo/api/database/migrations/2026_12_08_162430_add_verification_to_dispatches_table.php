<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A posted dispatch can be checked and marked verified, recording who did it and when.
     */
    public function up(): void
    {
        Schema::table('dispatches', function (Blueprint $table) {
            $table->boolean('is_verified')->default(false)->after('status');
            $table->foreignId('verified_by')->nullable()->after('posted_by')->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable()->after('posted_at');
        });
    }

    public function down(): void
    {
        Schema::table('dispatches', function (Blueprint $table) {
            $table->dropConstrainedForeignId('verified_by');
            $table->dropColumn(['is_verified', 'verified_at']);
        });
    }
};
