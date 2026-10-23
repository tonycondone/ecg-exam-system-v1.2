<?php

// Builds two more test documents in test-files/ and checks how each reads:
//   ecg-30-questions-by-difficulty.docx  15 easy, 10 medium, 5 hard (all valid)
//   ecg-questions-with-mistakes.docx     6 questions, 5 with deliberate problems
// Run from the backend folder:  php examples/make-sample-banks.php

require __DIR__ . '/../vendor/autoload.php';

use App\Services\QuestionImport\Docx;
use App\Services\QuestionImport\QuestionDocumentParser;

/** [question, options (empty for true/false), answer, difficulty] */
$bank = [
    // Easy
    ['What colour identifies the earth conductor?', ['Red', 'Blue', 'Green and yellow', 'Black'], 'C', 'easy'],
    ['Personal protective equipment must be inspected before every use.', [], 'True', 'easy'],
    ['Which of these is a conductor?', ['Rubber', 'Copper', 'Glass', 'Dry wood'], 'B', 'easy'],
    ['Rubber gloves alone make it safe to work on a live line.', [], 'False', 'easy'],
    ['What does PPE stand for?', ['Personal protective equipment', 'Power plant equipment', 'Primary phase electrode', 'Portable power extension'], 'A', 'easy'],
    ['A safety helmet should be worn on every work site.', [], 'True', 'easy'],
    ['Which unit measures electrical current?', ['Volt', 'Ohm', 'Ampere', 'Watt'], 'C', 'easy'],
    ['Which unit measures voltage?', ['Volt', 'Ampere', 'Hertz', 'Joule'], 'A', 'easy'],
    ['Water is a good insulator.', [], 'False', 'easy'],
    ['What must you wear when working at height?', ['A safety harness', 'Sandals', 'A cap', 'Nothing extra'], 'A', 'easy'],
    ['Overhead lines should always be treated as live until proven dead.', [], 'True', 'easy'],
    ['What is the frequency of the Ghana mains supply?', ['25 Hz', '50 Hz', '60 Hz', '100 Hz'], 'B', 'easy'],
    ['A damaged ladder may be used if the damage is small.', [], 'False', 'easy'],
    ['Who should switch off a circuit before maintenance?', ['Any customer', 'An authorised person', 'A passer-by', 'Nobody'], 'B', 'easy'],
    ['Warning signs must be placed around an open excavation.', [], 'True', 'easy'],
    // Medium
    ['What is the purpose of a permit-to-work?', ['To record the start time', 'To confirm equipment is isolated and safe before work', 'To order parts', 'To pay overtime'], 'B', 'medium'],
    ['Which device protects a distribution transformer from overcurrent?', ['Lightning arrester', 'Drop-out fuse', 'Insulator', 'Cross-arm'], 'B', 'medium'],
    ['A step-down transformer increases voltage.', [], 'False', 'medium'],
    ['Which voltage do ECG 11 kV feeders carry?', ['230 V', '400 V', '11,000 V', '33,000 V'], 'C', 'medium'],
    ['What does a lightning arrester do?', ['Stores energy', 'Diverts surge voltage to earth', 'Measures current', 'Steps up voltage'], 'B', 'medium'],
    ['A line must be tested dead before earths are applied.', [], 'True', 'medium'],
    ['What is the standard low-voltage supply between phases in Ghana?', ['230 V', '400 V', '110 V', '11 kV'], 'B', 'medium'],
    ['Which instrument tests insulation resistance?', ['Ammeter', 'Insulation tester (megger)', 'Wattmeter', 'Frequency meter'], 'B', 'medium'],
    ['Earthing equipment may be removed once the permit is issued.', [], 'False', 'medium'],
    ['What is the main cause of transformer overheating?', ['Low load', 'Overloading', 'Clean oil', 'Cool weather'], 'B', 'medium'],
    // Hard
    ['Why must a line be earthed at the work site even after it is switched off?', ['To make it easier to climb', 'To discharge stored or induced energy and guard against re-energising', 'To measure the voltage', 'To reduce cable weight'], 'B', 'hard'],
    ['Induced voltage can appear on a dead line running parallel to a live one.', [], 'True', 'hard'],
    ['In a balanced three-phase system, what is the current in the neutral?', ['Equal to one phase current', 'Zero', 'Twice the phase current', 'Equal to the line voltage'], 'B', 'hard'],
    ['What does a Buchholz relay detect in an oil-filled transformer?', ['High ambient temperature', 'Gas build-up from internal faults', 'Low supply frequency', 'Customer meter tampering'], 'B', 'hard'],
    ['Back-feed from a customer generator can energise a line that has been isolated at the substation.', [], 'True', 'hard'],
];

$p = ['ECG Lineman - 30 test questions (15 easy, 10 medium, 5 hard)', ''];
foreach ($bank as $i => [$question, $options, $answer, $difficulty]) {
    $p[] = ($i + 1) . '. ' . $question;
    foreach ($options as $k => $option) {
        $p[] = chr(ord('A') + $k) . '. ' . $option;
    }
    $p[] = 'Answer: ' . $answer;
    $p[] = 'Difficulty: ' . $difficulty;
    $p[] = '';
}

$mistakes = [
    'ECG test upload - questions with deliberate mistakes',
    '',
    '1. Which unit measures resistance?',
    'A. Ohm',
    'B. Volt',
    'Answer: A',
    '',
    '2. Which is the correct earth colour?',
    'A. Red',
    'B. Green and yellow',
    'Answer: D',
    '',
    '3. Name two items of PPE a lineman wears.',
    'Answer: A helmet and gloves.',
    '',
    '4. A transformer changes voltage.',
    '',
    '5. Which of these is an insulator?',
    'A. Copper',
    'Answer: A',
    '',
    '6. Which of these is a conductor?',
    'A. Glass *',
    'B. Aluminium *',
    'C. Rubber',
];

$files = [
    'ecg-30-questions-by-difficulty.docx' => $p,
    'ecg-questions-with-mistakes.docx' => $mistakes,
];

$parser = new QuestionDocumentParser;
foreach ($files as $name => $paragraphs) {
    $out = __DIR__ . '/../../test-files/' . $name;
    file_put_contents($out, Docx::build($paragraphs));

    $questions = $parser->parse(Docx::paragraphs($out), ['difficulty' => 'medium']);
    $byDifficulty = array_count_values(array_column($questions, 'difficulty'));
    $problems = array_filter($questions, fn ($q) => $q['errors'] !== []);
    echo "{$name}: " . count($questions) . ' questions ('
        . implode(', ', array_map(fn ($k, $v) => "{$v} {$k}", array_keys($byDifficulty), $byDifficulty))
        . '), ' . count($problems) . " need fixing\n";
    foreach ($problems as $q) {
        echo "   {$q['number']}) " . $q['errors'][0] . "\n";
    }
}
