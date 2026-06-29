<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use Illuminate\Http\Request;

class ExamController extends Controller
{
    /**
     * GET /api/exams
     */
    public function index()
    {
        return response()->json(
            Exam::orderBy('exam_date')->get()
        );
    }

    /**
     * GET /api/exams/{exam}
     */
    public function show(Exam $exam)
    {
        return response()->json($exam);
    }

    /**
     * POST /api/exams
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', 'max:100'],
            'exam_date' => ['required', 'date'],
        ]);

        $exam = Exam::create($validated);

        return response()->json($exam, 201);
    }

    /**
     * PUT /api/exams/{exam}
     */
    public function update(Request $request, Exam $exam)
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'type' => ['sometimes', 'string', 'max:100'],
            'exam_date' => ['sometimes', 'date'],
        ]);

        $exam->update($validated);

        return response()->json($exam);
    }

    /**
     * DELETE /api/exams/{exam}
     */
    public function destroy(Exam $exam)
    {
        $exam->delete();

        return response()->json([
            'message' => 'Exam deleted successfully',
        ]);
    }
}