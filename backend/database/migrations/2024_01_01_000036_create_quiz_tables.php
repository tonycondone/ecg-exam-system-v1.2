<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Candidate quizzes (recruitment tests), the whole data model at once:
     *
     *   quizzes            an exam moderator's test, built on a drawn question set
     *   candidates         a person (email is unique), independent of any quiz
     *   quiz_invitations   a candidate invited to one quiz, holding their access code
     *   quiz_attempts      that candidate taking the quiz (at most one per invitation)
     *   attempt_questions  each question they were shown, with their answer
     *
     * History is protected: a quiz's directorate, job role, question set and
     * creator can't be deleted while the quiz exists, and nor can a question
     * version someone answered. Removing a candidate (a data request) removes
     * their invitations, attempts and answers with them.
     */
    public function up(): void
    {
        Schema::create('quizzes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('directorate_id')->constrained()->restrictOnDelete();
            $table->foreignId('job_role_id')->constrained()->restrictOnDelete();
            $table->foreignId('generated_set_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('title');
            $table->text('instructions')->nullable();
            $table->unsignedSmallInteger('duration_minutes');
            // dateTime, not timestamp: on MySQL/MariaDB without
            // explicit_defaults_for_timestamp a required timestamp gets an
            // invalid zero default (and the first one "on update now").
            $table->dateTime('opens_at');
            $table->dateTime('closes_at');
            $table->unsignedTinyInteger('pass_mark_percent')->default(80);
            $table->timestamps();

            $table->index(['directorate_id', 'opens_at']);
        });

        Schema::create('candidates', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('name');
            $table->string('phone', 30)->nullable();
            $table->string('staff_id', 50)->nullable()->index();
            $table->timestamps();
        });

        Schema::create('quiz_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')->constrained()->cascadeOnDelete();
            $table->foreignId('candidate_id')->constrained()->cascadeOnDelete();
            // Null until the code is emailed: each send makes a new code.
            $table->string('access_code_hash')->nullable();
            $table->string('email_status', 20)->default('not_sent');
            $table->string('email_error')->nullable();
            $table->timestamp('email_sent_at')->nullable();
            $table->unsignedTinyInteger('failed_code_attempts')->default(0);
            $table->timestamp('blocked_until')->nullable();
            $table->foreignId('imported_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['quiz_id', 'candidate_id']);
            $table->index(['quiz_id', 'email_status']);
        });

        Schema::create('quiz_attempts', function (Blueprint $table) {
            $table->id();
            // Unique: one attempt per invitation (no retakes; a reopen continues it).
            $table->foreignId('quiz_invitation_id')->unique()->constrained()->cascadeOnDelete();
            $table->dateTime('started_at');
            $table->dateTime('deadline_at');
            $table->unsignedSmallInteger('extra_minutes')->default(0);
            $table->string('active_device_hash')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->string('submitted_via', 20)->nullable();
            $table->unsignedSmallInteger('score')->nullable();
            $table->unsignedSmallInteger('max_score')->nullable();
            $table->decimal('percent', 5, 2)->nullable();
            $table->boolean('passed')->nullable();
            $table->foreignId('reopened_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            // Finds open attempts past their deadline for the auto-submit job.
            $table->index(['submitted_at', 'deadline_at']);
        });

        Schema::create('attempt_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_attempt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_version_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('chosen_answer')->nullable();
            $table->timestamp('answered_at')->nullable();
            // The browser numbers its saves so a late, older save never
            // overwrites a newer answer.
            $table->unsignedInteger('change_number')->default(0);
            $table->boolean('is_correct')->nullable();
            $table->timestamps();

            $table->unique(['quiz_attempt_id', 'position']);
            $table->unique(['quiz_attempt_id', 'question_version_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attempt_questions');
        Schema::dropIfExists('quiz_attempts');
        Schema::dropIfExists('quiz_invitations');
        Schema::dropIfExists('candidates');
        Schema::dropIfExists('quizzes');
    }
};
