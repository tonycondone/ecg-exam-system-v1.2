<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Restructures the question bank around job roles:
 *
 *   Directorate -> Job role -> Subject -> Question
 *
 * - Training programs, topics and cohorts are removed entirely.
 * - Subjects now belong to a job role (was: training program).
 * - Questions keep directorate + job role + subject (no program / topic).
 * - Exams are for one job role (was: training program + optional cohort);
 *   candidates see the published exams for their own job role.
 * - Users get an optional job role (what a candidate is examined on).
 *
 * Existing rows are carried over where possible: a subject or exam is given
 * the job role most of its questions belong to.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ---- Subjects: training program -> job role -------------------------
        Schema::table('subjects', function (Blueprint $table) {
            $table->foreignId('job_role_id')->nullable()->after('id')
                ->constrained('job_roles')->cascadeOnDelete();
            $table->index('job_role_id');
        });

        $this->backfill('subjects', 'id', fn (int $subjectId) => DB::table('questions')
            ->where('subject_id', $subjectId)
            ->select('job_role_id', DB::raw('count(*) as n'))
            ->groupBy('job_role_id')->orderByDesc('n')->value('job_role_id'));

        $this->dropForeignColumn('subjects', 'training_program_id');

        // ---- Questions: drop program and topic ---------------------------------
        $this->dropForeignColumn('questions', 'training_program_id');
        $this->dropForeignColumn('questions', 'topic_id');

        // ---- Exams: training program + cohort -> job role -----------------------
        Schema::table('exams', function (Blueprint $table) {
            $table->foreignId('job_role_id')->nullable()->after('id')
                ->constrained('job_roles')->restrictOnDelete();
            $table->index('job_role_id');
        });

        $this->backfill('exams', 'id', fn (int $examId) => DB::table('exam_questions')
            ->join('questions', 'questions.id', '=', 'exam_questions.question_id')
            ->where('exam_questions.exam_id', $examId)
            ->select('questions.job_role_id', DB::raw('count(*) as n'))
            ->groupBy('questions.job_role_id')->orderByDesc('n')->value('questions.job_role_id'));

        $this->dropForeignColumn('exams', 'training_program_id');
        Schema::table('exams', function (Blueprint $table) {
            $table->dropIndex(['cohort_id']);
        });
        Schema::table('exams', function (Blueprint $table) {
            $table->dropColumn('cohort_id');
        });

        // ---- Users: optional job role --------------------------------------------
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('job_role_id')->nullable()->after('directorate_id')
                ->constrained('job_roles')->nullOnDelete();
            $table->index('job_role_id');
        });

        // ---- Remove programs, topics and cohorts ---------------------------------
        Schema::dropIfExists('cohort_user');
        Schema::dropIfExists('cohorts');
        Schema::dropIfExists('topics');
        Schema::dropIfExists('training_programs');
    }

    /**
     * Restores the old structure (empty programs/topics/cohorts tables and
     * nullable columns). Data removed by up() cannot be brought back.
     */
    public function down(): void
    {
        Schema::create('training_programs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('directorate_id')->constrained('directorates')->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();
            $table->index('directorate_id');
        });

        Schema::create('topics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();
            $table->index('subject_id');
        });

        Schema::create('cohorts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('training_program_id')->constrained('training_programs')->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();
            $table->unique(['training_program_id', 'name']);
        });

        Schema::create('cohort_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cohort_id')->constrained('cohorts')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['cohort_id', 'user_id']);
        });

        $this->dropForeignColumn('users', 'job_role_id');

        Schema::table('exams', function (Blueprint $table) {
            $table->foreignId('training_program_id')->nullable()->after('id')
                ->constrained('training_programs')->restrictOnDelete();
            $table->unsignedBigInteger('cohort_id')->nullable()->after('training_program_id');
            $table->index('training_program_id');
            $table->index('cohort_id');
        });
        $this->dropForeignColumn('exams', 'job_role_id');

        Schema::table('questions', function (Blueprint $table) {
            $table->foreignId('training_program_id')->nullable()->after('job_role_id')
                ->constrained('training_programs')->restrictOnDelete();
            $table->foreignId('topic_id')->nullable()->after('subject_id')
                ->constrained('topics')->restrictOnDelete();
            $table->index('training_program_id');
            $table->index('topic_id');
        });

        Schema::table('subjects', function (Blueprint $table) {
            $table->foreignId('training_program_id')->nullable()->after('id')
                ->constrained('training_programs')->cascadeOnDelete();
            $table->index('training_program_id');
        });
        $this->dropForeignColumn('subjects', 'job_role_id');
    }

    /**
     * Foreign key, then its index, then the column (order matters on MySQL and SQLite).
     */
    private function dropForeignColumn(string $table, string $column): void
    {
        Schema::table($table, function (Blueprint $t) use ($column) {
            $t->dropForeign([$column]);
        });
        Schema::table($table, function (Blueprint $t) use ($column) {
            $t->dropIndex([$column]);
        });
        Schema::table($table, function (Blueprint $t) use ($column) {
            $t->dropColumn($column);
        });
    }

    /**
     * Fill job_role_id for existing rows using the given lookup.
     */
    private function backfill(string $table, string $key, callable $jobRoleFor): void
    {
        DB::table($table)->whereNull('job_role_id')->orderBy($key)->pluck($key)
            ->each(function (int $id) use ($table, $key, $jobRoleFor) {
                if ($jobRole = $jobRoleFor($id)) {
                    DB::table($table)->where($key, $id)->update(['job_role_id' => $jobRole]);
                }
            });
    }
};
