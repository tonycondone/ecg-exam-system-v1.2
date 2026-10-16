<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The system is a question bank, not an exam system: there are no
 * candidates, exams, attempts or blueprints. Roles are it-admin, admin and
 * superadmin only.
 *
 * Existing candidate accounts are not deleted: they become deactivated
 * admins (no directorate), so an IT admin can review and remove or reuse them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('attempt_answers');
        Schema::dropIfExists('exam_attempts');
        Schema::dropIfExists('exam_questions');
        Schema::dropIfExists('exam_blueprints');
        Schema::dropIfExists('exams');

        // Job roles on users only existed to give candidates their exams.
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['job_role_id']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['job_role_id']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('job_role_id');
        });

        DB::table('users')->where('role', 'candidate')->update(['role' => 'admin', 'status' => 'inactive']);

        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['it-admin', 'admin', 'superadmin'])->default('admin')->change();
        });
    }

    /**
     * Restores the columns and an empty exam schema; data removed by up() is not recoverable.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['it-admin', 'admin', 'superadmin', 'candidate'])->default('candidate')->change();
            $table->foreignId('job_role_id')->nullable()->after('directorate_id')
                ->constrained('job_roles')->nullOnDelete();
            $table->index('job_role_id');
        });

        Schema::create('exams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_role_id')->nullable()->constrained('job_roles')->restrictOnDelete();
            $table->string('name');
            $table->unsignedInteger('duration_minutes');
            $table->unsignedInteger('pass_mark');
            $table->enum('status', ['draft', 'published', 'closed'])->default('draft');
            $table->timestamp('scheduled_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('exam_blueprints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->nullable()->constrained('exams')->cascadeOnDelete();
            $table->string('name');
            $table->foreignId('directorate_id')->constrained('directorates')->cascadeOnDelete();
            $table->unsignedInteger('total_questions');
            $table->json('config');
            $table->timestamps();
        });

        Schema::create('exam_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $table->foreignId('question_id')->constrained('questions')->restrictOnDelete();
            $table->foreignId('question_version_id')->constrained('question_versions')->restrictOnDelete();
            $table->unsignedInteger('position');
            $table->unsignedInteger('marks');
            $table->timestamps();
        });

        Schema::create('exam_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->decimal('score', 8, 2)->nullable();
            $table->decimal('percentage', 5, 2)->nullable();
            $table->string('result')->nullable();
            $table->string('status')->default('in_progress');
            $table->timestamps();
            $table->unique(['exam_id', 'user_id']);
        });

        Schema::create('attempt_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_attempt_id')->constrained('exam_attempts')->cascadeOnDelete();
            $table->foreignId('question_id')->constrained('questions')->restrictOnDelete();
            $table->foreignId('question_version_id')->constrained('question_versions')->restrictOnDelete();
            $table->text('answer')->nullable();
            $table->boolean('is_correct')->nullable();
            $table->decimal('marks_awarded', 8, 2)->nullable();
            $table->timestamps();
        });
    }
};
