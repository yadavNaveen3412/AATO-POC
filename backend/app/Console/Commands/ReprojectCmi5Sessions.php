<?php

namespace App\Console\Commands;

use App\Models\ContentPackageSession;
use App\Services\Cmi5\StatementService;
use Illuminate\Console\Command;

/**
 * Rebuild attempt records from the statements that produced them.
 *
 * This is the reason the raw journal is kept verbatim and append-only. A fault
 * in how statements were interpreted is a fault in a derived table, and a
 * derived table can be thrown away and rebuilt. Without the journal the only
 * remedy for a projection bug would be to ask every learner to sit the course
 * again, which is not a remedy at all.
 */
class ReprojectCmi5Sessions extends Command
{
    protected $signature = 'cmi5:reproject
                            {--session= : One attempt, by id}
                            {--package= : Every attempt at one package version}
                            {--all : Every attempt on record}';

    protected $description = 'Rebuild cmi5 attempt records by replaying their stored xAPI statements';

    public function handle(StatementService $statements): int
    {
        $sessionId = $this->option('session');
        $packageId = $this->option('package');

        if (! $sessionId && ! $packageId && ! $this->option('all')) {
            $this->error('Choose what to rebuild: --session=, --package= or --all.');

            return self::INVALID;
        }

        $sessions = ContentPackageSession::query()
            ->when($sessionId, fn ($query) => $query->whereKey($sessionId))
            ->when($packageId, fn ($query) => $query->where('content_package_id', $packageId))
            ->orderBy('launched_at')
            ->get();

        if ($sessions->isEmpty()) {
            $this->warn('No attempts matched.');

            return self::SUCCESS;
        }

        $rows = [];

        foreach ($sessions as $session) {
            $before = [
                'completion' => $session->completion,
                'success' => $session->success,
                'score' => $session->score_scaled,
                'duration' => (int) $session->duration_seconds,
            ];

            $session = $statements->reproject($session);

            $rows[] = [
                substr($session->id, 0, 8),
                $this->change($before['completion'], $session->completion),
                $this->change($before['success'], $session->success),
                $this->change($this->percent($before['score']), $this->percent($session->score_scaled)),
                $this->change($before['duration'].'s', $session->duration_seconds.'s'),
                $session->statements()->count(),
            ];
        }

        $this->table(
            ['attempt', 'completion', 'result', 'score', 'duration', 'statements'],
            $rows
        );

        $this->info($sessions->count().' attempt(s) rebuilt from the statement journal.');

        return self::SUCCESS;
    }

    private function change(mixed $before, mixed $after): string
    {
        return (string) $before === (string) $after
            ? (string) $after
            : "{$before} → {$after}";
    }

    private function percent(?float $scaled): string
    {
        return $scaled === null ? '—' : round($scaled * 100).'%';
    }
}
