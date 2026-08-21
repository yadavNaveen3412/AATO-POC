<?php

namespace App\Services\Cmi5;

use App\Models\ContentPackageProgressEvent;
use App\Models\ContentPackageSession;
use App\Models\ContentPackageState;
use Illuminate\Support\Collection;

/**
 * One learner's attempt, at the level a person actually asks about.
 *
 * Deliberately coarser than the block-by-block screen. That one answers "what
 * did the package record about every element"; this answers the questions a
 * training officer actually has — did they finish, where did they spend their
 * time, how often did they go back, and what did they put for each question.
 *
 * Written to read identically for Rise and Storyline. The two tools disagree
 * about almost everything except one thing: the cmi5 driver underneath both
 * writes a `bookmark` state document every time the learner moves. That is the
 * common spine here — Rise bookmarks a lesson and Storyline bookmarks a slide,
 * so the unit differs, and the report says which rather than pretending they
 * are the same.
 */
class AttemptOverview
{
    public function __construct(private QuizInteractions $interactions) {}

    public function build(ContentPackageSession $session): array
    {
        $session->loadMissing('package', 'user:id,name');
        $package = $session->package;
        $outline = is_array($package?->outline) ? $package->outline : null;
        $slideLevel = ($package?->authoring_tool ?? null) === 'storyline';

        $statements = $session->statements()->orderBy('received_at')->orderBy('id')->get();
        $answers = $this->interactions->summarise($statements);

        $document = $this->resumeDocument($session);
        $resume = ArticulateSuspendData::progress($document);

        /*
        | Storyline writes a different resume format entirely, so it gets its
        | own decoder. What comes back is narrower than Rise's — which slides
        | were reached and where the learner stopped, and no per-block detail —
        | but it is the only record of either: Storyline's statements name the
        | module and never the slide.
        */
        $storyline = $slideLevel ? StorylineSuspendData::parse($document) : null;

        /*
        | Navigation from every session of this attempt, not only this one.
        |
        | "How many times did they come back" is a question about the attempt.
        | A learner who opens a course on Monday and again on Tuesday has
        | visited a slide twice, and counting only the session being viewed
        | would report one.
        */
        $events = $this->trail($session);

        $items = $answers['items'] ?? [];

        // Marks the statements already claimed by a question block, so nothing
        // is counted twice and anything left over can be shown rather than
        // silently dropped.
        $used = [];

        $units = $this->units($outline, $slideLevel, $events, $resume, $items, $used, $storyline);

        return [
            'learner' => $session->user?->only('id', 'name'),
            'authoring_tool' => $package?->authoring_tool,

            // 'slide' or 'lesson' — what one row below stands for.
            'granularity' => $slideLevel ? 'slide' : 'lesson',
            'outline_available' => $outline !== null,
            'trail_available' => $events->isNotEmpty() || $storyline !== null,

            'completion' => $this->completion($session, $resume, $units),
            'units' => $units,

            /*
            | Graded questions that could not be tied to any block in the course
            | structure — and, when there is no structure at all, all of them.
            |
            | Shown rather than discarded. A question the learner answered that
            | this screen cannot place is still a question they answered, and
            | dropping it would quietly under-report the assessment.
            */
            'unplaced_questions' => array_values(array_map(
                fn (array $answer) => $this->fromStatement($answer, []),
                array_filter($items, fn ($key) => ! isset($used[$key]), ARRAY_FILTER_USE_KEY),
            )),
        ];
    }

