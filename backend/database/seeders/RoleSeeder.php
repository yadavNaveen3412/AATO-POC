<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $roles = [
            [
                'key' => 'admin',
                'display_name' => 'Admin'
            ],
            [
                'key' => 'instructor',
                'display_name' => 'Instructor'
            ],
            [
                'key' => 'examiner',
                'display_name' => 'Examiner'
            ],
            [
                'key' => 'accountant',
                'display_name' => 'Accountant'
            ],

            /*
            | The person the training is FOR.
            |
            | Carries no permissions on purpose. A learner's own classes are not
            | a privilege an administrator grants — they are what being on a
            | course means — so the learner portal is gated on holding this
            | role, not on a capability. See App\Http\Middleware\EnsureLearner.
            */
            [
                'key' => 'learner',
                'display_name' => 'Learner'
            ],
        ];

        /*
        | updateOrCreate, not create: seeders get re-run against databases that
        | already have rows, and `create` turns that into a duplicate-key crash
        | partway through DatabaseSeeder — leaving whatever ran before it
        | applied and everything after it not.
        */
        foreach ($roles as $role) {
            Role::updateOrCreate(['key' => $role['key']], $role);
        }
    }
}