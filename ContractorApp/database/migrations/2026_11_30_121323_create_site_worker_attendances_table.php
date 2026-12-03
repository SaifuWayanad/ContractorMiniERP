<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_worker_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contractor_id')->constrained('contractors')->cascadeOnDelete();
            $table->foreignId('site_worker_id')->constrained('site_workers')->cascadeOnDelete();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            // full / half / absent
            $table->string('status', 20)->default('full');
            $table->date('date');
            $table->decimal('daily_rate_snapshot', 10, 2)->nullable()->comment('Rate at time of attendance entry');
            $table->text('notes')->nullable();
            $table->timestamps();

            // One attendance record per worker per day
            $table->unique(['site_worker_id', 'date']);
            $table->index(['contractor_id', 'project_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_worker_attendances');
    }
};
