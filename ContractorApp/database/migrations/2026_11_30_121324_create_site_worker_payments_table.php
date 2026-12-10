<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_worker_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contractor_id')->constrained('contractors')->cascadeOnDelete();
            $table->foreignId('site_worker_id')->constrained('site_workers')->cascadeOnDelete();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->unsignedSmallInteger('full_days')->default(0);
            $table->unsignedSmallInteger('half_days')->default(0);
            $table->unsignedSmallInteger('absent_days')->default(0);
            $table->decimal('daily_rate', 10, 2);
            $table->decimal('total_amount', 12, 2);
            // pending / paid
            $table->string('status', 20)->default('pending');
            $table->date('payment_date')->nullable();
            $table->string('payment_method', 60)->nullable();
            $table->string('reference_number', 80)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            // One payment record per worker per period (prevents duplicates)
            $table->unique(['site_worker_id', 'period_start', 'period_end'], 'swp_worker_period_unique');
            $table->index(['contractor_id', 'project_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_worker_payments');
    }
};
