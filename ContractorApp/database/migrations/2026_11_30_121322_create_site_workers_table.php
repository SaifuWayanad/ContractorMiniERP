<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_workers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contractor_id')->constrained('contractors')->cascadeOnDelete();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('phone', 20)->nullable();
            $table->decimal('daily_rate', 10, 2)->default(0);
            $table->string('trade', 80)->nullable()->comment('Carpenter, Mason, Electrician, etc.');
            $table->string('status', 20)->default('active')->comment('active / inactive');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['contractor_id', 'project_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_workers');
    }
};
