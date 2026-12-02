<?php

namespace Tests\Feature;

use App\Exceptions\EnrollmentException;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Faculty;
use App\Models\Program;
use App\Models\Section;
use App\Models\SectionSchedule;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use App\Services\EnrollmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnrollmentServiceTest extends TestCase
{
    use RefreshDatabase;

    private Program $program;

    private Term $term;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $faculty = Faculty::firstOrCreate(['code' => 'F'], ['name' => 'Facultad']);
        $this->program = Program::firstOrCreate(['code' => 'P'], [
            'faculty_id' => $faculty->id, 'name' => 'Carrera',
            'plan_year' => 2025, 'total_credits' => 0, 'is_active' => true,
        ]);
        $this->term = Term::firstOrCreate(['name' => '2027-I'], [
            'starts_on' => now()->addDays(30), 'ends_on' => now()->addDays(150),
            'enrollment_opens_at' => now()->subDay(), 'enrollment_closes_at' => now()->addDays(10),
            'is_current' => true,
        ]);
    }

    public function test_enrolls_and_increments_enrolled_count(): void
    {
        $student = $this->student();
        $section = $this->section($this->course('C1'));

        $enrollment = $this->svc()->enroll($student, $section->id);

        $this->assertSame('enrolled', $enrollment->status);
        $this->assertSame(1, $section->fresh()->enrolled_count);
    }

    public function test_rejects_when_section_is_full(): void
    {
        $section = $this->section($this->course('C1'), capacity: 1);
        $this->svc()->enroll($this->student(), $section->id);

        $this->expectException(EnrollmentException::class);
        $this->expectExceptionMessage('llena');
        $this->svc()->enroll($this->student(), $section->id);
    }

    public function test_requires_prerequisite_to_be_passed(): void
    {
        $student = $this->student();
        $base = $this->course('BASE');
        $advanced = $this->course('ADV');
        $advanced->prerequisites()->attach($base->id);
        $section = $this->section($advanced);

        try {
            $this->svc()->enroll($student, $section->id);
            $this->fail('Debió rechazar por prerrequisito.');
        } catch (EnrollmentException $e) {
            $this->assertStringContainsString('prerrequisito', $e->getMessage());
        }

        $this->markPassed($student, $base);
        $this->svc()->enroll($student, $section->id);
        $this->assertSame(1, $section->fresh()->enrolled_count);
    }

    public function test_rejects_schedule_conflict(): void
    {
        $student = $this->student();
        $a = $this->section($this->course('C1'), [[1, '07:00', '09:00']]);
        $b = $this->section($this->course('C2'), [[1, '08:00', '10:00']]);
        $this->svc()->enroll($student, $a->id);

        $this->expectException(EnrollmentException::class);
        $this->expectExceptionMessage('Choque de horario');
        $this->svc()->enroll($student, $b->id);
    }

    public function test_allows_back_to_back_classes(): void
    {
        $student = $this->student();
        $a = $this->section($this->course('C1'), [[1, '07:00', '09:00']]);
        $b = $this->section($this->course('C2'), [[1, '09:00', '11:00']]);

        $this->svc()->enroll($student, $a->id);
        $this->svc()->enroll($student, $b->id);

        $this->assertSame(2, Enrollment::where('student_id', $student->id)->where('status', 'enrolled')->count());
    }

    public function test_rejects_when_credit_limit_is_exceeded(): void
    {
        $student = $this->student();
        $a = $this->section($this->course('C1', 12), [[1, '07:00', '09:00']]);
        $b = $this->section($this->course('C2', 11), [[2, '07:00', '09:00']]);
        $this->svc()->enroll($student, $a->id);

        $this->expectException(EnrollmentException::class);
        $this->expectExceptionMessage('créditos');
        $this->svc()->enroll($student, $b->id);
    }

    public function test_rejects_course_outside_the_study_plan(): void
    {
        $section = $this->section($this->course('OUT', 3, inPlan: false));

        $this->expectException(EnrollmentException::class);
        $this->expectExceptionMessage('plan de estudios');
        $this->svc()->enroll($this->student(), $section->id);
    }

    public function test_rejects_when_enrollment_is_closed(): void
    {
        $section = $this->section($this->course('C1'));
        $this->term->update(['enrollment_closes_at' => now()->subMinute()]);

        $this->expectException(EnrollmentException::class);
        $this->expectExceptionMessage('no está abierta');
        $this->svc()->enroll($this->student(), $section->id);
    }

    public function test_rejects_duplicate_enrollment_in_same_course(): void
    {
        $student = $this->student();
        $section = $this->section($this->course('C1'));
        $this->svc()->enroll($student, $section->id);

        $this->expectException(EnrollmentException::class);
        $this->expectExceptionMessage('Ya estás matriculado');
        $this->svc()->enroll($student, $section->id);
    }

    public function test_withdraw_frees_the_seat_and_allows_enrolling_again(): void
    {
        $student = $this->student();
        $section = $this->section($this->course('C1'), capacity: 1);
        $enrollment = $this->svc()->enroll($student, $section->id);

        $this->svc()->withdraw($student, $enrollment);
        $this->assertSame(0, $section->fresh()->enrolled_count);
        $this->assertSame('withdrawn', $enrollment->fresh()->status);

        $this->svc()->enroll($student, $section->id);
        $this->assertSame(1, $section->fresh()->enrolled_count);
    }

    public function test_cannot_withdraw_another_students_enrollment(): void
    {
        $section = $this->section($this->course('C1'));
        $enrollment = $this->svc()->enroll($this->student(), $section->id);

        $this->expectException(EnrollmentException::class);
        $this->svc()->withdraw($this->student(), $enrollment);
    }

    // ---- Ayudas ----

    private function svc(): EnrollmentService
    {
        return app(EnrollmentService::class);
    }

    private function student(): Student
    {
        $uniq = uniqid();
        $user = User::create(['name' => "Est $uniq", 'email' => "e_$uniq@test.local", 'password' => 'secret', 'role' => 'student']);

        return Student::create([
            'user_id' => $user->id, 'program_id' => $this->program->id, 'student_code' => "C_$uniq",
            'national_id' => "N_$uniq", 'admission_year' => 2026, 'status' => 'active',
        ]);
    }

    private function course(string $code, int $credits = 3, bool $inPlan = true): Course
    {
        $uniqueCode = $code.'_'.uniqid();
        $course = Course::create(['code' => $uniqueCode, 'name' => "Curso $code", 'credits' => $credits]);
        if ($inPlan) {
            $this->program->courses()->attach($course->id, ['semester' => 1, 'is_required' => true]);
        }

        return $course;
    }

    private function section(Course $course, array $slots = [[1, '07:00', '09:00']], int $capacity = 40): Section
    {
        $section = Section::create([
            'course_id' => $course->id, 'term_id' => $this->term->id,
            'code' => 'S_'.uniqid(), 'capacity' => $capacity, 'enrolled_count' => 0,
        ]);
        foreach ($slots as [$day, $from, $to]) {
            SectionSchedule::create(['section_id' => $section->id, 'day_of_week' => $day, 'starts_at' => $from, 'ends_at' => $to]);
        }

        return $section;
    }

    private function markPassed(Student $student, Course $course): void
    {
        $past = Term::firstOrCreate(['name' => '2026-II'], [
            'starts_on' => '2026-08-01', 'ends_on' => '2026-12-01',
            'enrollment_opens_at' => '2026-07-01', 'enrollment_closes_at' => '2026-08-10', 'is_current' => false,
        ]);
        $section = Section::create(['course_id' => $course->id, 'term_id' => $past->id, 'code' => 'H', 'capacity' => 99, 'enrolled_count' => 0]);
        Enrollment::create(['student_id' => $student->id, 'section_id' => $section->id, 'status' => 'passed', 'final_grade' => 80, 'enrolled_at' => now()]);
    }
}
