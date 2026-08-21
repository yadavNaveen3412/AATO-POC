<?php

namespace App\Services\Cmi5;

use App\Models\ContentPackageSession;
use App\Models\ContentPackageStatement;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * Reads the question-level statements an Articulate package sends.
 *
 * Articulate reports one `answered` statement per question, carrying the
 * question text, the response, whether it was right, how long it took and — for
 * questions worth more than one point — a weighting. That is enough to say what
 * the learner did, and with care it is enough to work out a mark.
 *
 * "With care" is the whole reason this is a separate class. Grading from
 * interactions is a second-order figure: it is the LMS reconstructing a result
 * the assessment engine already computed and chose not to send. It is worth
 * having as a fallback, and it must never be confused with the real thing —
 * which is why anything derived here is labelled as derived all the way through
 * to the record.
 */
class QuizInteractions
{
    /** Articulate sends a question's point value here when it is not 1. */
    private const WEIGHTING_IRI = 'http://id.tincanapi.com/extension/cmi-interaction-weighting';

    /**
     * A mark derived from the questions, or null if there is nothing to grade.
     *
     * @return array{score_scaled: float, score_raw: float, score_min: float, score_max: float}|null
     */
    public function derivedScore(ContentPackageSession $session): ?array
    {
        $summary = $this->summarise($this->statementsFor($session));

        if ($summary['graded'] === 0 || $summary['weight'] <= 0.0) {
            return null;
        }

        return [
            'score_scaled' => round($summary['weight_correct'] / $summary['weight'], 3),
            'score_raw' => round($summary['weight_correct'], 3),
            'score_min' => 0.0,
            'score_max' => round($summary['weight'], 3),
        ];
    }

