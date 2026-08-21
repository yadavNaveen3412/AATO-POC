<?php

namespace App\Services\Cmi5;

use App\Models\ContentPackage;
use App\Models\ContentPackageLaunchToken;
use App\Models\ContentPackageSession;
use App\Models\ContentPackageState;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Builds a cmi5 launch.
 *
 * Four things have to happen before the learner's browser loads the content,
 * and the order matters:
 *
 *   1. open a session row — this is the attempt record
 *   2. write LMS.LaunchData, which the AU reads at startup to learn its
 *      session id, moveOn criterion and mastery score
 *   3. record the LMS's own `launched` statement
 *   4. mint a single-use fetch token
 *
 * The credential never travels in the launch URL. The AU gets a fetch URL, and
 * POSTs to it once to exchange the token for its authorisation. That is the
 * one thing cmi5 adds over plain xAPI that matters most here: raw xAPI hands
 * the browser a long-lived LRS credential in a query string.
 */
class LaunchService
{
    /** Snake-case storage -> the spec's own spelling, which the AU expects. */
    private const MOVE_ON_SPEC = [
        'passed' => 'Passed',
        'completed' => 'Completed',
        'completed_and_passed' => 'CompletedAndPassed',
        'completed_or_passed' => 'CompletedOrPassed',
        'not_applicable' => 'NotApplicable',
    ];

    public function __construct(private StatementService $statements) {}

    /**
     * @return array{session: ContentPackageSession, launch_url: string}
     */
    public function launch(ContentPackage $package, User $user, Request $request): array
    {
        if ($package->status !== 'active') {
            throw new RuntimeException(
                'This package version is not active. Only an approved version can be delivered to a learner.'
            );
        }

        return DB::transaction(function () use ($package, $user, $request) {
            $session = ContentPackageSession::create([
                'content_package_id' => $package->id,
                'user_id' => $user->id,
                'registration' => $this->registrationFor($package, $user),
                'launch_mode' => 'normal',
                'launched_at' => now(),
                'launch_ip' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
            ]);

            $token = $this->issueToken($session);

            /*
            | SCORM stops here.
            |
            | There is no launch data to write and no `launched` statement to
            | record: SCORM content reads nothing before it starts and reports
            | through a data model rather than a journal. The learner is sent to
            | the player page — which IS the runtime — holding a single-use
            | token it exchanges for the attempt's credential.
            */
            if ($package->standard === 'scorm') {
                return [
                    'session' => $session,
                    'launch_url' => route('scorm.play', ['token' => $token]),
                ];
            }

            $this->writeLaunchData($package, $session, $user);

            $this->statements->record(
                $this->launchedStatement($package, $session, $user),
                $session
            );

            return [
                'session' => $session,
                'launch_url' => $this->buildUrl($package, $session, $user, $token),
            ];
        });
    }

    /**
     * A registration groups the sessions of one attempt at the course.
     *
     * Reused while the learner is still working through the package, so their
     * resume state carries across sessions. A fresh one once they have
     * satisfied it, so a revisit reads as a new attempt rather than as edits to
     * a finished record.
     */
    private function registrationFor(ContentPackage $package, User $user): string
    {
        $latest = ContentPackageSession::where('content_package_id', $package->id)
            ->where('user_id', $user->id)
            ->orderByDesc('launched_at')
            ->first();

        if ($latest && ! $latest->satisfied) {
            return $latest->registration;
        }

        return (string) Str::uuid();
    }

