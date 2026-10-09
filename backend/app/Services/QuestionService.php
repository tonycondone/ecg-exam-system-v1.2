<?php

namespace App\Services;

use App\Enums\ApprovalDecision;
use App\Enums\QuestionStatus;
use App\Models\Approval;
use App\Models\Question;
use App\Models\QuestionVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class QuestionService
{
    /**
     * Create a new question in `draft` status along with its first
     * (version_number = 1) content version.
     */
    public function create(array $data, User $author): Question
    {
        return DB::transaction(function () use ($data, $author) {
            $question = Question::create([
                'directorate_id' => $data['directorate_id'],
                'job_role_id' => $data['job_role_id'],
                'training_program_id' => $data['training_program_id'],
                'subject_id' => $data['subject_id'],
                'topic_id' => $data['topic_id'],
                'created_by' => $author->id,
                'status' => QuestionStatus::Draft,
            ]);

            $version = $this->createVersion($question, $data, $author, 1);

            $question->update(['current_version_id' => $version->id]);

            AuditLogService::log($author, 'question.created', $question, null, $question->toArray());

            return $question->fresh(['currentVersion']);
        });
    }

    /**
     * Update a question's content by creating a new version and pointing
     * `current_version_id` at it. Draft questions are edited in place
     * conceptually, but we still version every save to preserve full
     * history.
     */
    public function update(Question $question, array $data, User $editor): Question
    {
        return DB::transaction(function () use ($question, $data, $editor) {
            $old = $question->toArray();

            $nextVersionNumber = $question->versions()->max('version_number') + 1;
            $version = $this->createVersion($question, $data, $editor, $nextVersionNumber);

            $updates = ['current_version_id' => $version->id];

            // Editing a previously rejected/approved question sends it back
            // to draft so it must go through submission/approval again.
            if (in_array($question->status, [QuestionStatus::Rejected, QuestionStatus::Approved], true)) {
                $updates['status'] = QuestionStatus::Draft;
            }

            $question->update($updates);

            AuditLogService::log($editor, 'question.updated', $question, $old, $question->fresh()->toArray());

            return $question->fresh(['currentVersion']);
        });
    }

    public function submit(Question $question, User $submitter): Question
    {
        if ($question->status !== QuestionStatus::Draft) {
            throw new RuntimeException('Only draft questions can be submitted for review.');
        }

        $old = $question->toArray();

        $question->update([
            'status' => QuestionStatus::Pending,
            'submitted_at' => now(),
        ]);

        AuditLogService::log($submitter, 'question.submitted', $question, $old, $question->toArray());

        return $question->fresh(['currentVersion']);
    }

    /**
     * Approve the question's current pending version. Writes an Approval
     * record and an audit log entry, and stamps `approved_at`.
     */
    public function approve(Question $question, User $reviewer, ?string $comment = null): Question
    {
        if ($question->status !== QuestionStatus::Pending) {
            throw new RuntimeException('Only pending questions can be approved.');
        }

        return DB::transaction(function () use ($question, $reviewer, $comment) {
            $old = $question->toArray();

            Approval::create([
                'question_id' => $question->id,
                'question_version_id' => $question->current_version_id,
                'reviewer_id' => $reviewer->id,
                'decision' => ApprovalDecision::Approved,
                'comment' => $comment,
                'reviewed_at' => now(),
            ]);

            $question->update([
                'status' => QuestionStatus::Approved,
                'approved_at' => now(),
            ]);

            AuditLogService::log($reviewer, 'question.approved', $question, $old, $question->fresh()->toArray());

            return $question->fresh(['currentVersion']);
        });
    }

    /**
     * Reject the question's current pending version. A comment is
     * mandatory (enforced by RejectQuestionRequest) so the author has
     * actionable feedback.
     */
    public function reject(Question $question, User $reviewer, string $comment): Question
    {
        if ($question->status !== QuestionStatus::Pending) {
            throw new RuntimeException('Only pending questions can be rejected.');
        }

        return DB::transaction(function () use ($question, $reviewer, $comment) {
            $old = $question->toArray();

            Approval::create([
                'question_id' => $question->id,
                'question_version_id' => $question->current_version_id,
                'reviewer_id' => $reviewer->id,
                'decision' => ApprovalDecision::Rejected,
                'comment' => $comment,
                'reviewed_at' => now(),
            ]);

            $question->update([
                'status' => QuestionStatus::Rejected,
                'rejected_at' => now(),
            ]);

            AuditLogService::log($reviewer, 'question.rejected', $question, $old, $question->fresh()->toArray());

            return $question->fresh(['currentVersion']);
        });
    }

    private function createVersion(Question $question, array $data, User $author, int $versionNumber): QuestionVersion
    {
        return QuestionVersion::create([
            'question_id' => $question->id,
            'version_number' => $versionNumber,
            'question_text' => $data['question_text'],
            'question_type' => $data['question_type'],
            'options' => $data['options'] ?? null,
            'correct_answer' => $data['correct_answer'] ?? null,
            'marks' => $data['marks'] ?? 1,
            'difficulty' => $data['difficulty'] ?? 'medium',
            'explanation' => $data['explanation'] ?? null,
            'created_by' => $author->id,
        ]);
    }
}
