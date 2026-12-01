<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Personal-data retention
    |--------------------------------------------------------------------------
    |
    | The `privacy:prune` command (scheduled in routes/console.php) uses these
    | periods to delete or anonymise data the application no longer needs.
    | A value of 0 disables pruning for that category.
    |
    | Keep these values in step with the retention table in PRIVACY.md: the
    | published notice must describe what the system actually does.
    |
    */

    // Days after a quiz closes before the candidate's name, email, phone and
    // staff ID are replaced with anonymous values. Answers and scores stay in
    // anonymous form for reporting, and invitation notes are deleted.
    'candidate_retention_days' => (int) env('PRIVACY_CANDIDATE_RETENTION_DAYS', 730),

    // Days before audit-log rows (which include IP addresses, user agents and
    // old/new values such as names and emails) are deleted.
    'audit_log_retention_days' => (int) env('PRIVACY_AUDIT_LOG_RETENTION_DAYS', 365),

    // Days after a staff account is soft-deleted before its personal fields are
    // overwritten. The row itself stays because quizzes, questions and audit
    // rows still reference it.
    'deleted_user_retention_days' => (int) env('PRIVACY_DELETED_USER_RETENTION_DAYS', 90),

    // Days before failed queue jobs are deleted. A failed job can contain the
    // job payload and a mail-server error that quotes a recipient address.
    'failed_job_retention_days' => (int) env('PRIVACY_FAILED_JOB_RETENTION_DAYS', 30),

];