    /** Where the attempt stands, in one object. */
    private function completion(ContentPackageSession $session, ?array $resume, array $units): array
    {
        $package = $session->package;

        $percent = $resume['percent']
            ?? $session->progress_percent
            ?? $this->percentFromUnits($units);

        return [
            'complete' => $session->completion === 'completed',
            'percent' => $percent === null ? null : (int) round($percent),
            'satisfied' => (bool) $session->satisfied,

            // The record's own verdict, not the content's claim.
            'success' => $session->success,
            'success_note' => $session->success_note,

            'score_percent' => $session->score_scaled === null
                ? null
                : (int) round($session->score_scaled * 100),
            'required_percent' => $package?->effectiveMasteryScore() === null
                ? null
                : (int) round($package->effectiveMasteryScore() * 100),

            'started_at' => $session->launched_at,
            'last_seen_at' => $session->terminated_at ?? $session->last_activity_at,
            'duration' => $session->displayDuration(),
        ];
    }

    /**
     * @param  list<array>  $units
     */
    private function percentFromUnits(array $units): ?int
    {
        if ($units === []) {
            return null;
        }

        $visited = count(array_filter($units, fn ($unit) => $unit['visits'] > 0));

        return (int) round($visited / count($units) * 100);
    }

    /**
     * The navigable units, in course order.
     *
     * There is no separate "final quiz" section. The quiz is a lesson like any
     * other — it just happens to be made entirely of questions — so it appears
     * in its place in the course with its score and retake count on its own
     * header. Showing it twice was showing the same thing twice.
     *
     * @param  Collection<int, ContentPackageProgressEvent>  $events
     * @param  list<array>  $answers
     * @param  array<int, true>  $used
     * @return list<array>
     */
    private function units(
        ?array $outline,
        bool $slideLevel,
        Collection $events,
        ?array $resume,
        array $answers,
        array &$used,
        ?array $storyline = null,
    ): array {
        if ($outline === null) {
            return [];
        }

        // Slides the Storyline resume document says were reached, by their
        // position in the course's slide map.
        $reached = array_flip($storyline['visited'] ?? []);

        /*
        | And the ones recorded as they happened.
        |
        | The union of the two, deliberately. The live document is whatever
        | arrived last — and Storyline rewrites it on submit, which is how a
        | finished attempt came to report nothing viewed. The events cannot be
        | rewritten, so a slide once reached stays reached.
        */
        $seen = [];

        foreach ($events->where('event', 'viewed') as $event) {
            if ($event->block_index !== null) {
                $seen["{$event->lesson_index}:{$event->block_index}"] = true;
            }
        }

        $time = $this->timeAndVisits($events);
        $stored = is_array($resume['lessons'] ?? null) ? $resume['lessons'] : [];
        $units = [];

        foreach ($outline['lessons'] ?? [] as $lesson) {
            $lessonIndex = (int) ($lesson['index'] ?? 0);
            $entry = is_array($stored[(string) $lessonIndex] ?? null) ? $stored[(string) $lessonIndex] : null;
            $isQuiz = ($lesson['type'] ?? null) === 'quiz';

            if (! $slideLevel) {
                $key = "{$lessonIndex}:*";
                $questions = $this->questionsFor($lesson, $entry, $answers, $used, $slideLevel);

                $units[] = [
                    'key' => $key,
                    'title' => $lesson['title'] ?? 'Lesson '.($lessonIndex + 1),
                    'kind' => $lesson['type'] ?? null,
                    'seconds' => $time[$key]['seconds'] ?? null,
                    'visits' => $time[$key]['visits'] ?? 0,
                    'complete' => $entry['complete'] ?? null,
                    'percent' => $entry['percent'] ?? null,
                    'questions' => $questions,
                    'quiz' => $isQuiz ? $this->quizStats($entry, $questions) : null,
                ];

                continue;
            }

            foreach ($lesson['blocks'] ?? [] as $block) {
                $blockIndex = (int) ($block['index'] ?? 0);
                $key = "{$lessonIndex}:{$blockIndex}";

                // One slide, treated as a lesson holding a single block, so a
                // question on a slide is resolved exactly as one in a lesson.
                $questions = ($block['is_question'] ?? false)
                    ? $this->questionsFor(
                        ['type' => $lesson['type'] ?? null, 'blocks' => [$block]],
                        $entry,
                        $answers,
                        $used,
                        $slideLevel,
                    )
                    : [];

                $slideRef = $block['slide_ref'] ?? null;

                /*
                | Storyline sends no bookmark, so the navigation trail that
                | gives Rise its visit counts never fires — but the resume
                | document says which slides were reached. One visit, then,
                | rather than a count: it records that they got there, not how
                | many times.
                */
                $visits = $time[$key]['visits'] ?? 0;

                if ($visits === 0
                    && ((($slideRef !== null) && isset($reached[$slideRef])) || isset($seen[$key]))) {
                    $visits = 1;
                }

                $units[] = [
                    'key' => $key,
                    'title' => $block['title'] ?? $block['label'] ?? 'Slide',
                    'section' => $lesson['title'] ?? null,
                    'kind' => $block['is_question'] ? 'question' : null,
                    'seconds' => $time[$key]['seconds'] ?? null,
                    'visits' => $visits,
                    'complete' => null,
                    'percent' => null,
                    'questions' => $questions,
                    'quiz' => null,
                ];
            }
        }

        return $units;
    }

