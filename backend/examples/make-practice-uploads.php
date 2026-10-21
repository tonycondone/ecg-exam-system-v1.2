<?php

// Builds three practice uploads for Assistant RMO in test-files/practice/:
//   1-new-questions.docx  15 new questions (6 easy, 5 medium, 4 hard), all valid
//   2-mixed.docx          12 questions: new ones, copies of file 1 and of the
//                         bank, a repeat, and mistakes to fix
//   3-word-numbering.docx 6 new questions using Word's automatic numbering
// and shows what the upload preview says for each file against the local bank
// as it is now (upload file 1 first, then files 1 again, 2 and 3).
// Run from the backend folder:  php examples/make-practice-uploads.php

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\JobRole;
use App\Models\User;
use App\Services\QuestionImport\Docx;
use App\Services\QuestionImport\QuestionDocumentParser;
use App\Services\QuestionService;
use App\Support\QuestionText;

$dir = __DIR__ . '/../../test-files/practice';
@mkdir($dir, 0777, true);

$new = [
    '1. What is the main role of a customer service officer?',
    'A. Repairing transformers',
    'B. Helping customers with accounts, bills, complaints and requests',
    'C. Climbing poles',
    'D. Setting tariffs',
    'Answer: B',
    'Difficulty: easy',
    '',
    '2. A customer\'s meter number is needed to buy prepaid credit for that meter.',
    'Answer: True',
    'Difficulty: easy',
    '',
    '3. Which of these is a polite way to end a customer call?',
    'A. Hanging up without a word',
    'B. Asking if there is anything else you can help with, then thanking them',
    'C. Telling them not to call again',
    'Answer: B',
    'Difficulty: easy',
    '',
    '4. Customers should be told how long their complaint is likely to take to resolve.',
    'Answer: True',
    'Difficulty: easy',
    '',
    '5. What is a "token" on a prepaid meter?',
    'A. A coin put into the meter',
    'B. A number code that loads purchased credit onto the meter',
    'C. The meter\'s serial number',
    'D. A customer ID card',
    'Answer: B',
    'Difficulty: easy',
    '',
    '6. Cash collected from customers can be kept overnight at home if the office is closed.',
    'Answer: False',
    'Difficulty: easy',
    'Explanation: Cash must be lodged or kept in approved secure storage, never taken home.',
    '',
    '7. What is the best response when a customer reports an outage?',
    'A. Tell them it is not your department',
    'B. Log the fault with location details and give them a reference number',
    'C. Ask them to call back tomorrow',
    'Answer: B',
    'Difficulty: medium',
    '',
    '8. Why are customer records kept up to date?',
    'A. To make the database larger',
    'B. So bills, notices and contacts reach the right customer',
    'C. It is only needed once a year',
    'Answer: B',
    'Difficulty: medium',
    '',
    '9. A change of account name needs proof that the new holder occupies or owns the premises.',
    'Answer: True',
    'Difficulty: medium',
    '',
    '10. What should be done before disconnecting a customer for non-payment?',
    'A. Nothing, disconnect immediately',
    'B. Confirm the debt and follow the notice procedure',
    'C. Ask a neighbour',
    'Answer: B',
    'Difficulty: medium',
    '',
    '11. Which channel lets customers report faults at any time of day?',
    'A. Only the office counter',
    'B. The customer call centre and digital channels',
    'C. Post',
    'Answer: B',
    'Difficulty: medium',
    '',
    '12. A meter that reads 12,450 kWh this month and 12,150 kWh last month shows how much consumption?',
    'A. 30 kWh',
    'B. 300 kWh',
    'C. 3,000 kWh',
    'D. 24,600 kWh',
    'Answer: B',
    'Difficulty: hard',
    '',
    '13. A sudden rise in complaints from one area most likely points to what?',
    'A. A local network or billing problem worth investigating',
    'B. Customers being difficult',
    'C. Nothing in particular',
    'Answer: A',
    'Difficulty: hard',
    '',
    '14. Waiving a customer\'s debt without written approval is acceptable if the officer feels sorry for them.',
    'Answer: False',
    'Difficulty: hard',
    '',
    '15. Which record best supports a back-billing claim in a tampering case?',
    'A. A verbal report',
    'B. Dated photos, inspection report, seal numbers and consumption history',
    'C. A neighbour\'s opinion',
    'Answer: B',
    'Difficulty: hard',
];

