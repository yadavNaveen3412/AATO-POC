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