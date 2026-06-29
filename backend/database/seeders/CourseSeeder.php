<?php

namespace Database\Seeders;

use App\Models\Course;
use Illuminate\Database\Seeder;

class CourseSeeder extends Seeder
{
    public function run(): void
    {
        Course::create([
            'title' => 'B737 Type Rating',
            'description' => 'Boeing 737 type rating training program',
        ]);

        Course::create([
            'title' => 'Part 66 Category B1',
            'description' => 'Aircraft maintenance engineer training',
        ]);
    }
}