    /**
     * A quiz lesson's own headline: what was scored and how many times it was
     * sat.
     *
     * Retakes belong to the quiz, not to each question — a retake is the
     * learner sitting the whole thing again, and reporting it per question
     * would multiply one event into a dozen.
     *
     * @param  list<array>  $questions
     */
    private function quizStats(?array $entry, array $questions): array
    {
        $answered = array_filter($questions, fn ($q) => $q['answered']);

        return [
            'answered' => count($answered),
            'total' => count($questions),
            'correct' => count(array_filter($questions, fn ($q) => ($q['correct'] ?? null) === true)),
            'score_percent' => $entry['score'] ?? null,
            'passing_percent' => $entry['passing_score'] ?? null,
            'passed' => $entry['passed'] ?? null,
            'retakes' => $entry['retry_attempts'] ?? null,
        ];
    }

    /**
     * Every question in one lesson, wherever its answer came from.
     *
     * A question is a question. Rise's in-page knowledge checks and the graded
     * quiz differ in where the evidence lives — the first only in the resume
     * document, the second only in the statements — but that is a fact about
     * the format, not about the learner, and the screen should not make a
     * reader care which.
     *
     * So: take the statement where one can be identified, because it is the
     * richer record (it carries every option and the time taken), and fall back
     * to the resume document where it cannot.
     *
     * @param  list<array>  $answers
     * @param  array<int, true>  $used  marks answers already claimed
     * @return list<array>
     */
    private function questionsFor(
        array $lesson,
        ?array $entry,
        array $answers,
        array &$used,
        bool $everyQuestionReports = false,
    ): array {
        $items = is_array($entry['items'] ?? null) ? $entry['items'] : [];
        $isQuiz = ($lesson['type'] ?? null) === 'quiz';

        $questions = [];
        $unmatched = [];

        foreach ($lesson['blocks'] ?? [] as $block) {
            if (! ($block['is_question'] ?? false)) {
                continue;
            }

            $index = (int) ($block['index'] ?? 0);
            $key = $this->match($block, $answers, $used);

            if ($key !== null) {
                $used[$key] = true;
                $questions[] = $this->fromStatement($answers[$key], $block);

                continue;
            }

            $questions[] = $this->fromResume($block, $this->blockState($items, $block));
            $unmatched[] = count($questions) - 1;
        }

        /*
        | Only inside a quiz, and only for what is still unclaimed.
        |
        | The quiz lesson's questions ARE the graded statements, so pairing what
        | is left over in order is safe there. Doing it anywhere else was the
        | bug: a knowledge check five blocks into a chapter was being handed the
        | fifth graded answer from the final quiz, and reported as answered with
        | somebody else's response.
        */
        /*
        | Pair what is left over, in order — but only where every question in
        | the package reports, so a leftover answer can only belong to a
        | leftover question.
        |
        | That holds in two places and nowhere else. Inside a quiz lesson, whose
        | questions ARE the graded statements. And throughout a Storyline
        | course, where every question is a slide that goes through the
        | interaction API — unlike Rise, whose in-page checks report nothing at
        | all, so a leftover answer there belongs to the final quiz and pairing
        | it with a knowledge check is how a chapter question ended up wearing a
        | quiz answer.
        |
        | Storyline also needs this more than Rise does: its slide titles are
        | the author's names for slides ("MULTIPLE CHOICE QUESTION"), not the
        | question text, so title matching frequently finds nothing even though
        | the statement is right there.
        */
        if (($isQuiz || $everyQuestionReports) && $unmatched !== []) {
            $spare = array_values(array_filter(
                array_keys($answers),
                fn ($key) => ! isset($used[$key]),
            ));

            foreach ($unmatched as $position => $slot) {
                if (! isset($spare[$position])) {
                    break;
                }

                $used[$spare[$position]] = true;
                $questions[$slot] = $this->fromStatement(
                    $answers[$spare[$position]],
                    $lesson['blocks'][$slot] ?? [],
                );
            }
        }

        return $questions;
    }

