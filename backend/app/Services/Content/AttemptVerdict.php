<?php

namespace App\Services\Content;

use App\Models\ContentPackageSession;

/**
 * Decides pass or fail, for every standard.
 *
 * Extracted so there is exactly one of it. cmi5 and SCORM report their results
 * through completely different mechanisms, and the temptation is to let each
 * reach its own verdict from its own data — which would be two implementations
 * of the organisation's pass mark, free to drift, in the one place where
 * drifting is least acceptable. An auditor asking "how was this pass arrived
 * at" has to get the same answer whichever tool the content came from.
 *
 * The rule is unchanged from where it started: the content's claim is kept in
 * au_success and never overwritten; `success` is the record's own finding; and
 * where a pass mark exists it is reached by comparing the score against it
 * rather than by believing the verb, the lesson_status, or anything else the
 * content asserts about itself.
 */
class AttemptVerdict
{
    public function apply(ContentPackageSession $session): void
    {
        $session->loadMissing('package');

        $required = $session->package?->effectiveMasteryScore();
        $claimed = $session->au_success;

        if ($required === null) {
            $session->fill([
                'success' => $claimed,
                'success_source' => 'au',
                'success_note' => null,
            ])->save();

            return;
        }

        $mark = round($required * 100);

        // Nothing has been claimed and nothing has been finished, so there is
        // no verdict to reach yet. Saying so beats stamping every attempt with
        // a complaint about a missing score the moment it is launched.
        if ($claimed === 'unknown' && $session->completion !== 'completed') {
            $session->fill([
                'success' => 'unknown',
                'success_source' => 'au',
                'success_note' => null,
            ])->save();

            return;
        }

        if ($session->score_scaled === null) {
            /*
            | A pass mark applies and nothing scored against it. An unevidenced
            | pass is not recorded as a pass: putting one in the training record
            | asserts something the journal cannot support, and the record is
            | the artifact that gets audited.
            */
            $session->fill([
                'success' => $claimed === 'failed' ? 'failed' : 'unknown',
                'success_source' => 'lms',
                'success_note' => $claimed === 'passed'
                    ? "The content reported a pass but sent no score, so the {$mark}% pass mark could not be applied. Not recorded as a pass."
                    : "No score was reported, so the {$mark}% pass mark could not be applied.",
            ])->save();

            return;
        }

        $scored = round($session->score_scaled * 100);
        $passed = $session->score_scaled >= $required;

        // Where the number came from belongs in the sentence. A mark this LMS
        // reconstructed from question statements is not the same evidence as
        // one the assessment engine graded and sent, and a reader must not have
        // to go looking to find out which they are being shown.
        $origin = $session->score_source === 'derived'
            ? ' (worked out from the recorded answers, not reported by the content)'
            : '';

        $note = match (true) {
            $passed && $claimed === 'failed' => "Scored {$scored}%{$origin}, at or above the {$mark}% pass mark, although the content reported a failure.",
            ! $passed && $claimed === 'passed' => "Scored {$scored}%{$origin}, below the {$mark}% pass mark. The content reported a pass; the pass mark decides.",
            default => "Scored {$scored}%{$origin} against a {$mark}% pass mark.",
        };

        $session->fill([
            'success' => $passed ? 'passed' : 'failed',
            'success_source' => 'lms',
            'success_note' => $note,
        ])->save();
    }
}
