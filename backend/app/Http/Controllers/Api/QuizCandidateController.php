<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\QuizInvitationResource;
use App\Jobs\SendQuizAccessCode;
use App\Models\Candidate;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizInvitation;
use App\Services\AuditLogService;
use App\Services\CandidateImport\CandidateSheet;
use App\Services\QuizMarker;
use App\Support\Xlsx;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * A quiz's candidates, added from an Excel (or CSV) list:
 *
 *   1. preview: read the file and show every row with its problems - nothing
 *      is saved.
 *   2. store:   add the rows the moderator confirmed. A candidate is one
 *      person per email across all quizzes: someone already known is reused
 *      (name updated, phone and staff ID updated when given).
 *
 * Access codes are made when their email is sent (sendCodes / resend, via
 * the SendQuizAccessCode job). The list and the codes can only change until
 * the quiz closes, and a candidate who has started can't be removed.
 */
class QuizCandidateController extends Controller
{
    public function __construct(
        private CandidateSheet $sheet,
        private QuizMarker $marker,
    ) {}

    /**
     * The candidates with their results. ?search= matches name, email or
     * staff ID; ?result= is submitted, passed, failed, in_progress or
     * not_started.
     */
    public function index(Request $request, Quiz $quiz): JsonResponse
    {
        $this->authorize('view', $quiz);

        // Anyone whose time ran out is marked before the results are shown.
        $this->marker->submitExpiredFor($quiz);

        $search = trim((string) $request->query('search', ''));
        $result = (string) $request->query('result', '');

        $invitations = $quiz->invitations()
            ->with(['candidate', 'notes.author:id,name', 'attempt' => fn ($a) => $a->withCount([
                'questions',
                'questions as answered_count' => fn ($q) => $q->whereNotNull('chosen_answer'),
            ])])
            ->when($search !== '', fn ($q) => $q->whereHas('candidate', fn ($c) => $c
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('staff_id', 'like', "%{$search}%")))
            ->tap(fn ($q) => match ($result) {
                'submitted' => $q->whereHas('attempt', fn ($a) => $a->whereNotNull('submitted_at')),
                'passed' => $q->whereHas('attempt', fn ($a) => $a->whereNotNull('submitted_at')->where('passed', true)),
                'failed' => $q->whereHas('attempt', fn ($a) => $a->whereNotNull('submitted_at')->where('passed', false)),
                'in_progress' => $q->whereHas('attempt', fn ($a) => $a->whereNull('submitted_at')),
                'not_started' => $q->whereDoesntHave('attempt'),
                default => $q,
            })
            // In the lab (?sort=time_left): those sitting it first, whoever runs
            // out of time first at the top; then those not started yet (someone
            // who can't find their code is easy to reach); then those handed in.
            ->when($request->query('sort') === 'time_left' || $result === 'in_progress', fn ($q) => $q
                ->orderByRaw('coalesce((select case when submitted_at is null then 0 else 2 end from quiz_attempts where quiz_attempts.quiz_invitation_id = quiz_invitations.id), 1)')
                ->orderBy(QuizAttempt::select('deadline_at')->whereColumn('quiz_attempts.quiz_invitation_id', 'quiz_invitations.id')))
            ->orderBy(Candidate::select('name')->whereColumn('candidates.id', 'quiz_invitations.candidate_id'))
            ->paginate($this->perPage($request));

        return $this->success(QuizInvitationResource::collection($invitations));
    }