    /**
     * Which statement answers this block, by identity rather than by position.
     *
     * Identifier first — the driver writes a response id as
     * `<activityId>#<blockId>`, so the block's id sits inside the statement's
     * rather than equalling it. Then the question text, which both sides carry
     * for a graded question.
     *
     * Returns null rather than guessing. A question shown as unanswered when it
     * was answered is a visible fault someone reports; a question shown with
     * another question's answer is a wrong training record nobody notices.
     *
     * @param  list<array>  $answers
     * @param  array<int, true>  $used
     */
    private function match(array $block, array $answers, array $used): ?int
    {
        /*
        | The question's identity, not the block's.
        |
        | A knowledge-check block wraps its question: the block has one id and
        | no title at all, while the question inside has its own id — and the
        | id the content puts on the statement is the question's. Matching on
        | the block's meant matching on the wrong string against an empty one,
        | so every in-page question came back unanswered.
        */
        $question = is_array($block['question'] ?? null) ? $block['question'] : [];

        /*
        | Storyline's slide reference first, where there is one.
        |
        | Its interactions arrive as `…#Scene3_Slide1_MultiChoice_0_0`, so the
        | scene and slide numbers are the only identifying thing in the
        | statement — the slide's internal id never appears, and its title is
        | the author's name for the slide rather than the question text. This is
        | an exact match rather than a guess at position.
        */
        $ref = $block['ref'] ?? null;

        if (is_string($ref) && $ref !== '') {
            foreach ($answers as $key => $answer) {
                if (isset($used[$key])) {
                    continue;
                }

                if (is_string($answer['id'] ?? null) && str_contains($answer['id'], $ref)) {
                    return $key;
                }
            }
        }

        $id = $question['id'] ?? $block['id'] ?? null;

        if (is_string($id) && $id !== '') {
            foreach ($answers as $key => $answer) {
                if (isset($used[$key])) {
                    continue;
                }

                $answerId = $answer['id'] ?? null;

                if (is_string($answerId) && $answerId !== ''
                    && (str_contains($answerId, $id) || str_contains($id, $answerId))) {
                    return $key;
                }
            }
        }

        $title = $this->normalise($question['title'] ?? $block['title'] ?? null);

        if ($title !== null) {
            foreach ($answers as $key => $answer) {
                if (isset($used[$key])) {
                    continue;
                }

                if ($this->normalise($answer['title'] ?? null) === $title) {
                    return $key;
                }
            }
        }

        return null;
    }

    private function normalise(?string $text): ?string
    {
        if (! is_string($text) || trim($text) === '') {
            return null;
        }

        $plain = strtolower(trim(preg_replace('/\s+/u', ' ', strip_tags($text)) ?? ''));

        return $plain === '' ? null : $plain;
    }