$mixed = [
    'Practice upload 2 - mixed (upload practice 1 first)',
    '',
    // New.
    '1. What should an officer do if they cannot answer a customer\'s question?',
    'A. Guess an answer',
    'B. Find out from the right person and get back to the customer',
    'C. End the conversation',
    'Answer: B',
    '',
    // New.
    '2. Customers must receive a receipt for reconnection fees paid.',
    'Answer: True',
    '',
    // Copy of practice 1, question 2, different capitals and no full stop.
    '3. a customer\'s METER number is needed to buy prepaid credit for that meter',
    'Answer: True',
    '',
    // Copy of practice 1, question 7, extra spaces.
    '4. What is the best   response when a customer reports an   outage?',
    'A. Tell them it is not your department',
    'B. Log the fault with location details and give them a reference number',
    'Answer: B',
    '',
    // Copy of practice 1, question 12, without the question mark.
    '5. A meter that reads 12,450 kWh this month and 12,150 kWh last month shows how much consumption',
    'A. 30 kWh',
    'B. 300 kWh',
    'Answer: B',
    '',
    // Copy of a question already in the bank before the practice files
    // (different capitals and no question mark).
    '6. WHAT DOES "ARREARS" MEAN ON A CUSTOMER ACCOUNT',
    'A. Credit in the customer\'s favour',
    'B. Unpaid amounts from earlier bills',
    'Answer: B',
    '',
    // Copy of a question already in the bank, exactly.
    '7. Illegal connections are a safety risk as well as a revenue loss.',
    'Answer: True',
    '',
    // New.
    '8. Which of these protects a customer\'s personal data?',
    'A. Reading their details aloud in a busy hall',
    'B. Sharing only with the account holder after confirming their identity',
    'C. Posting it on a notice board',
    'Answer: B',
    'Difficulty: hard',
    '',
    // Repeats question 1 of this document.
    '9. what should an officer do if they cannot answer a customer\'s question',
    'A. Guess an answer',
    'B. Find out from the right person and get back to the customer',
    'Answer: B',
    '',
    // Mistake: no answer.
    '10. Which form is used to apply for a new connection?',
    'A. The new connection application form',
    'B. A complaint form',
    '',
    // Mistake: answer is not one of the options.
    '11. How many phases does a standard home supply have?',
    'A. One',
    'B. Three',
    'Answer: D',
    '',
    // Mistake: written answer (only multiple choice and true/false are used).
    '12. Describe how you would calm an angry customer.',
    'Answer: Listen, apologise for the trouble and explain the next steps.',
];

$files = [
    '1-new-questions.docx' => array_merge(['Practice upload 1 - 15 new Assistant RMO questions', ''], $new),
    '2-mixed.docx' => $mixed,
];
foreach ($files as $name => $paragraphs) {
    file_put_contents("{$dir}/{$name}", Docx::build($paragraphs));
}

// File 3 uses Word's own numbered list (questions) with a lettered sub-list
// (options), like a document typed with Word's numbering buttons instead of
// typed "1." and "A.".
$numbered = ['Practice upload 3 - Word automatic numbering', ''];
foreach ([
        ['Which document shows a customer how much they owe?', ['A bill or statement', 'A meter seal', 'A token'], 'Answer: A', 'Difficulty: easy'],
        ['A customer may choose who else can ask about their account.', [], 'Answer: True', 'Difficulty: easy'],
        ['What does a negative balance on a postpaid account usually mean?', ['The customer owes money', 'The customer is in credit', 'The meter is broken'], 'Answer: A', 'Difficulty: medium'],
        ['What should be checked first when a prepaid customer says they have no power?', ['Whether the meter has credit and shows an error', 'Their bank balance', 'Their phone number'], 'Answer: A', 'Difficulty: medium'],
        ['A complaint can be closed before the customer is told the outcome.', [], 'Answer: False', 'Difficulty: medium'],
        ['Collecting GHS 450,000 of GHS 500,000 billed is what collection efficiency?', ['45%', '90%', '95%', '111%'], 'Answer: B', 'Difficulty: hard'],
    ] as [$question, $options, $answer, $difficulty]) {
    $numbered[] = ['text' => $question, 'list' => ['id' => '1', 'level' => 0]];
    foreach ($options as $option) {
        $numbered[] = ['text' => $option, 'list' => ['id' => '1', 'level' => 1]];
    }
    array_push($numbered, $answer, $difficulty, '');
}
file_put_contents("{$dir}/3-word-numbering.docx", Docx::build($numbered));

// What the preview says for each file, as csdadmin, against the bank now.
$jobRole = JobRole::where('name', 'Assistant RMO')->firstOrFail();
$admin = User::where('email', 'csdadmin@test.com')->firstOrFail();
$questions = app(QuestionService::class);
$parser = new QuestionDocumentParser;

foreach (['1-new-questions.docx', '2-mixed.docx', '3-word-numbering.docx'] as $name) {
    $items = $parser->parse(Docx::paragraphs("{$dir}/{$name}"), ['difficulty' => 'medium']);
    $seen = [];
    echo "\n{$name}: " . count($items) . " questions\n";
    foreach ($items as $item) {
        $key = QuestionText::key($item['question_text']);
        $problem = $item['errors'][0] ?? null;
        if (! $problem && isset($seen[$key])) {
            $problem = "Same as question {$seen[$key]} in this document.";
        } elseif (! $problem) {
            $seen[$key] = $item['number'];
            $duplicate = $questions->duplicateOf($jobRole->id, $item['question_text']);
            $problem = $duplicate ? QuestionService::duplicateMessage($duplicate, $admin) : null;
        }
        printf("  %2d. %-6s %-11s %-7s %s\n", $item['number'], $item['question_type'], (string) $item['correct_answer'], $item['difficulty'], $problem ?? 'ready');
    }
}
