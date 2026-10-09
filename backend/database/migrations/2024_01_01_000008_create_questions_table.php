<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * `questions` holds the stable identity + workflow state of a question.
     * The actual content (text, options, correct answer, marks...) lives in
     * `question_versions` so that every edit after approval creates a new
     * version rather than mutating already-approved content in place.
     * `current_version_id` is added in a later migration
     * (2024_01_01_000010_add_current_version_id_to_questions_table.php)
     * once `question_versions` exists, to avoid a circular FK dependency.
     */
    public function up(): void
    {
        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('directorate_id')->constrained('directorates')->restrictOnDelete();
            $table->foreignId('job_role_id')->constrained('job_roles')->restrictOnDelete();
            $table->foreignId('training_program_id')->constrained('training_programs')->restrictOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->foreignId('topic_id')->constrained('topics')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->enum('status', ['draft', 'pending', 'approved', 'rejected', 'archived'])->default('draft');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('directorate_id');
            $table->index('job_role_id');
            $table->index('training_program_id');
            $table->index('subject_id');
            $table->index('topic_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('questions');
    }
};