    /** A question as the statements record it — options, timing and all. */
    private function fromStatement(array $answer, array $block): array
    {
        $question = is_array($block['question'] ?? null) ? $block['question'] : [];
        $options = $answer['options'] ?? [];

        /*
        | Not every interaction type sends its choices — a fill-in has none to
        | send. Where the statement carried no list but the package declared
        | one, the package's is used, so the right answer is still shown.
        */
        /*
        | Storyline sends no choice list at all — `choices: null` on every
        | interaction — and its slide data holds the option text only as
        | anonymous text objects, indistinguishable from the question, the
        | button labels and the feedback. So the distractors are genuinely not
        | recoverable.
        |
        | What IS known is what the learner picked and what was right, and those
        | are shown in the same shape as a full list so the screen reads the
        | same either way — with the gap stated rather than implied.
        */
        $partial = false;

        if ($options === [] && ($question['options'] ?? []) === []) {
            $options = $this->fromResponses($answer);
            $partial = $options !== [];
        }

        if ($options === [] && ($question['options'] ?? []) !== []) {
            $chosen = $this->normalise($answer['response'] ?? null);

            foreach ($question['options'] as $option) {
                $options[] = [
                    'text' => $option['text'] ?? '',
                    'chosen' => $chosen !== null
                        && $this->normalise($option['text'] ?? null) === $chosen,
                    'correct' => (bool) ($option['correct'] ?? false),
                ];
            }
        }

        return [
            'title' => $answer['title'] ?? $question['title'] ?? $block['title'] ?? 'Question',
            'type' => $answer['type'] ?? null,
            'answered' => ($answer['response'] ?? null) !== null,
            'response' => $answer['response'] ?? null,
            'correct' => $answer['correct'] ?? null,
            'correct_response' => $answer['correct_response'] ?? null,
            'seconds' => $answer['seconds'] ?? null,
            'options' => $options,
            'source' => 'statement',
            'choice_recorded' => ($answer['response'] ?? null) !== null,

            // The list shows the answer given and the answer expected, but not
            // the options passed over — the content never sent them.
            'options_partial' => $partial,
        ];
    }

    /**
     * An option list built from just the two answers that are known.
     *
     * One row when they got it right, two when they did not, and one — the
     * right answer — when they never picked anything. Which is exactly the
     * three states the full list renders, so nothing downstream has to care
     * that this one is shorter.
     *
     * @return list<array{text: string, chosen: bool, correct: bool}>
     */
    private function fromResponses(array $answer): array
    {
        $given = $answer['response'] ?? null;
        $right = $answer['correct_response'] ?? null;
        $correct = $answer['correct'] ?? null;

        $rows = [];

        if (is_string($given) && trim($given) !== '') {
            $rows[] = [
                'text' => $given,
                'chosen' => true,
                'correct' => $correct === true,
            ];
        }

        // Only when it differs from what they chose — otherwise a correct
        // answer would be listed twice, once as theirs and once as the answer.
        if (is_string($right) && trim($right) !== ''
            && $this->normalise($right) !== $this->normalise(is_string($given) ? $given : null)) {
            $rows[] = [
                'text' => $right,
                'chosen' => false,
                'correct' => true,
            ];
        }

        return $rows;
    }

