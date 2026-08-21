<?php

namespace App\Http\Controllers;

use App\Models\ContentPackageSession;
use App\Services\Scorm\ScormRuntime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What the SCORM player talks to.
 *
 * Deliberately not a per-call surface. SCORM's own API is synchronous — the
 * content expects GetValue to return a string immediately — so the player holds
 * the data model in memory and flushes writes here in batches. One HTTP call
 * per SetValue would put a network round trip inside a synchronous JavaScript
 * function, which is exactly the design that makes SCORM courses feel broken
 * on a slow connection.
 */
class ScormRuntimeController extends Controller
{
    public function __construct(private ScormRuntime $runtime) {}

    /** The whole data model, so the player can answer GetValue without asking. */
    public function state(Request $request): JsonResponse
    {
        $session = $this->session($request);

        return response()->json([
            'session_id' => $session->id,
            'values' => $this->runtime->values($session),
        ]);
    }

    public function initialize(Request $request): JsonResponse
    {
        $this->runtime->initialize($this->session($request));

        return response()->json(['ok' => true]);
    }

    /**
     * A batch of data model writes, in the order the content made them.
     *
     * Order is preserved because it carries meaning: a course that sets the
     * score after the status is making a different claim from one that sets it
     * before, and the journal has to be able to show which happened.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'values' => ['required', 'array'],
            'values.*' => ['nullable'],
        ]);

        $this->runtime->set($this->session($request), $validated['values']);

        return response()->json(['ok' => true]);
    }

    public function commit(Request $request): JsonResponse
    {
        $session = $this->session($request);

        // A commit usually arrives with the values it is committing.
        $values = $request->input('values');

        if (is_array($values) && $values !== []) {
            $this->runtime->set($session, $values);
        }

        $this->runtime->commit($session);

        return response()->json(['ok' => true]);
    }

    public function terminate(Request $request): JsonResponse
    {
        $session = $this->session($request);

        $values = $request->input('values');

        if (is_array($values) && $values !== []) {
            $this->runtime->set($session, $values);
        }

        $this->runtime->terminate($session);

        return response()->json(['ok' => true]);
    }

    private function session(Request $request): ContentPackageSession
    {
        return $request->attributes->get('scorm_session');
    }
}
