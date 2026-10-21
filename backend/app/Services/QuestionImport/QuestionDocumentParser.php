<?php

namespace App\Services\QuestionImport;

/**
 * Turns the paragraphs of a Word document into questions:
 *
 *     1. What must you wear when working at height?
 *     A. A harness
 *     B. Nothing
 *     Answer: A
 *
 *     2. The earth wire is green and yellow.
 *     Answer: True
 *
 * - A numbered line starts a question (typed "1." / "Q1." / "Question 1:",
 *   or Word's automatic numbering).
 * - Lettered lines are options (typed "A." / "(a)", or automatic lettering).
 * - "Answer: B" picks the correct option. It may also name the option's text,
 *   or the correct option may be marked with * instead ("C. A harness *").
 * - No options + "Answer: True/False" is a true/false question. Questions are
 *   multiple choice or true/false only: no options and any other answer is
 *   reported as a problem, since written-answer questions aren't used.
 * - Optional per-question lines: "Difficulty: hard" and "Explanation: ...".
 *   Otherwise the difficulty chosen on the page applies. Questions have no
 *   marks; "Marks:" lines from older documents are skipped.
 * - Any other line continues the question (or the last option) above it.
 *   Text before the first question (a title, instructions) is ignored.
 *
 * Every question comes back with the problems found in it, so the author
 * sees exactly what was read before anything is saved.
 */
class QuestionDocumentParser
{
    public const MAX_QUESTIONS = 200;

    private const QUESTION = '/^(?:q(?:uestion)?\s*)?(\d{1,3})\s*[.):]\s*(.+)$/iu';

    private const OPTION = '/^\(?([a-h])\s*[.)]\s+(.+)$/iu';

    private const ANSWER = '/^(?:correct\s+)?(?:answer|ans)\s*[:.\-–]\s*(.+)$/iu';

    /** Older documents may still say "Marks: 2"; recognised only so it's skipped. */
    private const MARKS = '/^marks?\s*[:\-–]\s*\S.*$/iu';

    private const DIFFICULTY = '/^difficulty\s*[:\-–]\s*(easy|medium|hard)\s*$/iu';

    private const EXPLANATION = '/^(?:explanation|reason)\s*[:\-–]\s*(.+)$/iu';

    /**
     * @param list<array{text: string, list: array{id: string, level: int}|null}> $paragraphs
     * @param array{difficulty: string}                                           $defaults
     *
     * @return list<array<string, mixed>>
     */
    public function parse(array $paragraphs, array $defaults): array
    {
        $questions = [];
        $current = null;
        $questionListId = null;     // the Word list used for question numbers
        $lastOption = null;          // index of the option a stray line belongs to

        foreach ($paragraphs as $paragraph) {
            $text = $paragraph['text'];
            $list = $paragraph['list'];
            if ($text === '') {
                continue;
            }

            // Answer, difficulty and explanation lines belong to the current question.
            if ($current !== null && $this->applyDetail($current, $text)) {
                $lastOption = null;

                continue;
            }

            // Word's automatic numbering: decide question vs option by level and list.
            if ($list !== null) {
                $isQuestion = $list['level'] === 0
                    && ($current === null || $questionListId === null || $list['id'] === $questionListId
                        || $current['answer_line'] !== null);

                if ($isQuestion) {
                    $questionListId ??= $list['id'];
                    $this->finish($questions, $current);
                    $current = $this->start(count($questions) + 1, $text);
                    $lastOption = null;
                } elseif ($current !== null) {
                    $current['options'][] = ['key' => '', 'text' => $text];
                    $lastOption = array_key_last($current['options']);
                }

                continue;
            }

            if (preg_match(self::QUESTION, $text, $m)) {
                $this->finish($questions, $current);
                $current = $this->start(count($questions) + 1, trim($m[2]));
                $lastOption = null;

                continue;
            }

            if ($current !== null && $current['answer_line'] === null && preg_match(self::OPTION, $text, $m)) {
                $current['options'][] = ['key' => strtoupper($m[1]), 'text' => trim($m[2])];
                $lastOption = array_key_last($current['options']);

                continue;
            }

            // Anything else continues the question or the option above it.
            if ($current !== null && $current['answer_line'] === null) {
                if ($lastOption !== null) {
                    $current['options'][$lastOption]['text'] .= ' ' . $text;
                } else {
                    $current['question_text'] .= "\n" . $text;
                }
            }
        }

        $this->finish($questions, $current);

        return array_map(fn (array $q) => $this->resolve($q, $defaults), $questions);
    }

