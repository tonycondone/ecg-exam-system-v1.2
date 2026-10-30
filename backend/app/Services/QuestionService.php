<?php

namespace App\Services;

use App\Enums\ApprovalDecision;
use App\Enums\QuestionStatus;
use App\Models\Approval;
use App\Models\Question;
use App\Models\QuestionVersion;
use App\Models\User;
use App\Policies\QuestionPolicy;
use App\Support\QuestionText;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class QuestionService
{
    /** Statuses that count for the duplicate check (excluding Draft, which is the author's private work-in-progress). */
    private const LIVE_STATUSES = [QuestionStatus::Draft, QuestionStatus::Pending, QuestionStatus::Approved];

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
                'subject_id' => $data['subject_id'],
                'created_by' => $author->id,
                'status' => QuestionStatus::Draft,
            ]);

            $version = $this->createVersion($question, $data, $author, 1);

            $question->update(['current_version_id' => $version->id]);

            AuditLogService::log($author, 'question.created', $question, null, $question->toArrayWithDefaults());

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
        // Saving without changing anything keeps the current version: no
        // identical copy in the history, no audit entry, status unchanged.
        if ($this->sameAsCurrentVersion($question, $data)) {
            return $question->fresh(['currentVersion']);
        }

        return DB::transaction(function () use ($question, $data, $editor) {
            $old = $question->toArrayWithDefaults();

            $nextVersionNumber = $question->versions()->max('version_number') + 1;
            $version = $this->createVersion($question, $data, $editor, $nextVersionNumber);

            $updates = ['current_version_id' => $version->id];

            // Editing a previously rejected/approved question means it must be
            // approved again. The author gets it back as their draft to
            // resubmit; anyone else's edit (a superadmin's) goes straight to
            // Pending - as a draft it would vanish into the author's private
            // drafts, out of the editor's sight.
            if (in_array($question->status, [QuestionStatus::Rejected, QuestionStatus::Approved], true)) {
                $byAuthor = (int) $question->created_by === (int) $editor->id;
                $updates['status'] = $byAuthor ? QuestionStatus::Draft : QuestionStatus::Pending;
                if (! $byAuthor) {
                    $updates['submitted_at'] = now();
                }
            }

            $question->update($updates);

            AuditLogService::log($editor, 'question.updated', $question, $old, $question->fresh()->toArrayWithDefaults());

            return $question->fresh(['currentVersion']);
        });
    }

    public function submit(Question $question, User $submitter): Question
    {
        if ($question->status !== QuestionStatus::Draft) {
            throw new RuntimeException('Only draft questions can be submitted for review.');
        }

        $old = $question->toArrayWithDefaults();

        $question->update([
            'status' => QuestionStatus::Pending,
            'submitted_at' => now(),
        ]);

        AuditLogService::log($submitter, 'question.submitted', $question, $old, $question->toArrayWithDefaults());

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
            $old = $question->toArrayWithDefaults();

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

            AuditLogService::log($reviewer, 'question.approved', $question, $old, $question->fresh()->toArrayWithDefaults());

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
            $old = $question->toArrayWithDefaults();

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

            AuditLogService::log($reviewer, 'question.rejected', $question, $old, $question->fresh()->toArrayWithDefaults());

            return $question->fresh(['currentVersion']);
        });
    }

    /**
     * Admin pipeline control: archive a question so it leaves the active
     * pool (random question sets only draw `status = approved`, so archiving
     * immediately keeps it out of future sets).
     * The prior status is remembered so `restore()` can put it back.
     */
    public function archive(Question $question, User $archiver): Question
    {
        if (! in_array($question->status, [QuestionStatus::Approved, QuestionStatus::Rejected], true)) {
            throw new RuntimeException('Only approved or rejected questions can be archived.');
        }

        $old = $question->toArrayWithDefaults();

        // The pre-archive status is not stored in a new column: restore()
        // later derives it from the workflow timestamps (approved_at set
        // means the question was approved; otherwise it was rejected). No
        // schema change is needed and the history stays in audit_logs.

        $question->update(['status' => QuestionStatus::Archived]);

        AuditLogService::log($archiver, 'question.archived', $question, $old, $question->fresh()->toArrayWithDefaults());

        return $question->fresh(['currentVersion']);
    }

    /**
     * Bring an archived question back. Restore-target is derived from the
     * workflow timestamps: approved_at present -> approved, else if the
     * question had a final decision it was rejected. Defaults to rejected
     * only when both timestamps are missing (should not happen, but keeps
     * the transition total).
     */
    public function restore(Question $question, User $restorer): Question
    {
        if ($question->status !== QuestionStatus::Archived) {
            throw new RuntimeException('Only archived questions can be restored.');
        }

        $old = $question->toArrayWithDefaults();

        $restoredStatus = $question->approved_at !== null
            ? QuestionStatus::Approved
            : QuestionStatus::Rejected;

        // An approved question coming back must not duplicate one written
        // while it was archived.
        if ($restoredStatus === QuestionStatus::Approved
            && $this->duplicateOf($question->job_role_id, (string) $question->currentVersion?->question_text, $question->id)) {
            throw new RuntimeException('This question can\'t be restored: the same question is already in the bank for this job role.');
        }

        $question->update(['status' => $restoredStatus]);

        AuditLogService::log($restorer, 'question.restored', $question, $old, $question->fresh()->toArrayWithDefaults());

        return $question->fresh(['currentVersion']);
    }

    /**
     * The live question (draft, pending or approved) in this job role with
     * the same text, if any. Rejected and archived questions don't count, so
     * a rejected question can be rewritten and sent again.
     */
    public function duplicateOf(int $jobRoleId, string $text, ?int $exceptQuestionId = null): ?Question
    {
        return Question::query()
            ->where('job_role_id', $jobRoleId)
            ->where('text_key', QuestionText::key($text)) // kept current by Question::booted()
            ->whereIn('status', self::LIVE_STATUSES)
            ->when($exceptQuestionId, fn ($query) => $query->whereKeyNot($exceptQuestionId))
            ->orderBy('id')
            ->first();
    }

    /**
     * "This question is already in the bank (question 14, approved)." The
     * number and status are only shown to someone allowed to open it, so
     * admins never learn about another admin's questions.
     */
    public static function duplicateMessage(Question $duplicate, User $viewer): string
    {
        // QuestionPolicy::canSee, not can('view'): this is a message, not an
        // attempt to open the question, so a "no" is not audited.
        if (QuestionPolicy::canSee($viewer, $duplicate)) {
            return "This question is already in the bank (question {$duplicate->id}, {$duplicate->status->value}).";
        }

        return 'This question is already in the bank for this job role.';
    }

    private function sameAsCurrentVersion(Question $question, array $data): bool
    {
        $current = $question->currentVersion;
        if (! $current) {
            return false;
        }

        $type = $data['question_type'] ?? null;
        $options = fn ($options) => $type === 'mcq'
            ? array_map(fn ($o) => [(string) ($o['key'] ?? ''), (string) ($o['text'] ?? '')], array_values($options ?? []))
            : [];

        return $current->question_text === ($data['question_text'] ?? null)
            && $current->question_type->value === $type
            && $options($current->options) === $options($data['options'] ?? null)
            && (string) $current->correct_answer === (string) ($data['correct_answer'] ?? '')
            && $current->difficulty->value === ($data['difficulty'] ?? 'medium')
            && (string) $current->explanation === (string) ($data['explanation'] ?? '');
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
            'difficulty' => $data['difficulty'] ?? 'medium',
            'explanation' => $data['explanation'] ?? null,
            'created_by' => $author->id,
        ]);
    }
}
