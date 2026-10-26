<?php

/*
 * Load test, last step: removes the load-test quizzes (with their invitations,
 * attempts and answers) and the made-up loadtest-NNN@example.com candidates.
 *
 *   php tools/loadtest/cleanup.php
 */

require __DIR__ . '/../../backend/vendor/autoload.php';
$app = require __DIR__ . '/../../backend/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Candidate;
use App\Models\Quiz;

$quizzes = Quiz::where('title', 'like', 'Load test (%')->where('instructions', 'Automated load test. Safe to delete.')->pluck('id');
$deletedQuizzes = Quiz::whereIn('id', $quizzes)->delete(); // invitations, attempts and answers cascade
$deletedCandidates = Candidate::where('email', 'like', 'loadtest-%@example.com')->whereDoesntHave('invitations')->delete();
@unlink(__DIR__ . '/candidates.json');

echo "Deleted {$deletedQuizzes} load-test quizzes and {$deletedCandidates} candidates.\n";
