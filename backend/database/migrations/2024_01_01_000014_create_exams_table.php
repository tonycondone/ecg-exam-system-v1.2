<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('training_program_id')->constrained('training_programs')->restrictOnDelete();
            // Cohort management is not yet modelled as its own table; stored
            // as a plain nullable integer for now until that module exists.
            $table->unsignedBigInteger('cohort_id')->nullable();
            $table->string('name');
            $table->unsignedInteger('duration_minutes');
            $table->unsignedInteger('pass_mark');
            $table->enum('status', ['draft', 'published', 'closed'])->default('draft');
            $table->timestamp('scheduled_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index('status');
            $table->index('training_program_id');
            $table->index('cohort_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exams');
    }
};
