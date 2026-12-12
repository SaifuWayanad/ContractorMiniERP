<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_title_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contractor_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->timestamps();

            $table->unique(['contractor_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_title_options');
    }
};
