<?php

// Builds a pack of sample upload documents in test-files/samples/ and checks
// each against the local bank with the upload preview's rules (parser +
// duplicate check), so every question should come out "ready".
//
//   assistant-rmo-customer-service.docx    20 questions (8 easy, 7 medium, 5 hard)
//   assistant-rmo-billing-metering.docx    15 questions, Word automatic numbering,
//                                          answers given as letter, option text or *
//   senior-it-network.docx                 10 questions  (subject: Network (CISCO))
//   senior-it-security-compliance.docx      8 questions  (subject: Security Compliance)
//   senior-it-application-support.docx      8 questions  (subject: Application Support)
//
// Run from the backend folder:  php examples/make-sample-pack.php

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\JobRole;
use App\Services\QuestionImport\Docx;
use App\Services\QuestionImport\QuestionDocumentParser;
use App\Services\QuestionService;
use App\Support\QuestionText;

$dir = __DIR__ . '/../../test-files/samples';
@mkdir($dir, 0777, true);

/**
 * Typed layout: "1. question", "A. option", "Answer: B", optional
 * "Difficulty:" and "Explanation:". Rows: [question, options ([] = true/false), answer, difficulty, explanation?].
 */
function typed(string $title, array $rows): array
{
    $p = [$title, ''];
    foreach ($rows as $i => $row) {
        [$question, $options, $answer, $difficulty] = $row;
        $p[] = ($i + 1) . '. ' . $question;
        foreach ($options as $k => $option) {
            $p[] = chr(ord('A') + $k) . '. ' . $option;
        }
        $p[] = 'Answer: ' . $answer;
        $p[] = 'Difficulty: ' . $difficulty;
        if (isset($row[4])) {
            $p[] = 'Explanation: ' . $row[4];
        }
        $p[] = '';
    }

    return $p;
}

$customerService = [
    // Easy
    ['What is the first thing to do when a customer arrives at the service counter?', ['Ask for payment', 'Greet them and ask how you can help', 'Ask them to wait outside', 'Hand them a form without speaking'], 'B', 'easy'],
    ['Customers should be given a reference number when they log a complaint.', [], 'True', 'easy'],
    ['Which of these is an example of active listening?', ['Interrupting to finish their sentence', 'Repeating back the main point to confirm you understood', 'Looking at your phone', 'Talking about your own problems'], 'B', 'easy'],
    ['It is acceptable to argue with a customer to prove they are wrong.', [], 'False', 'easy'],
    ['Which information is needed to trace a customer\'s account quickly?', ['Their favourite colour', 'Their account or meter number', 'Their car registration', 'Their school'], 'B', 'easy'],
    ['A customer service officer should wear their staff ID while on duty.', [], 'True', 'easy'],
    ['What should you do if you promise to call a customer back?', ['Forget about it', 'Call back at the agreed time', 'Ask a customer to call you instead', 'Wait for them to complain again'], 'B', 'easy'],
    ['Customer complaints are a useful source of information for improving service.', [], 'True', 'easy'],
    // Medium
    ['A customer is shouting about a disconnection. What is the best first response?', ['Shout back', 'Stay calm, listen, and acknowledge their frustration', 'Walk away', 'Call security immediately'], 'B', 'medium'],
    ['Which of these is a good way to explain a complicated bill to a customer?', ['Use technical terms only', 'Go through it line by line in plain language', 'Tell them to read it at home', 'Say it is too complicated to explain'], 'B', 'medium'],
    ['A complaint that cannot be solved at the counter should be escalated with all the details recorded.', [], 'True', 'medium'],
    ['What is the main purpose of a service level target, such as resolving faults within a set time?', ['To punish staff', 'To set clear expectations and measure service', 'To reduce the number of customers', 'To increase tariffs'], 'B', 'medium'],
    ['A customer asks for another person\'s account balance. What should you do?', ['Give it if they know the account number', 'Refuse politely unless they are authorised by the account holder', 'Give an estimate', 'Ask them to guess'], 'B', 'medium'],
    ['Customer feedback should only be collected when service is good.', [], 'False', 'medium'],
    ['Which of these best reduces repeat complaints about the same problem?', ['Closing complaints quickly without checking', 'Fixing the root cause and confirming with the customer', 'Asking customers not to complain', 'Moving complaints to another office'], 'B', 'medium'],
    // Hard
    ['Three customers on the same street report low voltage in one week. What should the officer do?', ['Treat each as a separate issue', 'Log them together and escalate to the technical team as a possible network fault', 'Tell them to buy stabilisers', 'Ignore it until more people call'], 'B', 'hard'],
    ['An officer realises they gave a customer wrong information yesterday. What is the right action?', ['Hope the customer does not notice', 'Contact the customer, correct it and record what happened', 'Blame the system', 'Wait for the customer to return'], 'B', 'hard'],
    ['First-contact resolution measures the share of issues solved without the customer needing to come back or call again.', [], 'True', 'hard'],
    ['If 180 of 240 complaints are resolved at first contact, what is the first-contact resolution rate?', ['60%', '70%', '75%', '80%'], 'C', 'hard'],
    ['Offering a customer a refund or credit without following the approval process is acceptable if it ends the complaint quickly.', [], 'False', 'hard', 'Refunds and credits need the approved process so they are fair, recorded and auditable.'],
];

