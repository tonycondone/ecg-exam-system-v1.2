<?php

namespace App\Http\Controllers\Api;

use App\Enums\QuestionType;
use App\Http\Controllers\Controller;
use App\Models\JobRole;
use App\Models\Question;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\QuestionImport\Docx;
use App\Services\QuestionImport\QuestionDocumentParser;
use App\Services\QuestionService;
use App\Support\QuestionText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Bulk upload of questions from a Word document, for admins and superadmins.
 *
 *   1. preview: read the document and show what was understood (type,
 *      options, the answer picked, problems) - nothing is saved.
 *   2. store:   save the questions the author confirmed, each going straight
 *      to Pending review (created as a draft and submitted, exactly like
 *      the manual "Submit for review"), all in one transaction.
 *
 * Questions are filed under one job role and subject chosen on the page,
 * always in the author's own directorate.
 */
class QuestionImportController extends Controller
{
    public function __construct(
        private QuestionService $questions,
        private QuestionDocumentParser $parser,
    ) {}

    public function preview(Request $request): JsonResponse
    {
        $this->authorize('create', Question::class);

        $data = $request->validate([
            ...$this->placementRules($request),
            'file' => ['required', 'file', 'max:5120', function ($attribute, $file, $fail) {
                if (strtolower($file->getClientOriginalExtension()) !== 'docx') {
                    $fail('Upload a Word document saved as .docx.');
                }
            }],
            'difficulty' => ['required', 'in:easy,medium,hard'],
        ], $this->messages());

        try {
            $paragraphs = Docx::paragraphs($data['file']->getRealPath());
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        $items = $this->parser->parse($paragraphs, ['difficulty' => $data['difficulty']]);

        if ($items === []) {
            throw ValidationException::withMessages([
                'file' => 'No questions were found. Number each question (1. 2. 3.) and put "Answer: ..." under it.',
            ]);
        }
        if (count($items) > QuestionDocumentParser::MAX_QUESTIONS) {
            throw ValidationException::withMessages([
                'file' => 'This document has ' . count($items) . ' questions. Upload at most ' . QuestionDocumentParser::MAX_QUESTIONS . ' at a time.',
            ]);
        }

        $items = $this->markDuplicates($items, (int) $data['job_role_id'], $request->user());

        $ready = count(array_filter($items, fn ($q) => $q['errors'] === []));

        return $this->success([
            'questions' => $items,
            'summary' => ['total' => count($items), 'ready' => $ready, 'with_problems' => count($items) - $ready],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Question::class);

        $data = $request->validate([
            ...$this->placementRules($request),
            'file_name' => ['nullable', 'string', 'max:255'],
            'questions' => ['required', 'array', 'min:1', 'max:' . QuestionDocumentParser::MAX_QUESTIONS],
            // Checked again on save: the bank may have changed since the preview.
            'questions.*.question_text' => ['required', 'string', function ($attribute, $value, $fail) use ($request) {
                $index = (int) explode('.', $attribute)[1];
                $key = QuestionText::key((string) $value);
                foreach (array_slice((array) $request->input('questions'), 0, $index) as $i => $earlier) {
                    if (QuestionText::key((string) ($earlier['question_text'] ?? '')) === $key) {
                        return $fail('Question ' . ($index + 1) . ' is the same as question ' . ($i + 1) . '.');
                    }
                }
                $duplicate = $this->questions->duplicateOf((int) $request->input('job_role_id'), (string) $value);
                if ($duplicate) {
                    $fail('Question ' . ($index + 1) . ': ' . lcfirst(QuestionService::duplicateMessage($duplicate, $request->user())));
                }
            }],
            'questions.*.question_type' => ['required', Rule::in(QuestionType::creatable())],
            // Options only matter for multiple choice; true/false questions have none.
            'questions.*.options' => ['exclude_unless:questions.*.question_type,mcq', 'required', 'array', 'min:2'],
            'questions.*.options.*.key' => ['required', 'string', 'max:2'],
            'questions.*.options.*.text' => ['required', 'string'],
            'questions.*.correct_answer' => ['required', 'string', function ($attribute, $value, $fail) use ($request) {
                $index = (int) explode('.', $attribute)[1];
                $question = $request->input("questions.$index");
                if (($question['question_type'] ?? null) === 'mcq'
                    && ! in_array($value, array_column($question['options'] ?? [], 'key'), true)) {
                    $fail('Question ' . ($index + 1) . ': the answer must be one of its options.');
                }
                if (($question['question_type'] ?? null) === 'true_false' && ! in_array($value, ['true', 'false'], true)) {
                    $fail('Question ' . ($index + 1) . ': a true/false answer must be true or false.');
                }
            }],
            'questions.*.difficulty' => ['required', 'in:easy,medium,hard'],
            'questions.*.explanation' => ['nullable', 'string'],
        ], $this->messages());

        $user = $request->user();
        $placement = [
            'directorate_id' => $user->directorate_id,
            'job_role_id' => (int) $data['job_role_id'],
            'subject_id' => (int) $data['subject_id'],
        ];

        $created = DB::transaction(function () use ($data, $placement, $user) {
            $count = 0;
            foreach ($data['questions'] as $item) {
                $question = $this->questions->create([
                    ...$placement,
                    'question_text' => $item['question_text'],
                    'question_type' => $item['question_type'],
                    'options' => $item['question_type'] === 'mcq' ? array_values($item['options']) : null,
                    'correct_answer' => $item['correct_answer'],
                    'difficulty' => $item['difficulty'],
                    'explanation' => $item['explanation'] ?? null,
                ], $user);
                $this->questions->submit($question, $user);
                $count++;
            }

            return $count;
        });

        $jobRole = JobRole::find($placement['job_role_id']);
        AuditLogService::log($user, 'question.imported', $jobRole, null, [
            'count' => $created,
            'file' => $data['file_name'] ?? null,
            'job_role_id' => $placement['job_role_id'],
            'subject_id' => $placement['subject_id'],
        ]);

        return $this->success(
            ['created' => $created],
            $created === 1 ? '1 question was sent for approval.' : "{$created} questions were sent for approval.",
            201,
        );
    }

    /**
     * A sample document showing every supported layout.
     */
    public function template(): Response
    {
        $docx = Docx::build([
            'ECG question bank - sample upload',
            'Number each question. Put the options under it, then the answer. Delete these instructions before uploading.',
            '',
            '1. What must you wear when working at height?',
            'A. A safety harness',
            'B. Nothing',
            'C. A cap',
            'D. Sandals',
            'Answer: A',
            '',
            '2. The earth conductor is coloured green and yellow.',
            'Answer: True',
            '',
            '3. Which voltage is used on ECG 11 kV feeders?',
            'A. 230 V',
            'B. 11,000 V *',
            'C. 400 V',
            'Difficulty: medium',
            '',
            '4. Why must a line be earthed at the work site after it is switched off?',
            'A. To make the line easier to climb',
            'B. To discharge stored energy and protect against accidental re-energising',
            'C. To measure the voltage',
            'Answer: B',
            'Difficulty: hard',
            'Explanation: Stored or induced charge can remain after switching off.',
        ]);

        return response($docx, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Content-Disposition' => 'attachment; filename="question-upload-sample.docx"',
        ]);
    }

    /**
     * Add a problem to every question already in the bank for this job role,
     * or repeated earlier in the same document, so it isn't uploaded twice.
     *
     * @param list<array<string, mixed>> $items
     *
     * @return list<array<string, mixed>>
     */
    private function markDuplicates(array $items, int $jobRoleId, User $user): array
    {
        $seen = [];
        foreach ($items as $i => $item) {
            if (trim($item['question_text']) === '') {
                continue;
            }

            $key = QuestionText::key($item['question_text']);
            if (isset($seen[$key])) {
                $items[$i]['errors'][] = "This is the same as question {$seen[$key]} in this document.";

                continue;
            }
            $seen[$key] = $item['number'];

            $duplicate = $this->questions->duplicateOf($jobRoleId, $item['question_text']);
            if ($duplicate) {
                $items[$i]['errors'][] = QuestionService::duplicateMessage($duplicate, $user);
            }
        }

        return $items;
    }

    /**
     * The job role and subject must sit in the author's own directorate.
     */
    private function placementRules(Request $request): array
    {
        return [
            'job_role_id' => [
                'required',
                Rule::exists('job_roles', 'id')->where('directorate_id', $request->user()->directorate_id),
            ],
            'subject_id' => [
                'required',
                Rule::exists('subjects', 'id')->where('job_role_id', $request->input('job_role_id')),
            ],
        ];
    }

    private function messages(): array
    {
        return [
            'job_role_id.exists' => 'Choose a job role from your directorate.',
            'subject_id.exists' => 'Choose a subject from the selected job role.',
            'file.required' => 'Choose a Word document to upload.',
            'file.max' => 'The document is larger than 5 MB.',
        ];
    }
}
