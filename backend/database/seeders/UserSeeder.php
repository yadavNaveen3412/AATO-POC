<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $admin = User::create([
            'name' => 'Admin User',
            'email' => 'admin@test.com',
            'password' => Hash::make('123456789'),
        ]);

        // Assign Instructor role
        $adminRole = Role::where('key', 'admin')->first();

        $admin->roles()->attach($adminRole->id);

        /*
        | Two more, because content approval needs two people.
        |
        | The instructor uploads and the examiner approves — a version cannot be
        | approved by whoever uploaded it, so a single account (admin included)
        | cannot walk the flow on its own.
        */

        $instructor = User::create([
            'name' => 'Instructor User',
            'email' => 'instructor@test.com',
            'password' => Hash::make('123456789'),
        ]);

        $instructor->roles()->attach(Role::where('key', 'instructor')->first()->id);

        $examiner = User::create([
            'name' => 'Examiner User',
            'email' => 'examiner@test.com',
            'password' => Hash::make('123456789'),
        ]);

        $examiner->roles()->attach(Role::where('key', 'examiner')->first()->id);
    }
}