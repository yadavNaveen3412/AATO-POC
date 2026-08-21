<?php

namespace App\Http\Controllers;

use App\Models\ContentPackageLaunchToken;
use App\Services\Scorm\ScormRuntime;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * The page a SCORM course is opened inside.
 *
 * This has no cmi5 equivalent and cannot have one. SCORM content finds the LMS
 * by walking up window.parent looking for an object called API — so there must
 * BE a parent window, owned by us, holding that object, with the content in a
 * frame beneath it. The player is not a convenience; it is the runtime.
 *
 * It is also the reason SCORM content cannot be isolated. A cmi5 package talks
 * to an endpoint and can be served from anywhere; a SCORM package has to reach
 * into this page's JavaScript, which the browser only permits same-origin. The
 * separate content host that protects a cmi5 deployment is not available here,
 * and no amount of configuration changes that.
 */
class ScormPlayerController extends Controller
{
    public function __construct(private ScormRuntime $runtime) {}

    /**
     * Spends the single-use launch token and renders the runtime.
     *
     * The token is exchanged here rather than by the content, because SCORM
     * content has no idea any of this exists — it expects to find an API and
     * nothing more. So the page arrives already holding the credential its
     * frame will end up using.
     */
    public function show(Request $request): View|Response
    {
        $token = (string) $request->query('token', '');

        if ($token === '') {
            return response('This course must be opened from the course list.', 400);
        }

        $record = ContentPackageLaunchToken::with('session.package')
            ->where('token_hash', ContentPackageLaunchToken::hash($token))
            ->first();

        if (! $record || ! $record->fetchTokenIsSpendable() || ! $record->session) {
            return response(
                'This launch link has already been used or has expired. Open the course again from the course list.',
                410
            );
        }

        $session = $record->session;
        $package = $session->package;

        if ($package === null) {
            return response('The version this attempt belongs to is missing.', 410);
        }

        return view('scorm.player', [
            'auth' => $record->exchange(),
            'session' => $session,
            'package' => $package,

            // '1.2' exposes window.API; '2004' exposes window.API_1484_11.
            // Content recognises one and not the other, so this is read from
            // the manifest at upload and never guessed.
            'version' => $package->scorm_version ?: '1.2',

            'contentUrl' => $package->launchBaseUrl(),

            // Preloaded so GetValue can answer synchronously, which is what the
            // content requires and what an HTTP call could never do.
            'values' => $this->runtime->values($session),

            'endpoint' => rtrim(url('/api/scorm'), '/'),
        ]);
    }
}