// Word's own numbering (questions) with a lettered sub-list (options), and the
// answer given three ways: a letter, the option's text, or * on the option.
$billing = [
    ['What does kWh stand for?', ['Kilowatt-hour', 'Kilovolt-hour', 'Kilowatt-height'], 'Answer: A', 'easy'],
    ['A prepaid customer pays for electricity before using it.', [], 'Answer: True', 'easy'],
    ['Which of these appears on a postpaid bill?', ['The previous and present meter readings', 'The customer\'s salary', 'The meter reader\'s phone number'], 'Answer: The previous and present meter readings', 'easy'],
    ['Where should a customer look to check their remaining prepaid credit?', ['The meter display or keypad unit *', 'The electricity pole', 'The bill from last year'], null, 'easy'],
    ['A meter seal is used to show whether the meter has been opened.', [], 'Answer: True', 'easy'],
    ['What is a "service charge" on a bill?', ['A fixed charge applied regardless of consumption', 'A fine for late payment', 'The cost of a new meter'], 'Answer: A', 'medium'],
    ['Which reading should be used to work out consumption for a month?', ['Present reading minus previous reading', 'Present reading plus previous reading', 'The highest reading of the year'], 'Answer: A', 'medium'],
    ['What may cause an unusually high bill?', ['An estimated reading or higher actual consumption', 'Paying early', 'A clean meter'], 'Answer: An estimated reading or higher actual consumption', 'medium'],
    ['A customer may request a meter test if they believe the meter is faulty.', [], 'Answer: True', 'medium'],
    ['Why is it important to record the meter number correctly when selling prepaid credit?', ['So the token works only on the right meter *', 'So the receipt looks neat', 'It does not matter'], null, 'medium'],
    ['What is a "lifeline" or low-usage tariff band designed for?', ['Customers who use only a small amount of electricity', 'Large factories', 'ECG staff only'], 'Answer: A', 'medium'],
    ['A meter reads 8,940 kWh now and 8,560 kWh last month. How much was used?', ['280 kWh', '380 kWh', '480 kWh', '17,500 kWh'], 'Answer: B', 'hard'],
    ['A customer used 300 kWh at GHS 1.50 per kWh with a GHS 10 service charge. What is the bill before taxes?', ['GHS 300', 'GHS 450', 'GHS 460', 'GHS 310'], 'Answer: C', 'hard'],
    ['Consumption that stays exactly the same every month for a year on an estimated account suggests the meter has not been read.', [], 'Answer: True', 'hard'],
    ['Which check best confirms a suspected meter bypass?', ['Comparing the customer\'s load with recorded consumption during a site inspection *', 'Asking the neighbours', 'Looking at the bill colour'], null, 'hard'],
];

$network = [
    ['What does LAN stand for?', ['Local Area Network', 'Large Access Node', 'Linked Application Network', 'Long Area Network'], 'A', 'easy'],
    ['A switch connects devices within the same network.', [], 'True', 'easy'],
    ['Which command shows a Windows computer\'s IP configuration?', ['ping', 'ipconfig', 'tracert', 'netstat -r'], 'B', 'easy'],
    ['What does the ping command test?', ['Disk space', 'Whether another device can be reached over the network', 'Printer ink', 'CPU speed'], 'B', 'easy'],
    ['Which device forwards traffic between different networks?', ['Hub', 'Switch', 'Router', 'Patch panel'], 'C', 'medium'],
    ['What does DHCP do?', ['Encrypts emails', 'Automatically gives devices IP addresses', 'Blocks viruses', 'Stores passwords'], 'B', 'medium'],
    ['On a Cisco switch, which mode must you enter before changing the configuration?', ['User EXEC mode', 'Global configuration mode', 'ROM monitor mode', 'Setup mode only'], 'B', 'medium'],
    ['A VLAN can separate traffic on the same physical switch into different logical networks.', [], 'True', 'medium'],
    ['How many usable host addresses does a /24 IPv4 subnet have?', ['24', '254', '256', '512'], 'B', 'hard'],
    ['Which Cisco command saves the running configuration so it survives a reboot?', ['show running-config', 'copy running-config startup-config', 'reload', 'erase startup-config'], 'B', 'hard'],
];

