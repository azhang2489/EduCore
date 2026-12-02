<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Faculty;
use App\Models\Program;
use App\Models\Section;
use App\Models\SectionSchedule;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ConcurrentEnrollmentTest extends TestCase
{
    use DatabaseTruncation;

    public function test_only_one_student_gets_the_last_seat(): void
    {
        $this->assertSame('educore_test', config('database.connections.mysql.database'));

        $faculty = Faculty::create(['code' => 'F', 'name' => 'Facultad']);
        $program = Program::create([
            'faculty_id' => $faculty->id, 'code' => 'P', 'name' => 'Carrera',
            'plan_year' => 2025, 'total_credits' => 0, 'is_active' => true,
        ]);
        $term = Term::create([
            'name' => '2027-I', 'starts_on' => now()->addDays(30), 'ends_on' => now()->addDays(150),
            'enrollment_opens_at' => now()->subDay(), 'enrollment_closes_at' => now()->addDays(10), 'is_current' => true,
        ]);
        $course = Course::create(['code' => 'C1', 'name' => 'Curso 1', 'credits' => 3]);
        $program->courses()->attach($course->id, ['semester' => 1, 'is_required' => true]);
        $section = Section::create(['course_id' => $course->id, 'term_id' => $term->id, 'code' => 'A', 'capacity' => 1, 'enrolled_count' => 0]);
        SectionSchedule::create(['section_id' => $section->id, 'day_of_week' => 1, 'starts_at' => '07:00', 'ends_at' => '09:00']);

        $studentIds = [];
        foreach (range(1, 8) as $n) {
            $user = User::create(['name' => "Est $n", 'email' => "e$n@test.local", 'password' => 'secret', 'role' => 'student']);
            $studentIds[] = Student::create([
                'user_id' => $user->id, 'program_id' => $program->id, 'student_code' => "C$n",
                'national_id' => "N$n", 'admission_year' => 2026, 'status' => 'active',
            ])->id;
        }

        $env = ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'educore_test'];
        $processes = [];
        foreach ($studentIds as $id) {
            $p = new Process([PHP_BINARY, base_path('tests/Support/enroll_worker.php'), (string) $id, (string) $section->id], base_path(), $env);
            $p->start();
            $processes[] = $p;
        }
        foreach ($processes as $p) {
            $p->wait();
        }
        $outputs = array_map(fn (Process $p) => trim($p->getOutput()), $processes);

        $this->assertSame(1, count(array_filter($outputs, fn ($o) => $o === 'OK')), 'Salidas: '.implode(' | ', $outputs));
        $this->assertSame(7, count(array_filter($outputs, fn ($o) => $o === 'REJECTED')), 'Salidas: '.implode(' | ', $outputs));
        $this->assertSame(1, $section->fresh()->enrolled_count);
        $this->assertSame(1, Enrollment::where('section_id', $section->id)->where('status', 'enrolled')->count());
    }
}
