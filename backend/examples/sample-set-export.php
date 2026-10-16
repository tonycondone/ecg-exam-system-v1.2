<?php

// Builds test-files/sample-question-set.docx: what "Download Word document"
// produces, using the 10 test questions (nothing is saved to the database).
// Run from the backend folder:  php examples/sample-set-export.php

require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Directorate;
use App\Models\GeneratedSet;
use App\Models\GeneratedSetQuestion;
use App\Models\JobRole;
use App\Models\QuestionVersion;
use App\Models\User;
use App\Services\QuestionImport\Docx;
use App\Services\QuestionImport\QuestionDocumentParser;
use App\Services\QuestionSetDocument;

$source = __DIR__ . '/../../test-files/ecg-test-questions.docx';
$parsed = (new QuestionDocumentParser)->parse(Docx::paragraphs($source), ['marks' => 1, 'difficulty' => 'medium']);

// An unsaved set, wired up in memory.
$jobRole = (new JobRole(['name' => 'Lineman']))->setRelation('directorate', new Directorate(['name' => 'Distribution Directorate']));
$set = new GeneratedSet(['generated_at' => now()]);
$set->id = 12;
$set->setRelation('jobRole', $jobRole);
$set->setRelation('generator', new User(['name' => 'Ama Owusu']));
$set->setRelation('setQuestions', collect($parsed)->map(function (array $q, int $i) {
    $version = new QuestionVersion([
        'question_text' => $q['question_text'],
        'question_type' => $q['question_type'],
        'options' => $q['options'],
        'correct_answer' => $q['correct_answer'],
        'marks' => $q['marks'],
        'explanation' => $q['explanation'],
    ]);

    return (new GeneratedSetQuestion(['position' => $i + 1]))->setRelation('questionVersion', $version);
}));

$out = __DIR__ . '/../../test-files/sample-question-set.docx';
file_put_contents($out, (new QuestionSetDocument)->build($set));
echo 'Saved ' . realpath($out) . PHP_EOL;
