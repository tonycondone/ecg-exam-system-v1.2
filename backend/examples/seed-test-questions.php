<?php

// Fills the local question bank with test questions for one job role, through
// the app's own QuestionService (versions, approvals and audit log as normal):
// 32 approved (14 easy, 10 medium, 8 hard), 6 pending approval and 3 drafts.
// Questions already in the bank are skipped (the app's duplicate rule), so it
// is safe to rerun.
//
// Run from the backend folder:
//   php examples/seed-test-questions.php [job role name] [admin email] [superadmin email]
// Defaults: Assistant RMO, csdadmin@test.com, csdsuperadmin@test.com

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\JobRole;
use App\Models\User;
use App\Services\QuestionService;
use Illuminate\Support\Facades\DB;

$jobRoleName = $argv[1] ?? 'Assistant RMO';
$adminEmail = $argv[2] ?? 'csdadmin@test.com';
$superadminEmail = $argv[3] ?? 'csdsuperadmin@test.com';

$jobRole = JobRole::with('subjects')->where('name', $jobRoleName)->first()
    ?? exit("No job role called \"{$jobRoleName}\".\n");
$subject = $jobRole->subjects->first()
    ?? exit("{$jobRoleName} has no subjects yet; add one first.\n");
$admin = User::where('email', $adminEmail)->first() ?? exit("No user {$adminEmail}.\n");
$superadmin = User::where('email', $superadminEmail)->first() ?? exit("No user {$superadminEmail}.\n");

if ($admin->directorate_id !== $jobRole->directorate_id || $superadmin->directorate_id !== $jobRole->directorate_id) {
    exit("Both accounts must belong to {$jobRoleName}'s directorate.\n");
}

/**
 * [question, options (empty = true/false), answer (letter or True/False), difficulty, explanation?].
 */
$approved = [
    // Easy
    ['What does ECG stand for?', ['Electricity Company of Ghana', 'Energy Commission of Ghana', 'Electrical Contractors Guild', 'Electric Grid Company'], 'A', 'easy'],
    ['Which unit is electricity consumption billed in?', ['Volts', 'Kilowatt-hours (kWh)', 'Amperes', 'Hertz'], 'B', 'easy'],
    ['A prepaid meter supplies electricity only while it has credit.', [], 'True', 'easy'],
    ['What should you ask for first when a customer calls about their account?', ['Their salary', 'Their account or meter number', 'Their age', 'Their employer'], 'B', 'easy'],
    ['Customers should be greeted politely even when they are angry.', [], 'True', 'easy'],
    ['Which of these is a sign of meter tampering?', ['A clean meter seal', 'A broken or missing seal', 'A working display', 'A meter number sticker'], 'B', 'easy'],
    ['It is acceptable to share one customer\'s account details with another customer.', [], 'False', 'easy', 'Customer information is confidential and is only given to the account holder or someone they authorise.'],
    ['What is the standard single-phase supply voltage to homes in Ghana?', ['110 V', '230 V', '400 V', '11 kV'], 'B', 'easy'],
    ['What should a customer do first if they see a fallen electricity wire?', ['Move it with a stick', 'Keep away and report it to ECG immediately', 'Cover it with a cloth', 'Wait for it to stop sparking'], 'B', 'easy'],
    ['A receipt should be issued for every payment received.', [], 'True', 'easy'],
    ['Which document confirms a customer has paid their bill?', ['A delivery note', 'An official receipt', 'A meter reading sheet', 'A complaint form'], 'B', 'easy'],
    ['Illegal connections are a safety risk as well as a revenue loss.', [], 'True', 'easy'],
    ['Which of these is a valid way to buy prepaid credit?', ['From an authorised vending point or approved mobile channel', 'From anyone selling codes on the street', 'By opening the meter', 'By calling a neighbour'], 'A', 'easy'],
    ['A customer complaint should be recorded even if it is resolved on the spot.', [], 'True', 'easy'],
    // Medium
    ['Which body approves electricity tariffs in Ghana?', ['Ghana Revenue Authority', 'Public Utilities Regulatory Commission (PURC)', 'Bank of Ghana', 'Ghana Standards Authority'], 'B', 'medium'],
    ['What is the main purpose of a meter reading?', ['To check the meter colour', 'To record consumption for accurate billing', 'To test the voltage', 'To register a new customer'], 'B', 'medium'],
    ['An estimated bill is issued when an actual meter reading could not be taken.', [], 'True', 'medium'],
    ['A customer disputes a very high bill. What is the best first step?', ['Disconnect the supply', 'Check the readings and billing history with the customer', 'Tell them to pay first and complain later', 'Close the complaint'], 'B', 'medium'],
    ['What does "arrears" mean on a customer account?', ['Credit in the customer\'s favour', 'Unpaid amounts from earlier bills', 'The meter\'s serial number', 'A new connection fee'], 'B', 'medium'],
    ['A disconnected customer may be reconnected once the debt is cleared or a payment arrangement is agreed.', [], 'True', 'medium'],
    ['Which of these most reduces commercial losses?', ['Fewer meter readings', 'Regular meter audits and tamper checks', 'Longer billing cycles', 'Accepting cash without receipts'], 'B', 'medium'],
    ['Customer data may be used for any purpose once it is collected.', [], 'False', 'medium', 'Personal data may only be used for the purpose it was collected for, under Ghana\'s Data Protection Act.'],
    ['What is a service connection?', ['The cable from the distribution network to the customer\'s meter', 'The customer\'s internal wiring', 'A substation', 'A billing account'], 'A', 'medium'],
    ['Why should a customer\'s identity be verified before account changes?', ['To slow down the process', 'To prevent fraud and protect the customer', 'To collect a fee', 'It is not necessary'], 'B', 'medium'],
    // Hard
    ['A postpaid customer\'s consumption suddenly drops by 80% with no change in occupancy. What is the most likely cause to investigate?', ['Seasonal weather', 'Meter tampering or bypass', 'A tariff change', 'A new bill format'], 'B', 'hard'],
    ['What is the difference between technical and commercial losses?', ['There is none', 'Technical losses come from the network itself; commercial losses come from theft, billing errors and unpaid bills', 'Technical losses are only in billing', 'Commercial losses only occur at substations'], 'B', 'hard'],
    ['A meter with a broken seal can be resealed without investigation if the customer apologises.', [], 'False', 'hard', 'A broken seal must be reported and investigated before resealing, as it may indicate tampering.'],
    ['A customer has been back-billed for unrecorded consumption. What must the back-bill be based on?', ['A guess', 'A documented calculation from evidence such as load assessment or past consumption', 'The officer\'s opinion', 'The highest bill in the area'], 'B', 'hard'],
    ['What does a revenue protection officer check first at a suspected illegal connection?', ['The customer\'s payment history only', 'That the site is safe, then gather evidence before disconnecting', 'The age of the building', 'Whether neighbours agree'], 'B', 'hard'],
    ['Collection efficiency measures the share of billed revenue that is actually collected.', [], 'True', 'hard'],
    ['Billing GHS 2,000,000 and collecting GHS 1,700,000 gives what collection efficiency?', ['70%', '80%', '85%', '117%'], 'C', 'hard'],
    ['Which control best stops a cashier from keeping cash without recording it?', ['Trusting experienced staff', 'Daily reconciliation of receipts against cash and bank deposits', 'Accepting only large notes', 'Letting customers write their own receipts'], 'B', 'hard'],
];