    /**
     * A question as the resume document records it.
     *
     * Rise records an answered choice question in ways that share nothing with
     * plain text, and getting any of them wrong reports a learner who answered
     * as one who did not:
     *
     *  - the pick is an INDEX, not the option's words
     *  - the index refers to the order the options were SHOWN, which Rise
     *    shuffles, so it has to be mapped back through that order
     *  - for a knowledge check the whole record sits one level down, inside the
     *    block, keyed by the question's own id
     *
     * So the evidence is looked for in both places and read every way it can
     * be written, and the question counts as answered on any of them.
     */
    private function fromResume(array $block, array $state): array
    {
        $question = is_array($block['question'] ?? null) ? $block['question'] : [];

        $inner = $this->innerState($state, $question['id'] ?? null);
        $evidence = $inner ?? $state;

        $response = $evidence['response'] ?? null;
        $picked = $this->picked($evidence);
        $correct = $evidence['correct'] ?? $state['correct'] ?? null;

        /*
        | Completion is the only thing Rise records about an in-page question.
        |
        | Confirmed against a real resume document: every block entry in it is
        | exactly {"c": 1} — complete — and nothing else. No response, no
        | selected index, no correctness flag, for any block in any lesson. A
        | knowledge check cannot be completed without being answered, so
        | completion IS the evidence that it was; it is simply the only
        | evidence there is.
        |
        | Reported as answered on that basis, with the choice reported as
        | unrecorded rather than as absent. "Not answered" was a statement about
        | the learner and it was false.
        */
        $complete = ($evidence['complete'] ?? false) === true
            || ($state['complete'] ?? false) === true;

        $answered = ($evidence['submitted'] ?? false) === true
            || $response !== null
            || $correct !== null
            || $picked !== []
            || $complete;

        // Did anything actually say WHAT they chose?
        $choiceRecorded = $response !== null || $picked !== [];

        $chosenText = is_scalar($response) ? $this->normalise((string) $response) : null;

        $options = [];
        $chosenLabels = [];

        foreach (array_values($question['options'] ?? []) as $position => $option) {
            $chosen = $answered && (
                in_array($position, $picked, true)
                || ($chosenText !== null && (
                    $this->normalise($option['text'] ?? null) === $chosenText
                    || $this->normalise($option['id'] ?? null) === $chosenText
                ))
            );

            if ($chosen) {
                $chosenLabels[] = $option['text'] ?? '';
            }

            $options[] = [
                'text' => $option['text'] ?? '',
                'chosen' => $chosen,
                'correct' => (bool) ($option['correct'] ?? false),
            ];
        }

        return [
            'title' => $question['title'] ?? $block['title'] ?? $block['label'] ?? 'Question',
            'type' => $question['type'] ?? $block['variant'] ?? null,
            'answered' => $answered,

            // The words rather than the index, where the index resolved to an
            // option. An index on its own tells a reader nothing.
            'response' => $chosenLabels !== []
                ? implode(', ', $chosenLabels)
                : (is_scalar($response) ? (string) $response : null),

            'correct' => $correct,
            'correct_response' => null,
            'seconds' => null,
            'options' => $options,
            'retry_attempts' => $evidence['retry_attempts'] ?? $state['retry_attempts'] ?? null,
            'source' => 'resume',

            /*
            | Whether the record says which option was picked, as opposed to
            | only that the question was dealt with. The screen has to be able
            | to tell those apart: one is a gap in what Articulate reports, the
            | other would be a claim about the learner.
            */
            'choice_recorded' => $choiceRecorded,
        ];
    }

    /**
     * The resume document's record for one block.
     *
     * The key a block is filed under is not dependable. It may be the block's
     * ordinal within the whole lesson, its ordinal among only the blocks Rise
     * bothers to track — which is a different number as soon as a lesson holds
     * any plain text — or its identifier.
     *
     * So the entry is looked for by identity first, then by a stated index,
     * and only then by position. Position last, because it is the one that can
     * silently return the wrong block rather than nothing: a knowledge check
     * at block eleven reading the entry filed under eleven, which is some other
     * block entirely.
     */
    private function blockState(array $items, array $block): array
    {
        $id = $block['id'] ?? null;

        if (is_string($id) && $id !== '') {
            if (is_array($items[$id] ?? null)) {
                return $items[$id];
            }

            foreach ($items as $item) {
                if (is_array($item) && ($item['id'] ?? null) === $id) {
                    return $item;
                }
            }
        }

        $index = (int) ($block['index'] ?? 0);

        foreach ($items as $item) {
            if (is_array($item) && ($item['index'] ?? null) !== null && (int) $item['index'] === $index) {
                return $item;
            }
        }

        return is_array($items[(string) $index] ?? null) ? $items[(string) $index] : [];
    }

