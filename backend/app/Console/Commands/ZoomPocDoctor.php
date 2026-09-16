<?php

namespace App\Console\Commands;

use App\Models\ZoomHostAccount;
use App\Services\Zoom\ZoomClient;
use Illuminate\Console\Command;

/**
 * Does the Zoom app actually have what the POC needs?
 *
 * ── WHY THIS EXISTS AT ALL
 *
 * A missing Zoom scope does not present as a missing scope. An app granted
 * meeting:write but not meeting:read books every class perfectly and then
 * cannot start a single one, which reads as "the meeting does not exist". An
 * app without the ZAK scope schedules flawlessly and fails at the one moment
 * that matters, in front of learners.
 *
 * So each capability is exercised for real and reported separately, before any
 * of it is discovered the hard way. Zoom names the exact scope it wanted in the
 * error body, which is why the message is printed verbatim: it turns a day of
 * guessing into a checkbox.
 *
 *   php artisan zoom:poc-doctor
 *   php artisan zoom:poc-doctor --email=host@example.com
 *
 * ⚠️ --create actually books a meeting on the account. It deletes it again if
 * the delete scope is granted, and says so plainly if it cannot.
 */
class ZoomPocDoctor extends Command
{
    protected $signature = 'zoom:poc-doctor
                            {--email= : Probe this Zoom account instead of the seeded pool}
                            {--create : Also create and then delete a throwaway meeting}';

    protected $description = 'Check the Zoom credentials, scopes and pool accounts the POC depends on';

    public function handle(ZoomClient $zoom): int
    {
        $failures = 0;

        $this->line('');
        $this->info('Zoom host pool — preflight');
        $this->line('');

        foreach (['account_id', 'client_id', 'client_secret'] as $key) {
            if (! config("zoom.{$key}")) {
                $this->error("  ✗  ZOOM_" . strtoupper($key) . " is empty in .env");
                $failures++;
            }
        }

        if ($failures > 0) {
            return self::FAILURE;
        }

        // ── 1. Credentials ────────────────────────────────────────────────
        try {
            $zoom->accessToken();
            $this->line('  <fg=green>✓</>  Server-to-Server credentials accepted');
        } catch (\Throwable $e) {
            $this->error('  ✗  ' . $e->getMessage());

            return self::FAILURE;
        }

        // ── Which accounts to probe ───────────────────────────────────────
        $emails = $this->option('email')
            ? [$this->option('email')]
            : ZoomHostAccount::where('is_active', true)->pluck('zoom_user_id')->all();

        if ($emails === []) {
            $this->warn('  !  No active rows in zoom_host_accounts. Seed the pool, or pass --email=');

            return self::FAILURE;
        }

        foreach ($emails as $email) {
            $this->line('');
            $this->line("  <fg=cyan>{$email}</>");

            // ── 2. meeting:read:admin ─────────────────────────────────────
            try {
                $live = $zoom->liveMeetings($email);
                $this->line('  <fg=green>✓</>  meeting:read:admin — ' . count($live) . ' meeting(s) live now');
            } catch (\Throwable $e) {
                $this->error('  ✗  meeting:read:admin — ' . $e->getMessage());
                $failures++;
            }

            /*
            | ── 3. THE ONE THE WHOLE POC RESTS ON ─────────────────────────
            |
            | Without user:read:zak:admin there is no host credential to hand
            | over, and the central claim cannot be demonstrated at all — not
            | worked around, not degraded. Everything else here is plumbing.
            */
            try {
                $zak = $zoom->mintZak($email, (int) config('zoom.zak_ttl'));
                $this->line('  <fg=green>✓</>  user:read:zak:admin — host credential minted (' . strlen($zak) . ' chars)');
                $this->reportZakLifetime($zak);
            } catch (\Throwable $e) {
                $this->error('  ✗  user:read:zak:admin — ' . $e->getMessage());
                $this->line('     <fg=yellow>This is the scope the POC cannot work without.</>');
                $failures++;
            }

            // ── 4. meeting:write:admin, and the delete scope behind it ────
            if ($this->option('create')) {
                $this->probeCreateAndDelete($zoom, $email, $failures);
            }
        }

        $this->line('');

        if ($failures > 0) {
            $this->error("  {$failures} check(s) failed.");
            $this->line('  Fix at marketplace.zoom.us → your app → Scopes, then <fg=yellow>re-activate the app</>.');
            $this->line('  A scope added but not re-activated changes nothing.');

            return self::FAILURE;
        }

        $this->info('  All checks passed.');

        return self::SUCCESS;
    }

    /**
     * Does Zoom honour the ttl we asked for?
     *
     * Worth knowing rather than assuming: the short TTL is the entire
     * mitigation for a leaked start link, because Zoom does not burn a ZAK on
     * redemption. If the token comes back with a two-hour life regardless, that
     * mitigation does not exist and the ticket's own two minutes are all there
     * is.
     */
    protected function reportZakLifetime(string $zak): void
    {
        $parts = explode('.', $zak);

        if (count($parts) < 2) {
            return;
        }

        $claims = json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true);

        if (! isset($claims['exp'], $claims['iat'])) {
            return;
        }

        $seconds = (int) $claims['exp'] - (int) $claims['iat'];
        $asked = (int) config('zoom.zak_ttl');

        $seconds === $asked
            ? $this->line("     lifetime {$seconds}s, exactly as requested")
            : $this->warn("     lifetime {$seconds}s, but {$asked}s was requested — Zoom is not honouring ttl");
    }

    protected function probeCreateAndDelete(ZoomClient $zoom, string $email, int &$failures): void
    {
        try {
            $meeting = $zoom->createMeeting($email, [
                'topic' => 'AATO POC preflight — delete me',
                'start_time' => now()->addDay()->utc()->format('Y-m-d\TH:i:s\Z'),
                'duration' => 15,
            ]);

            $this->line('  <fg=green>✓</>  meeting:write:admin — created meeting ' . $meeting['id']);
        } catch (\Throwable $e) {
            $this->error('  ✗  meeting:write:admin — ' . $e->getMessage());
            $failures++;

            return;
        }

        try {
            $zoom->deleteMeeting((string) $meeting['id']);
            $this->line('  <fg=green>✓</>  meeting:delete:meeting:admin — cleaned up');
        } catch (\Throwable $e) {
            /*
            | Not fatal until step 8, when re-allocation starts leaving orphans
            | behind — but the probe meeting is now sitting on the account and
            | somebody has to remove it by hand.
            */
            $this->warn('  !  meeting:delete:meeting:admin — ' . $e->getMessage());
            $this->warn("     Meeting {$meeting['id']} is still on {$email}; delete it in the Zoom web UI.");
            $this->warn('     Needed at step 8: re-allocation deletes the meeting it orphans.');
        }
    }
}
