<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * The demo cast.
 *
 * ⚠️ IDEMPOTENT ON PURPOSE — firstOrCreate and syncWithoutDetaching rather than
 * create and attach. Seeders get re-run against databases that already have
 * rows, and the create/attach pair turns that into a duplicate-key crash
 * partway through DatabaseSeeder, leaving the run half-applied.
 */
class UserSeeder extends Seeder
{
    public function run(): void
    {
        $this->make('Admin User', 'admin@test.com', 'admin');

        /*
        | Two more, because content approval needs two people.
        |
        | The instructor uploads and the examiner approves — a version cannot be
        | approved by whoever uploaded it, so a single account (admin included)
        | cannot walk the flow on its own.
        */
        $this->make('Instructor User', 'instructor@test.com', 'instructor');
        $this->make('Examiner User', 'examiner@test.com', 'examiner');

        /*
        | The learner, who sees a different application entirely.
        |
        | Signing in as this account lands in the learner portal — a list of
        | classes and a Join button, with no sidebar and no route into the staff
        | shell. That separation is the point: the staff screens are not hidden
        | from them by permission checks, they are simply not part of the
        | application this person is using.
        */
        $this->make('Learner User', 'learner@test.com', 'learner');
    }

    /** A user with one role, created if absent and left alone if present. */
    protected function make(string $name, string $email, string $roleKey): void
    {
        $user = User::firstOrCreate(
            ['email' => $email],
            ['name' => $name, 'password' => Hash::make('123456789')],
        );

        $role = Role::where('key', $roleKey)->first();

        if ($role) {
            $user->roles()->syncWithoutDetaching([$role->id]);
        }
    }
}
