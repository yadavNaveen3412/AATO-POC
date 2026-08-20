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

            // Content Module — Articulate cmi5 packages.
            //
            // upload and approve are separate because they are separate
            // authorities. Uploading a version changes nothing a learner sees;
            // approving one is what puts content in front of a student.
            [
                'component' => 'content',
                'capability' => 'view',
            ],
            [
                'component' => 'content',
                'capability' => 'upload',
            ],
            [
                'component' => 'content',
                'capability' => 'approve',
            ],
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate($permission);
        }
    }
}