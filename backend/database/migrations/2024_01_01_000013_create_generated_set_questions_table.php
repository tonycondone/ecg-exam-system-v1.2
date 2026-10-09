<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pivot/snapshot table. Stores the specific question_version that was
     * part of a generated set at generation time, so later edits to the
     * question do not retroactively change a set that has already been
     * handed out or used to build an exam.
     */
    public function up(): void
    {
        Schema::create('generated_set_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('generated_set_id')->constrained('generated_sets')->cascadeOnDelete();
            $table->foreignId('question_id')->constrained('questions')->restrictOnDelete();
            $table->foreignId('question_version_id')->constrained('question_versions')->restrictOnDelete();
            $table->unsignedInteger('position');
            $table->timestamps();

            $table->unique(['generated_set_id', 'question_id']);
            $table->index('generated_set_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generated_set_questions');
    }
};