    private function start(int $number, string $text): array
    {
        return [
            'number' => $number,
            'question_text' => $text,
            'options' => [],
            'answer_line' => null,
            'difficulty' => null,
            'explanation' => null,
        ];
    }

    private function finish(array &$questions, ?array $current): void
    {
        if ($current !== null) {
            $questions[] = $current;
        }
    }

    private function applyDetail(array &$question, string $text): bool
    {
        if (preg_match(self::ANSWER, $text, $m)) {
            $question['answer_line'] = trim($m[1]);
        } elseif (preg_match(self::MARKS, $text)) {
            // Skipped: questions no longer have marks.
        } elseif (preg_match(self::DIFFICULTY, $text, $m)) {
            $question['difficulty'] = strtolower($m[1]);
        } elseif (preg_match(self::EXPLANATION, $text, $m)) {
            $question['explanation'] = trim($m[1]);
        } else {
            return false;
        }

        return true;
    }

    /**
     * Work out the type and the correct answer, and list what's wrong.
     */
    private function resolve(array $q, array $defaults): array
    {
        $errors = [];

        // Automatic lettering carries no letter in the text: A, B, C... in order.
        // Typed letters are kept as typed.
        $options = [];
        foreach ($q['options'] as $i => $option) {
            $options[] = [
                'key' => $option['key'] !== '' ? $option['key'] : chr(ord('A') + $i),
                'text' => $option['text'],
            ];
        }

        // An option marked with * is the answer when there's no "Answer:" line.
        $starred = [];
        foreach ($options as $i => $option) {
            if (preg_match('/^\*\s*|\s*\*$/u', $option['text'])) {
                $options[$i]['text'] = trim(preg_replace('/^\*\s*|\s*\*$/u', '', $option['text']));
                $starred[] = $options[$i]['key'];
            }
        }

        $answer = $q['answer_line'];
        // Multiple choice unless it turns out to be true/false.
        $type = 'mcq';
        $correct = null;

        if ($options !== []) {
            $keys = array_column($options, 'key');

            if (count($options) < 2) {
                $errors[] = 'A multiple-choice question needs at least 2 options.';
            }
            if (count($keys) !== count(array_unique($keys))) {
                $errors[] = 'Two options have the same letter.';
            }

            if ($answer !== null) {
                $correct = $this->matchOption($answer, $options);
                if ($correct === null) {
                    $errors[] = 'The answer "' . $answer . '" isn\'t one of the options (' . implode(', ', $keys) . ').';
                }
            } elseif (count($starred) === 1) {
                $correct = $starred[0];
            } elseif (count($starred) > 1) {
                $errors[] = 'More than one option is marked with *. Mark only the correct one.';
            } else {
                $errors[] = 'No answer found. Add a line like "Answer: B" under the options.';
            }
        } elseif ($answer !== null && preg_match('/^(true|false|t|f)\.?$/iu', $answer, $m)) {
            $type = 'true_false';
            $correct = in_array(strtolower($m[1]), ['true', 't'], true) ? 'true' : 'false';
        } elseif ($answer !== null && $answer !== '') {
            $errors[] = 'Written-answer questions aren\'t used. Add options (A., B., ...) with "Answer: B", or answer True or False.';
        } else {
            $errors[] = 'No answer found. Add a line like "Answer: True", or the options and "Answer: B".';
        }

        if (trim($q['question_text']) === '') {
            $errors[] = 'The question has no text.';
        }

        return [
            'number' => $q['number'],
            'question_text' => trim($q['question_text']),
            'question_type' => $type,
            'options' => $type === 'mcq' ? $options : [],
            'correct_answer' => $correct,
            'difficulty' => $q['difficulty'] ?? $defaults['difficulty'],
            'explanation' => $q['explanation'],
            'errors' => $errors,
        ];
    }

    /**
     * The option's own text first ("A cap" must not be read as letter A),
     * then a letter: "B", "b", "(b)", "B. A harness".
     */
    private function matchOption(string $answer, array $options): ?string
    {
        $wanted = mb_strtolower(trim($answer, " .\t"));
        foreach ($options as $option) {
            if (mb_strtolower(trim($option['text'], " .\t")) === $wanted) {
                return $option['key'];
            }
        }

        $keys = array_column($options, 'key');
        if (preg_match('/^\(?([a-h])\)?(?:[.)\s]|$)/iu', $answer, $m) && in_array(strtoupper($m[1]), $keys, true)) {
            return strtoupper($m[1]);
        }

        return null;
    }
}
