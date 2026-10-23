<?php

// How many questions of each type exist, by status (current version only).
// Run from the backend folder:  php examples/count-question-types.php

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$rows = Illuminate\Support\Facades\DB::table('questions')
    ->join('question_versions', 'question_versions.id', '=', 'questions.current_version_id')
    ->selectRaw('question_versions.question_type as type, questions.status as status, count(*) as total')
    ->groupBy('type', 'status')
    ->get();

foreach ($rows as $row) {
    echo str_pad($row->type, 12) . str_pad($row->status, 10) . $row->total . PHP_EOL;
}
echo $rows->isEmpty() ? "No questions yet.\n" : '';
