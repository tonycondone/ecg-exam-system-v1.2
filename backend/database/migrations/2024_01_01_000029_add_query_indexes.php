<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes shaped like the app's busiest queries, so they stay fast as the
 * question bank and the audit log grow. Each one names the screen it serves.
 * The existing single-column indexes stay: the foreign keys rely on them.
 */
return new class extends Migration
{
    private const INDEXES = [
        'questions' => [
            // An admin's "My questions", their pipeline counts and stage lists.
            'questions_author_status_updated_index' => ['created_by', 'status', 'updated_at'],
            // A superadmin's directorate: questions list, pipeline, approval queue.
            'questions_directorate_status_updated_index' => ['directorate_id', 'status', 'updated_at'],
            // Drawing a question set: approved questions for one job role, or one subject.
            'questions_job_role_status_index' => ['job_role_id', 'status'],
            'questions_subject_status_index' => ['subject_id', 'status'],
        ],
        'audit_logs' => [
            // The activity log, newest first.
            'audit_logs_created_id_index' => ['created_at', 'id'],
            // The IT admin dashboard's sign-in chart and the sign-in history.
            'audit_logs_action_created_index' => ['action', 'created_at'],
            // "Last signed in" on the Users page.
            'audit_logs_user_action_created_index' => ['user_id', 'action', 'created_at'],
        ],
        'generated_sets' => [
            // A superadmin's question sets, newest first.
            'generated_sets_directorate_generated_index' => ['directorate_id', 'generated_at'],
        ],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            Schema::table($table, function (Blueprint $blueprint) use ($indexes) {
                foreach ($indexes as $name => $columns) {
                    $blueprint->index($columns, $name);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            Schema::table($table, function (Blueprint $blueprint) use ($indexes) {
                foreach (array_keys($indexes) as $name) {
                    $blueprint->dropIndex($name);
                }
            });
        }
    }
};
