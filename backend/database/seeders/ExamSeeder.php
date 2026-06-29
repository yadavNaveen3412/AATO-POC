<?php

namespace Database\Seeders;

use App\Models\Exam;
use Illuminate\Database\Seeder;

class ExamSeeder extends Seeder
{
    public function run(): void
    {
        Exam::create([
            'name' => 'B737 Type Rating Assessment',
            'type' => 'Practical',
            'exam_date' => '2026-07-15',
        ]);

        Exam::create([
            'name' => 'Part 66 Module 11',
            'type' => 'Written',
            'exam_date' => '2026-08-05',
        ]);
    }
}