    /**
     * The state document the AU fetches at startup.
     *
     * moveOn comes from the PACKAGE — the author declared it in cmi5.xml, which
     * is what makes the completion rule auditable rather than a convention
     * living in our code.
     *
     * masteryScore is ours where we have set one. cmi5 requires the AU to use
     * the LMS's mastery score in place of whatever was configured inside the
     * authoring tool, so sending it is how the pass mark reaches the content at
     * all — and it is the same number the record is judged against afterwards,
     * so the content and the register cannot end up applying different bars.
     */
    private function writeLaunchData(ContentPackage $package, ContentPackageSession $session, User $user): void
    {
        $iri = config('cmi5.iri');

        $data = [
            'contextTemplate' => [
                'contextActivities' => [
                    'grouping' => [['id' => $package->activity_id]],
                ],
                'extensions' => [
                    $iri['session_id'] => $session->id,
                ],
            ],
            'launchMode' => 'Normal',
            'launchMethod' => 'AnyWindow',
            'launchParameters' => '',
            'moveOn' => self::MOVE_ON_SPEC[$package->move_on] ?? 'NotApplicable',
            'entitlementKey' => ['courseStructure' => $package->id],
        ];

        $masteryScore = $package->effectiveMasteryScore();

        if ($masteryScore !== null) {
            $data['masteryScore'] = $masteryScore;
        }

        ContentPackageState::updateOrCreate(
            [
                'content_package_id' => $package->id,
                'user_id' => $user->id,
                'registration' => $session->registration,
                'state_id' => 'LMS.LaunchData',
            ],
            [
                'document' => json_encode($data, JSON_UNESCAPED_SLASHES),
                'content_type' => 'application/json',
            ]
        );
    }

    private function issueToken(ContentPackageSession $session): string
    {
        $token = Str::random(64);

        ContentPackageLaunchToken::create([
            'content_package_session_id' => $session->id,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addSeconds((int) config('cmi5.fetch_token_ttl')),
        ]);

        return $token;
    }

    /**
     * Merge the cmi5 parameters into whatever query string the AU's own url
     * already carried. Appending blindly with '?' corrupts an AU whose url in
     * cmi5.xml was already parameterised.
     */
    private function buildUrl(
        ContentPackage $package,
        ContentPackageSession $session,
        User $user,
        string $token,
    ): string {
        $base = $package->launchBaseUrl();

        [$path, $existing] = array_pad(explode('?', $base, 2), 2, '');

        parse_str($existing, $params);

        // array_merge, not '+=': if the AU's own url happened to use one of
        // these names, the cmi5 value has to win or the launch is malformed.
        $params = array_merge($params, [
            'endpoint' => rtrim(url('/api/cmi5/lrs'), '/').'/',
            'fetch' => url('/api/cmi5/fetch').'?token='.urlencode($token),
            'actor' => json_encode($this->actor($user), JSON_UNESCAPED_SLASHES),
            'registration' => $session->registration,
            'activityId' => $package->au_id ?: $package->activity_id,
        ]);

        return $path.'?'.http_build_query($params);
    }

    /**
     * The learner as an xAPI Agent.
     *
     * An account identifier rather than an mbox: the learner's email is not
     * needed to identify them here, and putting it in every statement would
     * spread personal data across the journal for no gain.
     */
    private function actor(User $user): array
    {
        return [
            'objectType' => 'Agent',
            'name' => $user->name,
            'account' => [
                'homePage' => rtrim((string) config('cmi5.actor_home_page'), '/'),
                'name' => (string) $user->id,
            ],
        ];
    }

    private function launchedStatement(ContentPackage $package, ContentPackageSession $session, User $user): array
    {
        $iri = config('cmi5.iri');

        $context = [
            'registration' => $session->registration,
            'contextActivities' => [
                'category' => [['id' => $iri['category_cmi5']]],
                'grouping' => [['id' => $package->activity_id]],
            ],
            'extensions' => [
                $iri['session_id'] => $session->id,
                $iri['launch_mode'] => 'Normal',
            ],
        ];

        $masteryScore = $package->effectiveMasteryScore();

        if ($masteryScore !== null) {
            $context['extensions'][$iri['mastery_score']] = $masteryScore;
        }

        return [
            'id' => (string) Str::uuid(),
            'actor' => $this->actor($user),
            'verb' => [
                'id' => config('cmi5.verbs.launched'),
                'display' => ['en-US' => 'launched'],
            ],
            'object' => ['id' => $package->au_id ?: $package->activity_id, 'objectType' => 'Activity'],
            'context' => $context,
            'timestamp' => now()->toIso8601String(),
        ];
    }
}
