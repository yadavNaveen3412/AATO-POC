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
        ];

        foreach ($roles as $role) {
            Role::create($role);
        }
    }
}