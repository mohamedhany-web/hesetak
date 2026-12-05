<?php

namespace App\Services;

use App\Models\AdvancedCourse;
use App\Models\Question;
use App\Models\QuestionCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * أسئلة بنك الإدارة الظاهرة للطالب ضمن كورس (حسب سنة/مادة التصنيف + نشاط السؤال/التصنيف).
 */
final class StudentCourseQuestionBankService
{
    public static function categoriesForCourse(AdvancedCourse $course): Collection
    {
        $query = QuestionCategory::query()
            ->active()
            ->withCount(['questions as active_questions_count' => function (Builder $q) {
                self::applyStudentQuestionConstraints($q);
            }])
            ->orderBy('order')
            ->orderBy('name');

        self::applyCategoryCourseScope($query, $course);

        return $query->get()->filter(fn ($cat) => (int) ($cat->active_questions_count ?? 0) > 0)->values();
    }

    public static function questionsForCategory(AdvancedCourse $course, QuestionCategory $category): Collection
    {
        if (! self::categoryMatchesCourse($course, $category)) {
            return collect();
        }

        return self::studentQuestionsQuery($course)
            ->where('category_id', $category->id)
            ->orderBy('id')
            ->get();
    }

    public static function totalQuestionCount(AdvancedCourse $course): int
    {
        return (int) self::studentQuestionsQuery($course)->count();
    }

    public static function questionVisibleToStudent(AdvancedCourse $course, Question $question): bool
    {
        if (! $question->is_active || ! $question->category) {
            return false;
        }

        if (! $question->category->is_active) {
            return false;
        }

        if (! self::categoryMatchesCourse($course, $question->category)) {
            return false;
        }

        return self::studentQuestionsQuery($course)
            ->where('questions.id', $question->id)
            ->exists();
    }

    /**
     * @return array<string, mixed>
     */
    public static function questionPayloadForStudent(Question $question, bool $includeAnswer = false): array
    {
        $payload = [
            'id' => $question->id,
            'question' => $question->question,
            'type' => $question->type,
            'type_label' => $question->getTypeLabel(),
            'difficulty_level' => $question->difficulty_level,
            'difficulty_label' => $question->getDifficultyLabel(),
            'points' => $question->points,
            'time_limit' => $question->time_limit,
            'image_url' => $question->getImageUrl(),
            'audio_url' => $question->audio_url,
            'video_url' => $question->video_url,
        ];

        if (in_array($question->type, ['multiple_choice', 'true_false'], true)) {
            $payload['options'] = is_array($question->options) ? array_values($question->options) : [];
        }

        if ($includeAnswer) {
            $payload['explanation'] = $question->explanation;
            $payload['is_correct'] = null;
        }

        return $payload;
    }

    private static function studentQuestionsQuery(AdvancedCourse $course): Builder
    {
        $query = Question::query()->active();

        self::applyStudentQuestionConstraints($query);

        $query->whereHas('category', function (Builder $q) use ($course) {
            $q->active();
            self::applyCategoryCourseScope($q, $course);
        });

        return $query;
    }

    private static function applyStudentQuestionConstraints(Builder $query): void
    {
        $query->where(function (Builder $inner) {
            $inner->whereNull('question_bank_id')
                ->orWhereHas('questionBank', function (Builder $bank) {
                    $bank->where('is_active', true)
                        ->whereNull('instructor_id');
                });
        });
    }

    private static function applyCategoryCourseScope(Builder $query, AdvancedCourse $course): void
    {
        $yearId = (int) ($course->academic_year_id ?? 0);
        $subjectId = (int) ($course->academic_subject_id ?? 0);

        if ($yearId > 0) {
            $query->where('academic_year_id', $yearId);
        }
        if ($subjectId > 0) {
            $query->where('academic_subject_id', $subjectId);
        }
    }

    private static function categoryMatchesCourse(AdvancedCourse $course, QuestionCategory $category): bool
    {
        $yearId = (int) ($course->academic_year_id ?? 0);
        $subjectId = (int) ($course->academic_subject_id ?? 0);

        if ($yearId > 0 && (int) $category->academic_year_id !== $yearId) {
            return false;
        }
        if ($subjectId > 0 && (int) $category->academic_subject_id !== $subjectId) {
            return false;
        }

        return true;
    }
}