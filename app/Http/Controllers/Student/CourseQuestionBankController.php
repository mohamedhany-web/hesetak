<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\AdvancedCourse;
use App\Models\Question;
use App\Models\QuestionCategory;
use App\Services\StudentCourseAccessService;
use App\Services\StudentCourseQuestionBankService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CourseQuestionBankController extends Controller
{
    public function index(AdvancedCourse $course)
    {
        $user = Auth::user();
        if (! StudentCourseAccessService::canAccessCourse($user, $course->id)) {
            abort(403);
        }

        $course->load(['academicSubject', 'academicYear']);
        $categories = StudentCourseQuestionBankService::categoriesForCourse($course);
        $totalQuestions = StudentCourseQuestionBankService::totalQuestionCount($course);

        return view('student.my-courses.question-bank', compact('course', 'categories', 'totalQuestions'));
    }

    public function category(AdvancedCourse $course, QuestionCategory $category)
    {
        $user = Auth::user();
        if (! StudentCourseAccessService::canAccessCourse($user, $course->id)) {
            abort(403);
        }

        $questions = StudentCourseQuestionBankService::questionsForCategory($course, $category);
        if ($questions->isEmpty()) {
            abort(404);
        }

        $questions = $questions
            ->map(fn (Question $q) => StudentCourseQuestionBankService::questionPayloadForStudent($q, false));

        return view('student.my-courses.question-bank-category', compact('course', 'category', 'questions'));
    }

    public function checkAnswer(Request $request, AdvancedCourse $course, Question $question)
    {
        $user = Auth::user();
        if (! StudentCourseAccessService::canAccessCourse($user, $course->id)) {
            abort(403);
        }

        $question->load('category');
        if (! StudentCourseQuestionBankService::questionVisibleToStudent($course, $question)) {
            abort(404);
        }

        $validated = $request->validate([
            'answer' => 'nullable',
        ]);

        $isCorrect = $question->isCorrectAnswer($validated['answer'] ?? null);

        return response()->json([
            'correct' => $isCorrect === true,
            'needs_review' => $isCorrect === null,
            'explanation' => $question->explanation,
        ]);
    }
}