$security = [
    ['Which of these is the strongest password?', ['password123', 'Ecg2026', 'Blue-River-Lamp-47!', 'admin'], 'C', 'easy'],
    ['Staff should share their passwords with colleagues when they are on leave.', [], 'False', 'easy'],
    ['What is phishing?', ['A network cable fault', 'A fake message that tries to trick people into revealing information', 'A type of printer', 'A backup method'], 'B', 'easy'],
    ['A computer should be locked when the user leaves their desk.', [], 'True', 'easy'],
    ['What does two-factor authentication add to a password?', ['A longer password', 'A second proof of identity, such as a code or passkey', 'A faster login', 'A shared account'], 'B', 'medium'],
    ['Why should software updates be installed promptly?', ['They change the wallpaper', 'They fix security weaknesses that attackers may use', 'They slow the computer down', 'They are never needed'], 'B', 'medium'],
    ['The principle of least privilege means users get only the access they need to do their job.', [], 'True', 'medium'],
    ['A staff member reports clicking a suspicious link. What is the best first step?', ['Ignore it', 'Disconnect the device from the network and report it to IT security', 'Delete the email and say nothing', 'Restart the computer and continue'], 'B', 'hard'],
];

$appSupport = [
    ['What should be recorded first when a user reports a problem?', ['Their lunch order', 'A ticket with the user, the problem and when it started', 'Nothing until it is fixed', 'Only the user\'s name'], 'B', 'easy'],
    ['Restarting an application can clear some temporary faults.', [], 'True', 'easy'],
    ['What does a screenshot of an error message help with?', ['Nothing', 'Seeing the exact error to diagnose the problem', 'Making the error go away', 'Hiding the error'], 'B', 'easy'],
    ['A user cannot sign in after three wrong passwords. What is the most likely cause?', ['The internet is down everywhere', 'The account has been locked', 'The keyboard is new', 'The screen is too bright'], 'B', 'medium'],
    ['Before changing a live system, a backup should be taken and the change approved.', [], 'True', 'medium'],
    ['Which ticket should be handled first?', ['A request for a new mouse', 'The billing system being down for a whole district', 'A user wanting a new wallpaper', 'A printer low on paper'], 'B', 'medium'],
    ['What is the difference between an incident and a service request?', ['There is none', 'An incident is something broken; a service request is asking for something new or standard', 'An incident is always a hardware fault', 'A service request is always urgent'], 'B', 'hard'],
    ['The same fault keeps coming back after being fixed. What should be done?', ['Keep fixing it each time', 'Raise it as a problem record to find and remove the root cause', 'Tell users to stop reporting it', 'Close the tickets without action'], 'B', 'hard'],
];

$files = [
    'assistant-rmo-customer-service.docx' => ['Assistant RMO', typed('Assistant RMO - customer service (20 questions)', $customerService)],
    'senior-it-network.docx' => ['Senior IT Assistant', typed('Senior IT Assistant - Network (CISCO)', $network)],
    'senior-it-security-compliance.docx' => ['Senior IT Assistant', typed('Senior IT Assistant - Security Compliance', $security)],
    'senior-it-application-support.docx' => ['Senior IT Assistant', typed('Senior IT Assistant - Application Support', $appSupport)],
];

$numbered = ['Assistant RMO - billing and metering (Word numbering)', ''];
foreach ($billing as [$question, $options, $answer, $difficulty]) {
    $numbered[] = ['text' => $question, 'list' => ['id' => '1', 'level' => 0]];
    foreach ($options as $option) {
        $numbered[] = ['text' => $option, 'list' => ['id' => '1', 'level' => 1]];
    }
    if ($answer !== null) {
        $numbered[] = $answer;
    }
    $numbered[] = 'Difficulty: ' . $difficulty;
    $numbered[] = '';
}
$files['assistant-rmo-billing-metering.docx'] = ['Assistant RMO', $numbered];

$parser = new QuestionDocumentParser;
$service = app(QuestionService::class);
foreach ($files as $name => [$jobRoleName, $paragraphs]) {
    file_put_contents("{$dir}/{$name}", Docx::build($paragraphs));

    $jobRole = JobRole::where('name', $jobRoleName)->first();
    $items = $parser->parse(Docx::paragraphs("{$dir}/{$name}"), ['difficulty' => 'medium']);
    $byDifficulty = array_count_values(array_column($items, 'difficulty'));
    $byType = array_count_values(array_column($items, 'question_type'));
    $problems = [];
    $seen = [];
    foreach ($items as $item) {
        $key = QuestionText::key($item['question_text']);
        $problem = $item['errors'][0] ?? (isset($seen[$key]) ? 'repeated in this document' : null)
            ?? ($jobRole && $service->duplicateOf($jobRole->id, $item['question_text']) ? 'already in the bank' : null);
        $seen[$key] = true;
        if ($problem) {
            $problems[] = "#{$item['number']}: {$problem}";
        }
    }
    printf(
        "%-40s %2d questions (%s; %s) -> %s\n",
        $name,
        count($items),
        implode(', ', array_map(fn ($k, $v) => "{$v} {$k}", array_keys($byDifficulty), $byDifficulty)),
        implode(', ', array_map(fn ($k, $v) => "{$v} {$k}", array_keys($byType), $byType)),
        $problems ? implode('; ', $problems) : 'all ready',
    );
}