$pending = [
    ['What should be done when a prepaid meter rejects a valid token?', ['Tell the customer to buy another one', 'Check the meter and token details and escalate if needed', 'Open the meter', 'Close the complaint'], 'B', 'easy'],
    ['A customer may be charged a reconnection fee after disconnection for non-payment.', [], 'True', 'easy'],
    ['Which of these helps reduce long queues at customer service centres?', ['Fewer staff', 'Clear signage and digital payment options', 'Shorter opening hours', 'Refusing walk-in customers'], 'B', 'medium'],
    ['What is the purpose of a customer satisfaction survey?', ['To advertise products', 'To find out where service needs to improve', 'To collect debts', 'To read meters'], 'B', 'medium'],
    ['A loss rate of 25% on 400 GWh supplied means how much energy was lost?', ['25 GWh', '75 GWh', '100 GWh', '125 GWh'], 'C', 'hard'],
    ['Prepaid meters remove the need for revenue protection checks.', [], 'False', 'hard', 'Prepaid meters can still be bypassed or tampered with, so inspections are still needed.'],
];

$drafts = [
    ['What information belongs on a new connection application form?', ['The applicant\'s details, location and load requirement', 'Only the applicant\'s name', 'The neighbour\'s meter number', 'Nothing is needed'], 'A', 'easy'],
    ['A customer service officer may promise a reconnection time they cannot guarantee.', [], 'False', 'medium'],
    ['Which report would best show where commercial losses are highest?', ['A staff attendance report', 'Energy supplied versus energy billed per feeder or district', 'A fuel purchase report', 'A training schedule'], 'B', 'hard'],
];

$questions = app(QuestionService::class);

$toData = function (array $row) use ($jobRole, $subject): array {
    [$text, $options, $answer, $difficulty] = $row;
    $isTrueFalse = $options === [];

    return [
        'directorate_id' => $jobRole->directorate_id,
        'job_role_id' => $jobRole->id,
        'subject_id' => $subject->id,
        'question_text' => $text,
        'question_type' => $isTrueFalse ? 'true_false' : 'mcq',
        'options' => $isTrueFalse ? null : array_map(
            fn ($option, $i) => ['key' => chr(ord('A') + $i), 'text' => $option],
            $options,
            array_keys($options),
        ),
        'correct_answer' => $isTrueFalse ? strtolower($answer) : $answer,
        'difficulty' => $difficulty,
        'explanation' => $row[4] ?? null,
    ];
};

$counts = ['approved' => 0, 'pending' => 0, 'draft' => 0, 'skipped' => 0];

DB::transaction(function () use ($approved, $pending, $drafts, $questions, $jobRole, $toData, $admin, $superadmin, &$counts) {
    foreach (['approved' => $approved, 'pending' => $pending, 'draft' => $drafts] as $status => $rows) {
        foreach ($rows as $row) {
            // The app's own duplicate rule (rejected and archived questions don't count).
            if ($questions->duplicateOf($jobRole->id, $row[0])) {
                $counts['skipped']++;

                continue;
            }

            $question = $questions->create($toData($row), $admin);
            if ($status !== 'draft') {
                $question = $questions->submit($question, $admin);
            }
            if ($status === 'approved') {
                $questions->approve($question, $superadmin);
            }
            $counts[$status]++;
        }
    }
});

echo "{$jobRole->name} / {$subject->name}, written by {$admin->email}:\n";
echo "  added {$counts['approved']} approved, {$counts['pending']} pending, {$counts['draft']} drafts";
echo $counts['skipped'] ? " ({$counts['skipped']} already in the bank, skipped)\n" : "\n";

$available = app(App\Services\QuestionSetService::class)->available($jobRole);
echo '  approved now available for sets: ' . collect($available)->map(fn ($n, $d) => "{$n} {$d}")->implode(', ') . "\n";
