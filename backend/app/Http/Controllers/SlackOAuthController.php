<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\UserSlackAccount;
use App\Services\Slack\SlackOAuthService;
use Illuminate\Http\Request;
use App\Services\Slack\SlackService;

class SlackOAuthController extends Controller
{
    // Frontend dashboard base URL. Was hard-coded to :5173; it now comes from
    // config, which reads FRONTEND_URL — the same value config/cors.php uses,
    // so the two cannot drift apart.
    private string $frontendUrl;

    public function __construct(
        private readonly SlackOAuthService $oauth,
        private readonly SlackService $slack
    ) {
        $this->frontendUrl = rtrim((string) config('app.frontend_url'), '/');
    }

    /**
     * Return Slack OAuth authorization URL for the authenticated user.
     */
    public function connect(Request $request)
    {
        return response()->json([
            'authorization_url' => $this->oauth->getAuthorizationUrl($request->user()),
        ]);
    }

    /**
     * Slack OAuth callback — invoked directly by Slack in the browser.
     * Redirects back to the frontend dashboard instead of returning JSON.
     */
    public function callback(Request $request)
    {
        try {

            $payload = $this->oauth->decodeState(
                $request->query('state')
            );

            $user = User::findOrFail(
                $payload['user_id']
            );

            $response = $this->oauth->exchangeCodeForToken(
                $request->query('code')
            );

            $this->oauth->saveUserSlackAccount(
                $user,
                $response
            );

            return redirect($this->frontendUrl . '/dashboard?slack=connected');

        } catch (\Throwable $e) {

            $message = urlencode($e->getMessage());
            return redirect($this->frontendUrl . '/dashboard?slack=error&message=' . $message);

        }
    }

    /**
     * Return the Slack connection status for the currently authenticated user.
     * Called by the dashboard on load to decide whether to show
     * "Connect Slack" or "Connected".
     */
    public function status(Request $request)
    {
        $account = UserSlackAccount::where('user_id', $request->user()->id)
            ->where('connected', true)
            ->first();

        if (!$account) {
            return response()->json(['connected' => false]);
        }

        return response()->json([
            'connected' => true,
            'team_name' => $account->team_name,
            'slack_user_id' => $account->slack_user_id,
            'connected_at' => $account->connected_at,

        ]);
    }

    public function authTest(Request $request)
    {
        return response()->json(
            $this->slack
                ->usingUser($request->user())
                ->authTest()
        );
    }
}