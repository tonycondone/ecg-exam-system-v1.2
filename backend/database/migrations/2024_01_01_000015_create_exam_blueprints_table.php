<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A blueprint describes the *desired shape* of an exam (how many
     * questions, broken down by subject/difficulty) before any concrete
     * questions are picked. `exam_id` is nullable because a blueprint can
     * be validated/drafted before the exam it will populate is created,
     * and is linked once `ExamGenerationService::generateFromBlueprint()`
     * runs.
     */
    public function up(): void
    {
        Schema::create('exam_blueprints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->nullable()->constrained('exams')->cascadeOnDelete();
            // Human-readable label so a reviewer can pick a blueprint from
            // a list (e.g. on the exam-generation screen) without needing
            // to remember/guess a numeric ID.
            $table->string('name');
            $table->foreignId('directorate_id')->constrained('directorates')->cascadeOnDelete();
            $table->unsignedInteger('total_questions');
            // Distribution config, e.g.:
            // {"subjects": [{"subject_id": 1, "count": 10}],
            //  "difficulty": {"easy": 5, "medium": 10, "hard": 5}}
            $table->json('config');
            $table->timestamps();

            $table->index('exam_id');
            $table->index('directorate_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_blueprints');
    }
};
