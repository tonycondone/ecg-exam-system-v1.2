<?php

// Builds test-files/ecg-duplicate-check.docx for trying the duplicate check
// with bulk upload, then shows what the upload preview will say for each
// question against the local bank (as the admin who uploads it).
// Run from the backend folder after examples/seed-test-questions.php:
//   php examples/make-duplicate-samples.php [job role name] [admin email]

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\JobRole;
use App\Models\User;
use App\Services\QuestionImport\Docx;
use App\Services\QuestionImport\QuestionDocumentParser;
use App\Services\QuestionService;
use App\Support\QuestionText;

$jobRole = JobRole::where('name', $argv[1] ?? 'Assistant RMO')->firstOrFail();
$admin = User::where('email', $argv[2] ?? 'csdadmin@test.com')->firstOrFail();

$out = __DIR__ . '/../../test-files/ecg-duplicate-check.docx';
file_put_contents($out, Docx::build([
    'ECG duplicate check - test upload (Assistant RMO)',
    '',
    // Only a rejected copy exists: rejected questions don't count.
    '1. What does ECG stand for?',
    'A. Electricity Company of Ghana',
    'B. Energy Commission of Ghana',
    'Answer: A',
    '',
    // Exactly as in the bank (approved).
    '2. Which unit is electricity consumption billed in?',
    'A. Volts',
    'B. Kilowatt-hours (kWh)',
    'C. Amperes',
    'Answer: B',
    '',
    // Same as an approved question, different capitals, spacing, no full stop.
    '3.   a PREPAID meter supplies   electricity only while it has credit',
    'Answer: True',
    '',
    // Same as an approved question without its question mark.
    '4. Which body approves electricity tariffs in Ghana',
    'A. Bank of Ghana',
    'B. Public Utilities Regulatory Commission (PURC)',
    'Answer: B',
    '',
    // Same as a question waiting for approval.
    '5. Prepaid meters remove the need for revenue protection checks.',
    'Answer: False',
    '',
    // Same as a draft.
    '6. A customer service officer may promise a reconnection time they cannot guarantee.',
    'Answer: False',
    '',
    // New.
    '7. How should a customer report a suspected faulty meter?',
    'A. Open the meter and check it',
    'B. Contact ECG customer service so it can be inspected',
    'C. Ignore it',
    'Answer: B',
    'Difficulty: easy',
    '',
    // New.
    '8. Customers can pay their bills through approved mobile money channels.',
    'Answer: True',
    '',
    // Repeats question 7 in this document.
    '9. HOW should a customer report a suspected faulty meter',
    'A. Open the meter and check it',
    'B. Contact ECG customer service so it can be inspected',
    'Answer: B',
    '',
    // Same meaning as an approved question, different words: not caught.
    '10. What unit is used to bill electricity consumption?',
    'A. Kilowatt-hours (kWh)',
    'B. Volts',
    'Answer: A',
]));

// What the preview will say (same steps as QuestionImportController::preview).
$questions = app(QuestionService::class);
$items = (new QuestionDocumentParser)->parse(Docx::paragraphs($out), ['difficulty' => 'medium']);
$seen = [];
foreach ($items as $item) {
    $key = QuestionText::key($item['question_text']);
    $result = $item['errors'][0] ?? null;
    if (! $result && isset($seen[$key])) {
        $result = "This is the same as question {$seen[$key]} in this document.";
    } elseif (! $result) {
        $seen[$key] = $item['number'];
        $duplicate = $questions->duplicateOf($jobRole->id, $item['question_text']);
        $result = $duplicate ? QuestionService::duplicateMessage($duplicate, $admin) : null;
    }
    printf("%2d. %-9s %s\n", $item['number'], $result ? 'PROBLEM' : 'ready', $result ?? '');
}
echo "\nSaved " . realpath($out) . "\n";