    /**
     * Every candidate with their result, as an Excel workbook.
     */
    public function exportResults(Request $request, Quiz $quiz): Response
    {
        $this->authorize('view', $quiz);
        $this->marker->submitExpiredFor($quiz);

        $rows = [['Name', 'Email', 'Phone', 'Staff ID', 'Status', 'Score', 'Out of', 'Percent', 'Result', 'Started', 'Submitted', 'Submitted by']];
        $quiz->invitations()->with(['candidate', 'attempt'])->get()
            ->sortBy(fn ($i) => mb_strtolower($i->candidate->name))
            ->each(function (QuizInvitation $invitation) use (&$rows) {
                $attempt = $invitation->attempt;
                $submitted = $attempt?->submitted_at !== null;
                $rows[] = [
                    $invitation->candidate->name,
                    $invitation->candidate->email,
                    (string) $invitation->candidate->phone,
                    (string) $invitation->candidate->staff_id,
                    match (true) {
                        $attempt === null => 'Not started',
                        ! $submitted => 'In progress',
                        default => 'Submitted',
                    },
                    $submitted ? $attempt->score : '',
                    $submitted ? $attempt->max_score : '',
                    $submitted ? (float) $attempt->percent : '',
                    $submitted ? ($attempt->passed ? 'Passed' : 'Not passed') : '',
                    $attempt?->started_at?->format('Y-m-d H:i') ?? '',
                    $submitted ? $attempt->submitted_at->format('Y-m-d H:i') : '',
                    $submitted ? ($attempt->submitted_via === QuizMarker::VIA_CANDIDATE ? 'Candidate' : 'Time ran out') : '',
                ];
            });

        AuditLogService::log($request->user(), 'quiz.results_exported', $quiz, null, [
            'rows' => count($rows) - 1,
            'title' => $quiz->title,
        ]);

        $name = Str::slug($quiz->title) ?: 'quiz';

        return response(Xlsx::build($rows, [26, 32, 14, 12, 12, 8, 8, 9, 11, 17, 17, 14], 'Results'), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$name}-results.xlsx\"",
        ]);
    }

    /**
     * An empty list with the headings, every column formatted as text.
     */
    public function template(Quiz $quiz): Response
    {
        $this->authorize('view', $quiz);

        $xlsx = Xlsx::build([
            CandidateSheet::COLUMNS,
            ['Ama Mensah', 'ama.mensah@example.com', '0241234567', ''],
        ], [28, 34, 16, 14], 'Candidates');

        return response($xlsx, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="candidates-template.xlsx"',
        ]);
    }

    public function preview(Request $request, Quiz $quiz): JsonResponse
    {
        $this->authorize('update', $quiz);
        $this->ensureOpenForChanges($quiz);

        $data = $request->validate([
            'file' => ['required', 'file', 'max:5120', function ($attribute, $file, $fail) {
                if (! in_array(strtolower($file->getClientOriginalExtension()), ['xlsx', 'csv'], true)) {
                    $fail('Upload an Excel workbook (.xlsx) or a .csv file.');
                }
            }],
        ], [
            'file.required' => 'Choose the Excel file with the candidates.',
            'file.max' => 'The file is larger than 5 MB.',
        ]);

        try {
            $items = $this->sheet->read($data['file']);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        $items = $this->markAgainstQuiz($items, $quiz);
        $ready = count(array_filter($items, fn ($item) => $item['errors'] === []));

        return $this->success([
            'candidates' => $items,
            'summary' => ['total' => count($items), 'ready' => $ready, 'with_problems' => count($items) - $ready],
        ]);
    }

    public function store(Request $request, Quiz $quiz): JsonResponse
    {
        $this->authorize('update', $quiz);
        $this->ensureOpenForChanges($quiz);

        $data = $request->validate([
            'file_name' => ['nullable', 'string', 'max:255'],
            'candidates' => ['required', 'array', 'min:1', 'max:' . CandidateSheet::MAX_ROWS],
            'candidates.*.row' => ['nullable', 'integer'],
            'candidates.*.name' => ['present', 'nullable', 'string'],
            'candidates.*.email' => ['present', 'nullable', 'string'],
            'candidates.*.phone' => ['nullable', 'string'],
            'candidates.*.staff_id' => ['nullable', 'string'],
        ], ['candidates.required' => 'There are no candidates to add.']);

        $items = array_map(fn (array $item, int $i) => [
            'row' => $item['row'] ?? $i + 1,
            'name' => trim(preg_replace('/\s+/u', ' ', (string) ($item['name'] ?? ''))),
            'email' => mb_strtolower(trim((string) ($item['email'] ?? ''))),
            'phone' => ($phone = trim((string) ($item['phone'] ?? ''))) === '' ? null : $phone,
            'staff_id' => ($staff = trim((string) ($item['staff_id'] ?? ''))) === '' ? null : $staff,
        ], $data['candidates'], array_keys($data['candidates']));

        // Checked again on save: the list may have changed since the preview.
        $items = $this->markAgainstQuiz(
            array_map(fn ($item) => [...$item, 'errors' => CandidateSheet::problems($item)], $items),
            $quiz,
        );
        $problems = [];
        foreach ($items as $item) {
            foreach ($item['errors'] as $error) {
                $problems[] = "Row {$item['row']}: {$error}";
            }
        }
        if ($problems !== []) {
            throw ValidationException::withMessages(['candidates' => $problems]);
        }

        $user = $request->user();
        $added = DB::transaction(function () use ($items, $quiz, $user) {
            $known = Candidate::whereIn('email', array_column($items, 'email'))->get()->keyBy('email');

            foreach ($items as $item) {
                $candidate = $known->get($item['email']) ?? new Candidate(['email' => $item['email']]);
                $candidate->name = $item['name'];
                // A list without a phone or staff ID doesn't erase one we already have.
                $candidate->phone = $item['phone'] ?? $candidate->phone;
                $candidate->staff_id = $item['staff_id'] ?? $candidate->staff_id;
                $candidate->save();

                $quiz->invitations()->create([
                    'candidate_id' => $candidate->id,
                    'email_status' => QuizInvitation::EMAIL_NOT_SENT,
                    'imported_by' => $user->id,
                ]);
            }

            return count($items);
        });

        AuditLogService::log($user, 'quiz.candidates_added', $quiz, null, [
            'title' => $quiz->title,
            'count' => $added,
            'file' => $data['file_name'] ?? null,
        ]);

        return $this->success(
            ['added' => $added],
            $added === 1 ? '1 candidate was added.' : "{$added} candidates were added.",
            201,
        );
    }

    public function destroy(Request $request, Quiz $quiz, QuizInvitation $invitation): JsonResponse
    {
        $this->authorize('update', $quiz);
        $this->ensureOpenForChanges($quiz);

        if ($invitation->attempt()->exists()) {
            return $this->error('This candidate has already started the quiz, so they can no longer be removed.', [], 422);
        }

        $candidate = $invitation->candidate;
        $invitation->delete();

        // The candidate record itself is kept: candidate data is kept for good.
        AuditLogService::log($request->user(), 'quiz.candidate_removed', $quiz, [
            'title' => $quiz->title,
            'candidate_id' => $candidate->id,
            'name' => $candidate->name,
            'email' => $candidate->email,
        ], null);

        return $this->success(null, "{$candidate->name} was removed from this quiz.");
    }

    /**
     * Email a code to everyone who hasn't been sent one yet or whose email
     * failed. Candidates already sent a code (or being sent one) are left
     * alone; use resend for them.
     */
    public function sendCodes(Request $request, Quiz $quiz): JsonResponse
    {
        $this->authorize('update', $quiz);
        $this->ensureOpenForChanges($quiz);

        $ids = $quiz->invitations()
            ->whereIn('email_status', [QuizInvitation::EMAIL_NOT_SENT, QuizInvitation::EMAIL_FAILED])
            ->whereDoesntHave('attempt')
            ->pluck('id');

        if ($ids->isEmpty()) {
            return $this->error('Every candidate on this quiz has already been sent a code.', [], 422);
        }

        $this->queue($ids->all());

        AuditLogService::log($request->user(), 'quiz.codes_sent', $quiz, null, [
            'title' => $quiz->title,
            'count' => $ids->count(),
        ]);

        return $this->success(
            ['queued' => $ids->count()],
            $ids->count() === 1 ? 'Sending 1 code.' : "Sending {$ids->count()} codes.",
        );
    }

    /**
     * A new code for one candidate (lost the email, or it failed). Their old
     * code stops working once the new email has gone.
     */
    public function resend(Request $request, Quiz $quiz, QuizInvitation $invitation): JsonResponse
    {
        $this->authorize('resendCode', $quiz);
        $this->ensureOpenForChanges($quiz);

        if ($invitation->attempt()->exists()) {
            return $this->error('This candidate has already started the quiz, so a new code isn\'t needed.', [], 422);
        }

        $this->queue([$invitation->id]);

        AuditLogService::log($request->user(), 'quiz.code_resent', $quiz, null, [
            'title' => $quiz->title,
            'candidate_id' => $invitation->candidate_id,
            'email' => $invitation->candidate->email,
        ]);

        return $this->success(null, "Sending a new code to {$invitation->candidate->name}.");
    }

    /**
     * Mark as "Sending" first, then queue: with QUEUE_CONNECTION=sync each job
     * runs (and finishes) as it is dispatched.
     *
     * @param list<int> $ids
     */
    private function queue(array $ids): void
    {
        QuizInvitation::whereIn('id', $ids)->update(['email_status' => QuizInvitation::EMAIL_QUEUED, 'email_error' => null]);

        foreach ($ids as $id) {
            SendQuizAccessCode::dispatch($id);
        }
    }

    private function ensureOpenForChanges(Quiz $quiz): void
    {
        if ($quiz->status() === 'closed') {
            throw ValidationException::withMessages([
                'quiz' => "This quiz has closed, so its candidate list can't change.",
            ]);
        }
    }

    /**
     * Add the problems that need the whole list or the database: the same
     * email twice in the list, or already on this quiz. Also notes candidates
     * already known from an earlier quiz.
     *
     * @param list<array<string, mixed>> $items
     *
     * @return list<array<string, mixed>>
     */
    private function markAgainstQuiz(array $items, Quiz $quiz): array
    {
        $emails = array_values(array_filter(array_column($items, 'email')));
        $known = Candidate::whereIn('email', $emails)->pluck('id', 'email');
        $onQuiz = $quiz->invitations()->whereIn('candidate_id', $known->values())->pluck('candidate_id')->flip();

        $seen = [];
        foreach ($items as $i => $item) {
            $email = $item['email'];
            $items[$i]['known'] = $email !== '' && $known->has($email);
            if ($email === '') {
                continue;
            }
            if (isset($seen[$email])) {
                $items[$i]['errors'][] = "Same email as row {$seen[$email]}.";

                continue;
            }
            $seen[$email] = $item['row'];
            if ($known->has($email) && $onQuiz->has($known[$email])) {
                $items[$i]['errors'][] = 'Already on this quiz.';
            }
        }

        return $items;
    }
}
