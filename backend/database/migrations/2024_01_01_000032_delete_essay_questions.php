<?php

use App\Services\OrganisationCache;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Essay (written-answer) questions are no longer part of the bank: only
 * multiple choice and true/false remain. Every question whose current version
 * is an essay is deleted, with its versions and approvals.
 *
 * Question sets that used one lose that question: the remaining questions are
 * renumbered, the set's count is corrected, and a set left with no questions
 * is removed. One audit entry records what was deleted.
 *
 * Not reversible: the deleted questions can only come back from a backup.
 */
return new class extends Migration
{
    public function up(): void
    {
        $ids = DB::table('questions')
            ->join('question_versions', 'question_versions.id', '=', 'questions.current_version_id')
            ->where('question_versions.question_type', 'essay')
            ->pluck('questions.id');

        if ($ids->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($ids) {
            $setIds = DB::table('generated_set_questions')->whereIn('question_id', $ids)->distinct()->pluck('generated_set_id');
            DB::table('generated_set_questions')->whereIn('question_id', $ids)->delete();

            $emptied = [];
            foreach ($setIds as $setId) {
                $remaining = DB::table('generated_set_questions')->where('generated_set_id', $setId)->orderBy('position')->pluck('id');
                if ($remaining->isEmpty()) {
                    $emptied[] = $setId;

                    continue;
                }
                foreach ($remaining as $index => $rowId) {
                    DB::table('generated_set_questions')->where('id', $rowId)->update(['position' => $index + 1]);
                }
                DB::table('generated_sets')->where('id', $setId)->update(['question_count' => $remaining->count()]);
            }
            DB::table('generated_sets')->whereIn('id', $emptied)->delete();

            // Children first, so this works whether or not the database cascades.
            DB::table('approvals')->whereIn('question_id', $ids)->delete();
            DB::table('questions')->whereIn('id', $ids)->update(['current_version_id' => null]);
            DB::table('question_versions')->whereIn('question_id', $ids)->delete();
            DB::table('questions')->whereIn('id', $ids)->delete();

            DB::table('audit_logs')->insert([
                'user_id' => null,
                'action' => 'question.essays_deleted',
                'entity_type' => 'question',
                'entity_id' => null,
                'old_values' => json_encode([
                    'question_ids' => $ids->values()->all(),
                    'question_sets_changed' => $setIds->values()->all(),
                    'question_sets_removed' => $emptied,
                ]),
                'new_values' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        // Question counts in the cached organisation tree changed.
        Cache::forget(OrganisationCache::KEY);
    }

    public function down(): void
    {
        // Deleted questions can only be restored from a backup.
    }
};