    /**
     * The question's own record, one level inside the block.
     *
     * Rise keys a lesson's blocks by ordinal but a block's items by identifier,
     * so this is a lookup by the question's id rather than by position. Falls
     * back to the block's only child where there is exactly one, because a
     * knowledge check holds exactly one question and the id is the only thing
     * that might not line up.
     */
    private function innerState(array $state, ?string $questionId): ?array
    {
        $items = is_array($state['items'] ?? null) ? $state['items'] : [];

        if ($items === []) {
            return null;
        }

        if (is_string($questionId) && is_array($items[$questionId] ?? null)) {
            return $items[$questionId];
        }

        return count($items) === 1 && is_array(reset($items)) ? reset($items) : null;
    }

    /**
     * Which option positions were selected, in the authored order.
     *
     * @return list<int>
     */
    private function picked(array $state): array
    {
        $indices = is_array($state['selected_indices'] ?? null) ? $state['selected_indices'] : null;

        if ($indices === null) {
            $single = $state['selected_index'] ?? null;
            $indices = $single === null ? [] : [(int) $single];
        }

        /*
        | Rise shuffles the options and then stores the position in the shuffled
        | order. Without mapping back, a learner who picked the right answer is
        | shown as having picked whichever option happens to sit at that
        | position in the authored list.
        */
        $shuffle = $state['shuffled_answer_indices'] ?? null;

        if (is_array($shuffle) && $shuffle !== []) {
            $indices = array_map(
                fn ($i) => is_numeric($shuffle[$i] ?? null) ? (int) $shuffle[$i] : $i,
                $indices,
            );
        }

        return array_values(array_filter($indices, fn ($i) => is_int($i) && $i >= 0));
    }

    /**
     * Time in each place and how many times it was entered.
     *
     * Time is the gap between one arrival and the next, summed over every
     * visit. It is wall-clock between navigations and not attention — a tab
     * left open on a slide accrues every minute of it — and the screen says so.
     *
     * @param  Collection<int, ContentPackageProgressEvent>  $events
     * @return array<string, array{seconds: int, visits: int}>
     */
    private function timeAndVisits(Collection $events): array
    {
        $moves = $events->where('event', 'navigated')->values();
        $totals = [];
        $count = $moves->count();

        foreach ($moves as $position => $move) {
            $key = $move->block_index === null
                ? "{$move->lesson_index}:*"
                : "{$move->lesson_index}:{$move->block_index}";

            $totals[$key] ??= ['seconds' => 0, 'visits' => 0];
            $totals[$key]['visits']++;

            $next = $position + 1 < $count ? $moves[$position + 1]->at : null;

            if ($next !== null) {
                $totals[$key]['seconds'] += max(0, $next->getTimestamp() - $move->at->getTimestamp());
            }
        }

        return $totals;
    }

    /**
     * Every navigation from every session of this attempt.
     *
     * @return Collection<int, ContentPackageProgressEvent>
     */
    private function trail(ContentPackageSession $session): Collection
    {
        $sessionIds = ContentPackageSession::query()
            ->where('content_package_id', $session->content_package_id)
            ->where('user_id', $session->user_id)
            ->where('registration', $session->registration)
            ->pluck('id');

        return ContentPackageProgressEvent::query()
            ->whereIn('content_package_session_id', $sessionIds)
            ->orderBy('at')
            ->get();
    }

    private function resumeDocument(ContentPackageSession $session): ?string
    {
        return ContentPackageState::query()
            ->where('content_package_id', $session->content_package_id)
            ->where('user_id', $session->user_id)
            ->where('registration', $session->registration)
            ->where('state_id', 'generic_data')
            ->value('document');
    }
}
