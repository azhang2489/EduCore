<?php

namespace App\Services;

use App\Exceptions\EnrollmentException;
use App\Models\Enrollment;
use App\Models\Section;
use App\Models\Student;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Collection;

class EnrollmentService
{
    public const MAX_CREDITS = 22;

    public function enroll(Student $student, int $sectionId): Enrollment
    {
        return DB::transaction(function () use ($student, $sectionId) {
            // Orden de bloqueo fijo (estudiante y luego sección) para evitar interbloqueos
            // y que el mismo estudiante no se matricule dos veces en paralelo.
            Student::whereKey($student->id)->lockForUpdate()->firstOrFail();
            $section = Section::whereKey($sectionId)->lockForUpdate()->firstOrFail();
            $section->load(['course', 'term', 'schedules']);

            $this->assertStudentActive($student);
            $this->assertEnrollmentOpen($section);
            $this->assertCourseInPlan($student, $section);
            $existing = $this->assertNotAlreadyTaken($student, $section);
            $this->assertPrerequisites($student, $section);

            $current = $this->currentSections($student, $section->term_id);
            $this->assertCredits($current, $section);
            $this->assertNoScheduleConflict($current, $section);

            // Con el bloqueo ya tomado, enrolled_count es el valor real.
            if ($section->enrolled_count >= $section->capacity) {
                throw new EnrollmentException('La sección está llena: no quedan cupos.');
            }

            if ($existing) { // matrícula retirada previamente en esta misma sección
                $existing->update(['status' => 'enrolled', 'enrolled_at' => now()]);
                $enrollment = $existing;
            } else {
                $enrollment = Enrollment::create([
                    'student_id' => $student->id,
                    'section_id' => $section->id,
                    'status' => 'enrolled',
                    'enrolled_at' => now(),
                ]);
            }

            $section->increment('enrolled_count');

            return $enrollment;
        });
    }

    public function withdraw(Student $student, Enrollment $enrollment): Enrollment
    {
        return DB::transaction(function () use ($student, $enrollment) {
            $section = Section::whereKey($enrollment->section_id)->lockForUpdate()->firstOrFail();
            $enrollment = Enrollment::whereKey($enrollment->id)->lockForUpdate()->firstOrFail();

            if ($enrollment->student_id !== $student->id) {
                throw new EnrollmentException('Esta matrícula no pertenece al estudiante.');
            }
            if ($enrollment->status !== 'enrolled') {
                throw new EnrollmentException('Solo se puede retirar una matrícula vigente.');
            }
            $this->assertEnrollmentOpen($section->load('term'));

            $enrollment->update(['status' => 'withdrawn']);
            if ($section->enrolled_count > 0) {
                $section->decrement('enrolled_count');
            }

            return $enrollment;
        });
    }

    private function assertStudentActive(Student $student): void
    {
        if ($student->status !== 'active') {
            throw new EnrollmentException('El estudiante no está activo.');
        }
    }

    private function assertEnrollmentOpen(Section $section): void
    {
        $term = $section->term;
        if (! $term->is_current || ! $term->isEnrollmentOpen()) {
            throw new EnrollmentException("La matrícula del período {$term->name} no está abierta.");
        }
    }

    private function assertCourseInPlan(Student $student, Section $section): void
    {
        $inPlan = $student->program->courses()->where('courses.id', $section->course_id)->exists();
        if (! $inPlan) {
            throw new EnrollmentException("{$section->course->name} no forma parte del plan de estudios de la carrera.");
        }
    }

    /** Devuelve una matrícula retirada de la misma sección (para reactivarla), si existe. */
    private function assertNotAlreadyTaken(Student $student, Section $section): ?Enrollment
    {
        $sameCourse = Enrollment::query()
            ->join('sections', 'sections.id', '=', 'enrollments.section_id')
            ->where('enrollments.student_id', $student->id)
            ->where('sections.course_id', $section->course_id);

        if ((clone $sameCourse)->where('enrollments.status', 'passed')->exists()) {
            throw new EnrollmentException('La asignatura ya fue aprobada.');
        }
        if ((clone $sameCourse)->where('enrollments.status', 'enrolled')->where('sections.term_id', $section->term_id)->exists()) {
            throw new EnrollmentException('Ya estás matriculado en esta asignatura en este período.');
        }

        return Enrollment::where('student_id', $student->id)
            ->where('section_id', $section->id)
            ->where('status', 'withdrawn')
            ->first();
    }

    private function assertPrerequisites(Student $student, Section $section): void
    {
        $required = $section->course->prerequisites()->get(['courses.id', 'courses.code', 'courses.name']);
        if ($required->isEmpty()) {
            return;
        }

        $passed = Enrollment::query()
            ->join('sections', 'sections.id', '=', 'enrollments.section_id')
            ->where('enrollments.student_id', $student->id)
            ->where('enrollments.status', 'passed')
            ->pluck('sections.course_id')
            ->all();

        $missing = $required->reject(fn ($c) => in_array($c->id, $passed, true));
        if ($missing->isNotEmpty()) {
            $list = $missing->map(fn ($c) => "{$c->code} {$c->name}")->implode(', ');
            throw new EnrollmentException("Falta aprobar el prerrequisito: {$list}.");
        }
    }

    /** Secciones en las que el estudiante está matriculado en el período. */
    /** @return Collection<int, Section> */
    private function currentSections(Student $student, int $termId): Collection
    {
        return Section::query()
            ->whereIn('id', Enrollment::where('student_id', $student->id)->where('status', 'enrolled')->select('section_id'))
            ->where('term_id', $termId)
            ->with(['course', 'schedules'])
            ->get();
    }

    private function assertCredits(Collection $current, Section $section): void
    {
        $total = $current->sum(fn ($s) => $s->course->credits) + $section->course->credits;
        if ($total > self::MAX_CREDITS) {
            throw new EnrollmentException('Superas el máximo de ' . self::MAX_CREDITS . " créditos por período (quedarías con {$total}).");
        }
    }

    private function assertNoScheduleConflict(Collection $current, Section $section): void
    {
        foreach ($current as $other) {
            foreach ($other->schedules as $a) {
                foreach ($section->schedules as $b) {
                    if ((int) $a->day_of_week === (int) $b->day_of_week
                        && $a->starts_at < $b->ends_at && $b->starts_at < $a->ends_at) {
                        throw new EnrollmentException("Choque de horario con {$other->course->name} (sección {$other->code}).");
                    }
                }
            }
        }
    }
}