    /** @return Collection<int, ContentPackageStatement> */
    public function statementsFor(ContentPackageSession $session): Collection
    {
        return $session->statements()
            ->where('verb_id', config('cmi5.verbs.answered'))
            ->orderBy('received_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Every question, with the last answer given to it.
     *
     * Retries arrive as further statements rather than as corrections — the id
     * carries the attempt number on the end — so the same question appearing
     * twice is one question answered twice, not two questions.
     *
     * Ungraded questions (surveys, Likert items) arrive with no success value.
     * They are listed but excluded from `graded`, because dividing by them
     * would mark a learner down for answering an opinion question.
     *
     * @param  iterable<ContentPackageStatement>  $statements
     * @return array{answered: int, correct: int, graded: int, weight: float,
     *               weight_correct: float, items: list<array<string, mixed>>}
     */
    public function summarise(iterable $statements): array
    {
        $interactionType = config('cmi5.interaction_activity_type');
        $answered = config('cmi5.verbs.answered');

        $byQuestion = [];

        foreach ($statements as $statement) {
            $raw = is_array($statement->raw) ? $statement->raw : [];

            $isInteraction = Arr::get($raw, 'object.definition.type') === $interactionType;

            if (! $isInteraction && $statement->verb_id !== $answered) {
                continue;
            }

            $definition = Arr::get($raw, 'object.definition', []);
            $definition = is_array($definition) ? $definition : [];

            $id = (string) Arr::get($raw, 'object.id', '');
            $title = $this->langValue($definition['description'] ?? null);
            $key = $title !== null ? 'text:'.$title : 'id:'.$this->stripAttemptSuffix($id);

            $success = Arr::get($raw, 'result.success');

            $item = [
                'id' => $id,
                'title' => $title ?? $this->readableId($id),
                'type' => $definition['interactionType'] ?? null,
                'response' => $this->readableResponse(Arr::get($raw, 'result.response'), $definition),
                'correct_response' => $this->readableResponse(
                    Arr::get($definition, 'correctResponsesPattern.0'),
                    $definition
                ),
                'correct' => is_bool($success) ? $success : null,
                'weight' => $this->weight($raw),
                'seconds' => $this->seconds(Arr::get($raw, 'result.duration')),
                'answered_at' => Arr::get($raw, 'timestamp'),
                'attempts' => isset($byQuestion[$key]) ? $byQuestion[$key]['attempts'] + 1 : 1,

                /*
                | Every option the question offered, with what the learner
                | picked and what was right.
                |
                | Both come out of the statement itself — the content sends the
                | full choice list in the definition — so this works the same
                | for Rise and Storyline and needs nothing from the package.
                */
                'options' => $this->options(
                    $definition,
                    Arr::get($raw, 'result.response'),
                    Arr::get($definition, 'correctResponsesPattern.0'),
                ),
            ];

            // Last answer wins; the attempt counter keeps the retries visible.
            $byQuestion[$key] = $item;
        }

        $items = array_values($byQuestion);
        $graded = array_filter($items, fn (array $item) => $item['correct'] !== null);

        foreach ($items as $index => $item) {
            $items[$index]['number'] = $index + 1;
        }

        return [
            'answered' => count($items),
            'correct' => count(array_filter($graded, fn (array $item) => $item['correct'] === true)),
            'graded' => count($graded),
            'weight' => array_sum(array_column($graded, 'weight')),
            'weight_correct' => array_sum(array_map(
                fn (array $item) => $item['correct'] === true ? $item['weight'] : 0.0,
                $graded
            )),
            'items' => $items,
        ];
    }

    /**
     * What the question is worth.
     *
     * One point unless the content says otherwise. Treating every question as
     * equal is exactly the assumption that makes a derived mark disagree with
     * the assessment engine's own, so where the weighting is sent it is used.
     */
    private function weight(array $raw): float
    {
        $extensions = $raw['result']['extensions'] ?? null;

        if (! is_array($extensions)) {
            return 1.0;
        }

        $weight = $extensions[self::WEIGHTING_IRI] ?? null;

        return is_numeric($weight) && (float) $weight > 0 ? (float) $weight : 1.0;
    }

    /**
     * The learner's answer, in words where the statement carried them.
     *
     * xAPI encodes a choice response as the ids of the chosen options joined by
     * `[,]`, and the definition carries those options' text. Resolving one
     * against the other should be a lookup — except that Articulate's runtime
     * writes the two halves in different id spaces.
     *
     * A response identifier goes through the driver's CreateValidIdentifier,
     * which turns a bare id into an absolute IRI by hanging it off the
     * activity: `http://…/activity#cmsx737rp009r2v80dlven81g`. The choices in
     * the same statement's definition are written with the bare id, untouched.
     * So a direct lookup never matches, and the report ends up showing an IRI
     * where the answer should be.
     *
     * Both sides are therefore reduced to a common form before matching: the
     * fragment after the last '#', url-decoded, since the driver encodes it.
     * The full id is tried first, so content that does keep them consistent is
     * unaffected.
     */
    private function readableResponse(mixed $response, array $definition): ?string
    {
        if (! is_string($response) || $response === '') {
            return null;
        }

        $choices = $this->descriptionMap($definition['choices'] ?? null);
        $source = $this->descriptionMap($definition['source'] ?? null);
        $target = $this->descriptionMap($definition['target'] ?? null);

        $parts = array_map(function (string $token) use ($choices, $source, $target) {
            if (str_contains($token, '[.]')) {
                [$left, $right] = array_pad(explode('[.]', $token, 2), 2, '');

                return $this->describe($left, $source, $choices)
                    .' → '.$this->describe($right, $target, $choices);
            }

            return $this->describe($token, $choices);
        }, explode('[,]', $response));

        return implode(', ', $parts);
    }

    /**
     * The words for one response token, or the token itself.
     *
     * Returning the token unchanged when nothing matches is deliberate: an
     * unreadable identifier on screen is a visible problem, and substituting
     * something friendlier would hide that the answer was never resolved.
     *
     * @param  array<string, string>  ...$maps
     */
    private function describe(string $token, array ...$maps): string
    {
        $forms = $this->idForms($token);

        foreach ($forms as $form) {
            foreach ($maps as $map) {
                if (isset($map[$form])) {
                    return $map[$form];
                }
            }
        }

        /*
        | Nothing named it, so show the identifier's own words rather than the
        | identifier itself.
        |
        | Storyline writes an answer as `<activityId>#<the answer text>`,
        | url-encoded, and sends no choice list to resolve it against — so
        | returning the token unchanged printed a learner's answer as a URL.
        | The words are in the fragment, which idForms() has already decoded.
        */
        $tail = end($forms);

        return is_string($tail) && $tail !== '' ? $this->readableId($tail) : $token;
    }

    /**
     * The forms one identifier can arrive in, most specific first.
     *
     * @return list<string>
     */
    private function idForms(string $id): array
    {
        $forms = [$id];

        if (($hash = strrpos($id, '#')) !== false) {
            $forms[] = rawurldecode(substr($id, $hash + 1));
        }

        return array_values(array_unique(array_filter($forms, fn (string $form) => $form !== '')));
    }

    /**
     * Option id -> its text, registered under every form the id can take, so a
     * lookup succeeds from either side of the mismatch described above.
     *
     * @return array<string, string>
     */
    /**
     * The question's options, each marked as chosen and/or correct.
     *
     * Ids are compared through idForms() on both sides, never directly. The
     * driver writes a learner's response as `<activityId>#<choiceId>` while
     * listing the same option in the definition with its id bare, so a
     * straight comparison matches nothing and every option comes back
     * unselected.
     *
     * @return list<array{text: string, chosen: bool, correct: bool}>
     */
    public function options(array $definition, mixed $response, mixed $correctPattern): array
    {
        $choices = $definition['choices'] ?? null;

        if (! is_array($choices) || $choices === []) {
            return [];
        }

        $chosen = $this->tokens($response);
        $correct = $this->tokens($correctPattern);

        $options = [];

        foreach ($choices as $choice) {
            if (! is_array($choice) || ! isset($choice['id'])) {
                continue;
            }

            $forms = $this->idForms((string) $choice['id']);

            $options[] = [
                'text' => $this->langValue($choice['description'] ?? null)
                    ?? $this->readableId((string) $choice['id']),
                'chosen' => array_intersect($forms, $chosen) !== [],
                'correct' => array_intersect($forms, $correct) !== [],
            ];
        }

        return $options;
    }

    /**
     * An xAPI response or correct-response pattern split into comparable ids.
     *
     * xAPI separates multiple selections with a literal `[,]`, and matching
     * questions pair them with `[.]`. Both separators are split on so a
     * matching question's halves are each matched rather than the whole pair
     * being treated as one unrecognised token.
     *
     * @return list<string>
     */
    private function tokens(mixed $value): array
    {
        if (! is_string($value) || $value === '') {
            return [];
        }

        $tokens = [];

        foreach (preg_split('/\[,\]|\[\.\]/', $value) ?: [] as $part) {
            foreach ($this->idForms(trim($part)) as $form) {
                $tokens[] = $form;
            }
        }

        return array_values(array_unique($tokens));
    }

    private function descriptionMap(mixed $entries): array
    {
        if (! is_array($entries)) {
            return [];
        }

        $map = [];

        foreach ($entries as $entry) {
            if (! is_array($entry) || ! isset($entry['id'])) {
                continue;
            }

            $description = $this->langValue($entry['description'] ?? null);

            if ($description === null) {
                continue;
            }

            foreach ($this->idForms((string) $entry['id']) as $form) {
                $map[$form] ??= $description;
            }
        }

        return $map;
    }

    /** xAPI language maps: prefer en-US, otherwise whatever the AU sent. */
    public function langValue(mixed $map): ?string
    {
        if (is_string($map)) {
            return $map === '' ? null : $map;
        }

        if (! is_array($map) || $map === []) {
            return null;
        }

        $value = $map['en-US'] ?? $map['en'] ?? reset($map);

        return is_string($value) && $value !== '' ? trim($value) : null;
    }

    /** Articulate builds ids out of the question text; make them readable again. */
    private function readableId(string $id): string
    {
        $decoded = urldecode($this->stripAttemptSuffix($id));

        return trim(str_replace('_', ' ', $decoded)) ?: $id;
    }

    /** The trailing `_0` is the retry counter, not part of the question. */
    private function stripAttemptSuffix(string $id): string
    {
        return preg_replace('/_\d{1,3}$/', '', $id) ?? $id;
    }

    public function seconds(mixed $duration): ?int
    {
        if (! is_string($duration) || $duration === '') {
            return null;
        }

        if (! preg_match('/^PT(?:(\d+(?:\.\d+)?)H)?(?:(\d+(?:\.\d+)?)M)?(?:(\d+(?:\.\d+)?)S)?$/', $duration, $m)) {
            return null;
        }

        $part = fn (int $i): float => isset($m[$i]) && $m[$i] !== '' ? (float) $m[$i] : 0.0;

        return (int) round($part(1) * 3600 + $part(2) * 60 + $part(3));
    }
}
