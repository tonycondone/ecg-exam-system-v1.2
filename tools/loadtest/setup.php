<?php

/*
 * Load test, step 1: a test quiz that is open now, with N made-up candidates
 * (loadtest-001@example.com ...) who all have the access code LOAD-2026.
 *
 *   php tools/loadtest/setup.php <candidates> <moderator-email>
 *
 * The quiz gives each candidate a different paper (the more demanding mode),
 * drawn from the moderator's first job role that has approved questions.
 * Writes tools/loadtest/candidates.json for run.mjs. Remove everything again
 * with cleanup.php.
 */

require __DIR__ . '/../../backend/vendor/autoload.php';
$app = require __DIR__ . '/../../backend/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Candidate;
use App\Models\JobRole;
use App\Models\Quiz;
use App\Models\QuizInvitation;
use App\Models\User;
use App\Services\QuestionSetService;
use Illuminate\Support\Facades\Hash;

const CODE = 'LOAD-2026';

$count = max(1, (int) ($argv[1] ?? 50));
$moderator = User::where('email', $argv[2] ?? '')->first();
if (! $moderator || $moderator->role->value !== 'moderator') {
    exit("Give an Exam Moderator's email: php tools/loadtest/setup.php 50 moderator@example.com\n");
}

$bank = app(QuestionSetService::class);
$jobRole = JobRole::where('directorate_id', $moderator->directorate_id)->get()
    ->first(fn ($role) => array_sum($bank->available($role)) >= 10);
if (! $jobRole) {
    exit("No job role in the moderator's directorate has 10 approved questions.\n");
}
$available = $bank->available($jobRole);
// About 10 questions, weighted to what the bank has.
$counts = ['easy' => min(5, $available['easy']), 'medium' => min(4, $available['medium']), 'hard' => min(1, $available['hard'])];

$quiz = Quiz::create([
    'directorate_id' => $jobRole->directorate_id,
    'job_role_id' => $jobRole->id,
    'question_mode' => Quiz::MODE_RANDOM,
    'draw_counts' => $counts,
    'created_by' => $moderator->id,
    'title' => "Load test ({$count} candidates)",
    'instructions' => 'Automated load test. Safe to delete.',
    'duration_minutes' => 30,
    'opens_at' => now()->subMinute(),
    'closes_at' => now()->addHours(2),
    'pass_mark_percent' => 80,
]);

$hash = Hash::make(CODE);
$candidates = [];
for ($i = 1; $i <= $count; $i++) {
    $email = sprintf('loadtest-%03d@example.com', $i);
    $candidate = Candidate::firstOrCreate(['email' => $email], ['name' => sprintf('Load Test %03d', $i)]);
    QuizInvitation::forceCreate([
        'quiz_id' => $quiz->id,
        'candidate_id' => $candidate->id,
        'access_code_hash' => $hash,
        'email_status' => QuizInvitation::EMAIL_NOT_SENT,
        'imported_by' => $moderator->id,
    ]);
    $candidates[] = $email;
}

file_put_contents(__DIR__ . '/candidates.json', json_encode(['quiz_id' => $quiz->id, 'code' => CODE, 'candidates' => $candidates], JSON_PRETTY_PRINT));
echo "Quiz {$quiz->id} \"{$quiz->title}\" for {$jobRole->name}: " . json_encode($counts) . " per candidate, {$count} candidates, code " . CODE . "\n";
