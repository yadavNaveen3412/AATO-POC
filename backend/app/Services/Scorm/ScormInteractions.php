<?php

namespace App\Services\Scorm;

use App\Models\ContentPackageSession;
use Illuminate\Support\Str;

/**
 * The questions a SCORM course reported, in the shape the rest of the
 * application already understands.
 *
 * SCORM writes interactions into the data model as numbered slots —
 * cmi.interactions.0.id, .0.student_response, .0.result — rather than as
 * self-describing events. Reassembled here into the same items the cmi5 side
 * produces, so every report, tab and count downstream works unchanged instead
 * of growing a branch for each standard.
 *
 * The element names differ between versions in ways that are easy to miss:
 * 1.2 says `student_response` and 2004 says `learner_response`, and a package
 * that gets read with the wrong one reports every question as unanswered.
 */
class ScormInteractions
{
    public function __construct(private ScormRuntime $runtime) {}

    /**
     * @return array{answered:int, correct:int, graded:int, weight:float, weight_correct:float, items:list<array>}
     */
    public function summarise(ContentPackageSession $session): array
    {
        $values = $this->runtime->values($session);
        $items = [];

        foreach ($this->slots($values) as $slot) {
            $get = fn (string $key) => $values["cmi.interactions.{$slot}.{$key}"] ?? null;

            $response = $get('learner_response') ?? $get('student_response');
            $result = $get('result');

            $items[] = [
                'id' => $get('id') ?? "interaction {$slot}",
                'number' => count($items) + 1,
                'title' => $this->plain($get('description')) ?? $this->readable($get('id')),
                'type' => $get('type'),
                'response' => $this->plain($response),
                'correct_response' => $this->plain($get('correct_responses.0.pattern')),

                /*
                | SCORM's result is a vocabulary, not a boolean: correct,
                | incorrect, unanticipated, neutral, or a raw score. Only the
                | first two are a judgement — the rest are the content saying it
                | did not grade this, and folding them into "wrong" would mark a
                | learner down for a survey question.
                */
                'correct' => match ($result) {
                    'correct' => true,
                    'incorrect', 'wrong' => false,
                    default => null,
                },

                'weight' => is_numeric($get('weighting')) ? (float) $get('weighting') : 1.0,
                'seconds' => $this->latency($get('latency')),
                'answered_at' => $get('timestamp') ?? $get('time'),
                'attempts' => 1,

                // SCORM never sends the option list; only what was chosen and
                // what would have been right.
                'options' => [],
            ];
        }

        $graded = array_filter($items, fn (array $item) => $item['correct'] !== null);

        return [
            'answered' => count($items),
            'correct' => count(array_filter($graded, fn (array $item) => $item['correct'] === true)),
            'graded' => count($graded),
            'weight' => array_sum(array_column($graded, 'weight')),
            'weight_correct' => array_sum(array_map(
                fn (array $item) => $item['correct'] === true ? $item['weight'] : 0.0,
                $graded,
            )),
            'items' => $items,
        ];
    }

    /**
     * Which interaction slots the content actually wrote.
     *
     * Discovered from the keys rather than read from cmi.interactions._count,
     * because the count is written by the content and is not always right —
     * and a slot that exists but is not counted is still a question the learner
     * answered.
     *
     * @return list<int>
     */
    private function slots(array $values): array
    {
        $slots = [];

        foreach (array_keys($values) as $element) {
            if (preg_match('/^cmi\.interactions\.(\d+)\./', (string) $element, $m)) {
                $slots[(int) $m[1]] = true;
            }
        }

        $found = array_keys($slots);
        sort($found);

        return $found;
    }

    /** SCORM latency: 1.2 as HHHH:MM:SS.SS, 2004 as an ISO 8601 duration. */
    private function latency(mixed $value): ?int
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $value = trim($value);

        if (preg_match('/^(\d+):(\d{1,2}):(\d{1,2}(?:\.\d+)?)$/', $value, $m)) {
            return (int) round(((int) $m[1]) * 3600 + ((int) $m[2]) * 60 + (float) $m[3]);
        }

        if (preg_match('/^PT(?:(\d+(?:\.\d+)?)H)?(?:(\d+(?:\.\d+)?)M)?(?:(\d+(?:\.\d+)?)S)?$/', $value, $m)) {
            $part = fn (int $i): float => isset($m[$i]) && $m[$i] !== '' ? (float) $m[$i] : 0.0;

            return (int) round($part(1) * 3600 + $part(2) * 60 + $part(3));
        }

        return null;
    }

    private function plain(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return Str::limit(trim(preg_replace('/\s+/u', ' ', strip_tags($value)) ?? $value), 250);
    }

    /** An interaction id as something readable, when there is no description. */
    private function readable(mixed $id): ?string
    {
        if (! is_string($id) || trim($id) === '') {
            return null;
        }

        return Str::limit(Str::headline(str_replace(['_', '-', '.'], ' ', trim($id))), 120);
    }
}
