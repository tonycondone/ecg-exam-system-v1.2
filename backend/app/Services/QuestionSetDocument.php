<?php

namespace App\Services;

use App\Models\GeneratedSet;
use App\Services\QuestionImport\Docx;
use Illuminate\Support\Str;

/**
 * A drawn question set as a Word document: the question paper first (ready
 * to hand out, with space for a name and staff ID), then the answer key on
 * its own page so it can be removed before printing for candidates.
 *
 * Questions appear exactly as frozen when the set was drawn, in the drawn
 * order - the same content the set's page shows.
 */
class QuestionSetDocument
{
    public function build(GeneratedSet $set): string
    {
        $set->loadMissing(['jobRole.directorate', 'generator', 'setQuestions.questionVersion']);

        $questions = $set->setQuestions->sortBy('position')->values();
        $versions = $questions->map(fn ($q) => $q->questionVersion)->filter();
        $totalMarks = (int) $versions->sum('marks');
        $jobRole = $set->jobRole?->name ?? 'Question';
        $drawn = $set->generated_at?->format('j F Y');

        $p = [
            ['text' => "{$jobRole} question paper", 'bold' => true, 'size' => 16, 'space_after' => 4],
            ['text' => collect([
                $set->jobRole?->directorate?->name,
                count($questions) . ' ' . Str::plural('question', count($questions)) . ', ' . $totalMarks . ' ' . Str::plural('mark', $totalMarks),
            ])->filter()->implode('. ') . '.', 'size' => 10, 'space_after' => 14],
            ['text' => 'Name: ________________________________    Staff ID: ________________', 'space_after' => 6],
            ['text' => 'Answer all questions.', 'space_after' => 14],
        ];

        foreach ($questions as $index => $item) {
            $v = $item->questionVersion;
            if (! $v) {
                continue;
            }
            $number = $index + 1;
            $marks = (int) $v->marks;

            $p[] = [
                'text' => "{$number}. {$v->question_text}  ({$marks} " . Str::plural('mark', $marks) . ')',
                'space_after' => 4,
            ];

            match ($v->question_type->value) {
                'mcq' => array_push($p, ...array_map(
                    fn ($option) => ['text' => "{$option['key']}. {$option['text']}", 'indent' => true, 'space_after' => 2],
                    $v->options ?? [],
                )),
                'true_false' => $p[] = ['text' => 'True  /  False', 'indent' => true],
                // Room to write: more lines for questions worth more.
                default => array_push($p, ...array_fill(0, max(3, min(10, $marks + 2)), [
                    'text' => '______________________________________________________________________',
                    'indent' => true,
                    'space_after' => 6,
                ])),
            };

            $p[] = ['text' => '', 'space_after' => 8];
        }

        // The answer key, on its own page.
        $p[] = ['text' => 'Answer key', 'bold' => true, 'size' => 14, 'page_break' => true, 'space_after' => 4];
        $p[] = ['text' => collect([
            "{$jobRole} question paper",
            $drawn ? "drawn {$drawn}" : null,
            $set->generator ? "by {$set->generator->name}" : null,
        ])->filter()->implode(', ') . '. Remove this page before giving the paper to candidates.', 'size' => 10, 'space_after' => 12];

        foreach ($questions as $index => $item) {
            $v = $item->questionVersion;
            if (! $v) {
                continue;
            }
            $number = $index + 1;

            $answer = match ($v->question_type->value) {
                'mcq' => $this->optionAnswer($v->options ?? [], (string) $v->correct_answer),
                'true_false' => $v->correct_answer === 'true' ? 'True' : 'False',
                default => 'Model answer: ' . ($v->correct_answer ?: 'marked by the examiner'),
            };

            $p[] = ['text' => "{$number}. {$answer}", 'space_after' => $v->explanation ? 2 : 6];
            if ($v->explanation) {
                $p[] = ['text' => $v->explanation, 'indent' => true, 'size' => 10, 'space_after' => 6];
            }
        }

        return Docx::build($p);
    }

    /**
     * "B. Test the line to confirm it is dead".
     */
    private function optionAnswer(array $options, string $key): string
    {
        foreach ($options as $option) {
            if (($option['key'] ?? null) === $key) {
                return "{$key}. {$option['text']}";
            }
        }

        return $key;
    }

    /**
     * e.g. lineman-question-set-12.docx.
     */
    public function fileName(GeneratedSet $set): string
    {
        return Str::slug(($set->jobRole?->name ?? 'question') . ' question set ' . $set->id) . '.docx';
    }
}
