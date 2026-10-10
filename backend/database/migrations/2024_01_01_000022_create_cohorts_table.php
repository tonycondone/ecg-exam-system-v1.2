<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cohort management. Previously cohorts existed only as a bare
 * `exams.cohort_id` integer with no backing table (documented as a
 * placeholder in README.md "Known design deviation"). This replaces that
 * placeholder with real tables:
 *
 *  - cohorts: named group of trainees, scoped to a training program,
 *  - cohort_user: cohort membership per candidate.
 *
 * Any pre-existing exams.cohort_id values are migrated into the new table
 * so ids keep matching the integers that were stored before.
 */
return new class extends Migration
{
    public function up(): void
    {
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
            $table->index('user_id');
        });

        // Preserve any cohort ids already written to exams before this
        // migration existed (the column was nullable, so it may be null).
        // Written driver-aware: tests run on SQLite, production on MySQL.
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            DB::statement("INSERT INTO cohorts (id, training_program_id, name, created_at, updated_at)
                SELECT e.cohort_id, MAX(e.training_program_id), 'Cohort ' || e.cohort_id,
                       CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
                FROM exams e
                WHERE e.cohort_id IS NOT NULL
                  AND NOT EXISTS (SELECT 1 FROM cohorts c WHERE c.id = e.cohort_id)
                GROUP BY e.cohort_id");
        } else {
            DB::statement("INSERT INTO cohorts (id, training_program_id, name, created_at, updated_at)
                SELECT e.cohort_id, MAX(e.training_program_id), CONCAT('Cohort ', e.cohort_id), NOW(), NOW()
                FROM exams e
                WHERE e.cohort_id IS NOT NULL
                  AND NOT EXISTS (SELECT 1 FROM cohorts c WHERE c.id = e.cohort_id)
                GROUP BY e.cohort_id");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cohort_user');
        Schema::dropIfExists('cohorts');
    }
};
