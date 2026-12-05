<?php

namespace Tests\Unit;

use App\Models\Exam;
use Tests\TestCase;

class ExamStudentAvailabilityTest extends TestCase
{
    public function test_active_course_linked_exam_is_available_when_unpublished_flag_false(): void
    {
        $exam = new Exam([
            'advanced_course_id' => 7,
            'is_active' => true,
            'is_published' => false,
        ]);

        $this->assertTrue($exam->isAvailable());
    }

    public function test_standalone_unpublished_exam_is_not_available(): void
    {
        $exam = new Exam([
            'advanced_course_id' => null,
            'is_active' => true,
            'is_published' => false,
        ]);

        $this->assertFalse($exam->isAvailable());
    }
}