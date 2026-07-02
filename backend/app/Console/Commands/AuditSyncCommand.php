<?php

namespace App\Console\Commands;

use App\Services\Audit\ColumnReader;
use App\Services\Audit\TriggerGenerator;
use Illuminate\Console\Command;
use App\Services\Audit\AuditSyncService;

class AuditSyncCommand extends Command
{
    protected $signature = 'audit:sync';

    protected $description = 'Synchronize audit system';

    public function handle(AuditSyncService $auditSyncService): int
    {
        $this->info("Synchronizing Audit System...");
        $auditSyncService->sync();

        $this->newLine();
        $this->info('Audit control synchronized successfully.');

        // $reader = new ColumnReader();

        // $triggerGenerator = new TriggerGenerator();

        // echo $triggerGenerator->createInsertTrigger(
        //     'courses',
        //     $reader->getColumns('courses'),
        //     $reader->getIdentityColumns('courses')
        // );

        return self::SUCCESS;
    }
}