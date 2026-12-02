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
use App\Services\EnrollmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class RolesAndRoutesTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, ?string $email = null): User
    {
        return User::create(['name' => ucfirst($role), 'email' => $email ?? "$role@test.local", 'password' => 'secret', 'role' => $role]);
    }

    /** Crea carrera, período actual, una asignatura del plan con su sección y un estudiante. */
    /** Crea carrera, período actual, una asignatura del plan con su sección y un estudiante. */
    private function scenario(string $email = 'student@test.local'): array
    {
        $faculty = Faculty::firstOrCreate(['code' => 'F'], ['name' => 'Facultad']);
        $program = Program::firstOrCreate(['code' => 'P'], [
            'faculty_id' => $faculty->id, 'name' => 'Carrera', 'plan_year' => 2025, 'total_credits' => 0, 'is_active' => true,
        ]);
        $term = Term::where('is_current', true)->first() ?? Term::create([
            'name' => '2027-I', 'starts_on' => now()->addDays(30), 'ends_on' => now()->addDays(150),
            'enrollment_opens_at' => now()->subDay(), 'enrollment_closes_at' => now()->addDays(10), 'is_current' => true,
        ]);

        $uniq = uniqid();
        $course = Course::create(['code' => 'C_'.$uniq, 'name' => 'Curso Uno', 'credits' => 3]);
        $program->courses()->attach($course->id, ['semester' => 1, 'is_required' => true]);

        $section = Section::create([
            'course_id' => $course->id,
            'term_id' => $term->id,
            'code' => 'A',
            'capacity' => 40,
            'enrolled_count' => 0,
        ]);
        SectionSchedule::create([
            'section_id' => $section->id,
            'day_of_week' => 1,
            'starts_at' => '07:00',
            'ends_at' => '09:00',
        ]);

        $user = $this->user('student', $email);
        $student = Student::create([
            'user_id' => $user->id, 'program_id' => $program->id, 'student_code' => 'S'.$user->id,
            'national_id' => 'N'.$user->id, 'admission_year' => 2026, 'status' => 'active',
        ]);

        return [$user, $student, $section];
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_login_with_valid_and_invalid_credentials(): void
    {
        $this->user('admin');

        $this->post('/login', ['email' => 'admin@test.local', 'password' => 'mala'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/login', ['email' => 'admin@test.local', 'password' => 'secret'])->assertRedirect('/dashboard');
        $this->assertAuthenticated();
    }

    public function test_role_access_matrix(): void
    {
        $matrix = [
            // rol => [/admin, /admin/gestion]
            'admin' => [200, 200],
            'secretary' => [200, 403],
            'teacher' => [403, 403],
            'student' => [403, 403],
        ];
        foreach ($matrix as $role => [$view, $manage]) {
            $this->actingAs($this->user($role));
            $this->get('/admin')->assertStatus($view);
            $this->get('/admin/gestion')->assertStatus($manage);
        }
    }

    public function test_gates_make_secretary_read_only(): void
    {
        $secretary = $this->user('secretary');
        $admin = $this->user('admin');

        $this->assertTrue(Gate::forUser($secretary)->allows('view-academic'));
        $this->assertFalse(Gate::forUser($secretary)->allows('manage-academic'));
        $this->assertTrue(Gate::forUser($admin)->allows('manage-academic'));
    }

    public function test_student_sees_enrollment_page_and_can_enroll(): void
    {
        [$user, $student, $section] = $this->scenario();

        $this->actingAs($user)->get('/estudiante/matricula')->assertOk()->assertSee('Curso Uno');
        $this->actingAs($user)->post("/estudiante/matricula/{$section->id}")->assertSessionHas('notice.type', 'success');
        $this->assertDatabaseHas('enrollments', ['student_id' => $student->id, 'section_id' => $section->id, 'status' => 'enrolled']);
        $this->actingAs($user)->get('/estudiante/horario')->assertOk();
    }

    public function test_student_cannot_withdraw_someone_elses_enrollment(): void
    {
        [$owner, $ownerStudent, $section] = $this->scenario('owner@test.local');
        [$intruder] = $this->scenario('intruder@test.local');
        $enrollment = app(EnrollmentService::class)->enroll($ownerStudent, $section->id);

        $this->actingAs($intruder)->delete("/estudiante/matricula/{$enrollment->id}")->assertSessionHas('notice.type', 'error');
        $this->assertSame('enrolled', Enrollment::find($enrollment->id)->status);
    }

    public function test_teacher_cannot_use_student_routes(): void
    {
        $this->actingAs($this->user('teacher'))->get('/estudiante/matricula')->assertForbidden();
    }
}
