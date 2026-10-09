<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * `exam_questions` is a FROZEN SNAPSHOT: it pins both the question and
     * the exact question_version (and the marks awarded for it on this
     * exam) at the time the exam was built. If the underlying question is
     * edited/re-approved afterwards, already-published or already-sat exams
     * must remain unaffected, so we never dereference back to the live
     * `questions.current_version_id` when grading - we always use the
     * version_id stored here.
     */
    public function up(): void
    {
        Schema::create('exam_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $table->foreignId('question_id')->constrained('questions')->restrictOnDelete();
            $table->foreignId('question_version_id')->constrained('question_versions')->restrictOnDelete();
            $table->unsignedInteger('position');
            $table->unsignedInteger('marks');
            $table->timestamps();

            $table->unique(['exam_id', 'question_id']);
            $table->index('exam_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_questions');
    }
};
