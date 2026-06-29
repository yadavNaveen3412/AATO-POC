<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $permissions = [

            // Courses Module
            [
                'component' => 'courses',
                'capability' => 'view',
            ],
            [
                'component' => 'courses',
                'capability' => 'create',
            ],
            [
                'component' => 'courses',
                'capability' => 'edit',
            ],
            [
                'component' => 'courses',
                'capability' => 'delete',
            ],

            // Exams Module
            [
                'component' => 'exams',
                'capability' => 'view',
            ],
            [
                'component' => 'exams',
                'capability' => 'create',
            ],
            [
                'component' => 'exams',
                'capability' => 'edit',
            ],
            [
                'component' => 'exams',
                'capability' => 'delete',
            ],

            // Finance Module
            [
                'component' => 'finance',
                'capability' => 'view',
            ],
            [
                'component' => 'finance',
                'capability' => 'export',
            ],

            // Certificates Module
            [
                'component' => 'certificates',
                'capability' => 'view',
            ],
            [
                'component' => 'certificates',
                'capability' => 'sign',
            ],
        ];

        foreach ($permissions as $permission) {
            Permission::create($permission);
        }
    }
}