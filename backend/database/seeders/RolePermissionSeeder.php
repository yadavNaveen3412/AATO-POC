<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $admin = Role::where('key', 'admin')->first();
        $instructor = Role::where('key', 'instructor')->first();
        $examiner = Role::where('key', 'examiner')->first();
        $accountant = Role::where('key', 'accountant')->first();

        /*
        |--------------------------------------------------------------------------
        | ADMIN
        |--------------------------------------------------------------------------
        */

        $allPermissions = Permission::all();

        foreach ($allPermissions as $permission) {
            $admin->permissions()->attach(
                $permission->id,
                ['scope' => 'all']
            );
        }

        /*
        |--------------------------------------------------------------------------
        | INSTRUCTOR
        |--------------------------------------------------------------------------
        */

        $instructorPermissions = [
            ['courses', 'view', 'own'],
            ['courses', 'create', 'own'],
            ['courses', 'edit', 'own'],
            ['exams', 'view', 'own'],

            // Authors upload their own published packages. Notably absent:
            // content,approve — an instructor cannot put their own material in
            // front of a student.
            ['content', 'view', 'own'],
            ['content', 'upload', 'own'],
        ];

        foreach ($instructorPermissions as [$component, $capability, $scope]) {

            $permission = Permission::where([
                'component' => $component,
                'capability' => $capability,
            ])->first();

            $instructor->permissions()->attach(
                $permission->id,
                ['scope' => $scope]
            );
        }

        /*
        |--------------------------------------------------------------------------
        | EXAMINER
        |--------------------------------------------------------------------------
        */

        $examinerPermissions = [
            ['exams', 'view', 'all'],
            ['exams', 'create', 'own'],
            ['exams', 'edit', 'own'],
            ['certificates', 'sign', 'all'],

            // Reviews and approves content someone else authored. The POC has
            // no dedicated quality role yet; when one exists this moves there.
            //
            // courses,view comes with it: content is listed per course, so
            // without it the reviewer cannot reach the thing they approve.
            ['courses', 'view', 'all'],
            ['content', 'view', 'all'],
            ['content', 'approve', 'all'],
        ];

        foreach ($examinerPermissions as [$component, $capability, $scope]) {

            $permission = Permission::where([
                'component' => $component,
                'capability' => $capability,
            ])->first();

            $examiner->permissions()->attach(
                $permission->id,
                ['scope' => $scope]
            );
        }

        /*
        |--------------------------------------------------------------------------
        | ACCOUNTANT
        |--------------------------------------------------------------------------
        */

        $accountantPermissions = [
            ['finance', 'view', 'all'],
            ['finance', 'export', 'all'],
        ];

        foreach ($accountantPermissions as [$component, $capability, $scope]) {

            $permission = Permission::where([
                'component' => $component,
                'capability' => $capability,
            ])->first();

            $accountant->permissions()->attach(
                $permission->id,
                ['scope' => $scope]
            );
        }
    }
}