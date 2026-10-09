<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('question_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained('questions')->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->text('question_text');
            $table->enum('question_type', ['mcq', 'true_false', 'essay'])->default('mcq');
            // For MCQ: array of {key, text} option objects. Null for essay/true_false.
            $table->json('options')->nullable();
            $table->text('correct_answer')->nullable();
            $table->unsignedInteger('marks')->default(1);
            $table->enum('difficulty', ['easy', 'medium', 'hard'])->default('medium');
            $table->text('explanation')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['question_id', 'version_number']);
            $table->index('question_type');
            $table->index('difficulty');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('question_versions');
    }
};
