<?php

// Builds test-files/ecg-test-questions.docx (10 questions) and checks it reads cleanly.
// Run from the backend folder:  php examples/make-test-questions.php

require __DIR__ . '/../vendor/autoload.php';

use App\Services\QuestionImport\Docx;
use App\Services\QuestionImport\QuestionDocumentParser;

$out = __DIR__ . '/../../test-files/ecg-test-questions.docx';
@mkdir(dirname($out), 0777, true);

file_put_contents($out, Docx::build([
    'ECG Lineman - Safety and Network Basics (test upload)',
    '',
    '1. What is the first thing a lineman must do before working on a de-energised line?',
    'A. Start the work immediately',
    'B. Test the line to confirm it is dead, then earth it',
    'C. Call the customer',
    'D. Remove the meter',
    'Answer: B',
    '',
    '2. Personal protective equipment (PPE) must be inspected before every use.',
    'Answer: True',
    '',
    '3. Which colour identifies the earth conductor in a standard installation?',
    'A. Red',
    'B. Blue',
    'C. Green and yellow',
    'D. Black',
    'Answer: Green and yellow',
    '',
    '4. Which voltage do ECG 11 kV feeders carry?',
    'A. 230 V',
    'B. 400 V',
    'C. 11,000 V *',
    'D. 33,000 V',
    'Marks: 2',
    '',
    '5. It is safe to work on a live line if you are wearing rubber gloves alone.',
    'Answer: False',
    'Explanation: Live-line work needs approved procedures, tools and authorisation, not gloves alone.',
    '',
    '6. What is the purpose of a permit-to-work?',
    'A. To record the time a job starts',
    'B. To confirm the equipment is isolated and safe before work begins',
    'C. To order replacement parts',
    'Answer: B',
    'Difficulty: easy',
    '',
    '7. Explain why a line must be earthed at the work site even after it has been switched off.',
    'Answer: It discharges stored or induced energy and protects the worker if the line is re-energised by mistake.',
    'Marks: 5',
    'Difficulty: hard',
    '',
    '8. Which device protects a distribution transformer from overcurrent?',
    'A. Lightning arrester',
    'B. Drop-out fuse',
    'C. Insulator',
    'D. Cross-arm',
    'Answer: B',
    '',
    '9. A step-down transformer increases voltage.',
    'Answer: False',
    'Difficulty: easy',
    '',
    '10. Name two hazards a lineman should check for before climbing a pole.',
    'Answer: For example: a rotten or cracked pole, damaged or loose stays, nearby live conductors, bad weather or wasps nests.',
    'Marks: 4',
]));

$questions = (new QuestionDocumentParser)->parse(Docx::paragraphs($out), ['marks' => 1, 'difficulty' => 'medium']);
foreach ($questions as $q) {
    printf(
        "%2d) %-11s answer=%-6s marks=%d %-6s %s\n",
        $q['number'],
        $q['question_type'],
        mb_strimwidth((string) $q['correct_answer'], 0, 6, '…'),
        $q['marks'],
        $q['difficulty'],
        $q['errors'] ? 'PROBLEMS: ' . implode(' ', $q['errors']) : 'ready',
    );
}
echo PHP_EOL . 'Saved ' . realpath($out) . PHP_EOL;
