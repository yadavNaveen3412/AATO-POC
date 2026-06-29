<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\PermissionResolverService;
use Illuminate\Console\Command;

class TestPermissionResolver extends Command
{
    /**
     * The name and signature of the console command.
     *
     * Usage:
     * php artisan permissions:test 1
     */
    protected $signature = 'permissions:test {userId}';

    /**
     * The console command description.
     */
    protected $description = 'Test permission resolver for a user';

    /**
     * Execute the console command.
     */
    public function handle(
        PermissionResolverService $resolver
    ): void
    {
        $userId = $this->argument('userId');

        $user = User::findOrFail($userId);

        $permissions = $resolver->resolve($user);

        dump($permissions);
    }
}