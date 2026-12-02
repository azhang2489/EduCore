<?php

namespace App\Http\Controllers\Student;

use App\Exceptions\EnrollmentException;
use App\Http\Controllers\Controller;
use App\Models\Enrollment;
use App\Models\Section;
use App\Models\SectionSchedule;
use App\Models\Term;
use App\Services\EnrollmentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class EnrollmentController extends Controller
{
    public function index(Request $request): View
    {
        $student = $request->user()->student()->firstOrFail();
        $currentTerm = Term::query()
            ->where('is_current', true)
            ->orderByDesc('starts_on')
            ->first();

        $sections = $currentTerm === null
            ? collect()
            : Section::query()
                ->where('term_id', $currentTerm->id)
                ->whereHas('course.programs', fn (Builder $query) => $query->where('programs.id', $student->program_id))
                ->with([
                    'course.programs' => fn (Relation $query) => $query->where('programs.id', $student->program_id),
                    'teacher.user',
                    'schedules' => fn (Relation $query) => $query->orderBy('day_of_week')->orderBy('starts_at'),
                ])
                ->orderBy('course_id')
                ->orderBy('code')
                ->get();

        $sectionsBySemester = $sections
            ->sortBy(fn (Section $section): int => (int) $section->course->programs->first()->pivot->semester)
            ->groupBy(fn (Section $section): int => (int) $section->course->programs->first()->pivot->semester);

        $enrollmentStatesByCourse = Enrollment::query()
            ->where('student_id', $student->id)
            ->where(function (Builder $query): void {
                $query->where('status', 'passed')
                    ->orWhere(function (Builder $query): void {
                        $query->where('status', 'enrolled')
                            ->whereHas('section', fn (Builder $sectionQuery) => $sectionQuery->whereHas(
                                'term',
                                fn (Builder $termQuery) => $termQuery->where('is_current', true),
                            ));
                    });
            })
            ->with('section:id,course_id,term_id,code')
            ->get()
            ->groupBy(fn (Enrollment $enrollment): int => (int) $enrollment->section->course_id)
            ->map(fn (Collection $enrollments): array => [
                'status' => $enrollments->contains(fn (Enrollment $enrollment): bool => $enrollment->status === 'passed')
                    ? 'aprobado'
                    : 'matriculado',
                'enrollment' => $enrollments->first(fn (Enrollment $enrollment): bool => $enrollment->status === 'enrolled'),
            ]);

        return view('student.enrollment.index', compact(
            'currentTerm',
            'enrollmentStatesByCourse',
            'sectionsBySemester',
        ));
    }

    public function store(Request $request, Section $section, EnrollmentService $enrollmentService): RedirectResponse
    {
        $student = $request->user()->student()->firstOrFail();

        try {
            $enrollmentService->enroll($student, $section->id);
        } catch (EnrollmentException $exception) {
            return back()->with('notice', [
                'type' => 'error',
                'message' => $exception->getMessage(),
            ]);
        }

        return back()->with('notice', [
            'type' => 'success',
            'message' => 'La matrícula se realizó correctamente.',
        ]);
    }

    public function destroy(
        Request $request,
        Enrollment $enrollment,
        EnrollmentService $enrollmentService,
    ): RedirectResponse {
        $student = $request->user()->student()->firstOrFail();

        try {
            $enrollmentService->withdraw($student, $enrollment);
        } catch (EnrollmentException $exception) {
            return back()->with('notice', [
                'type' => 'error',
                'message' => $exception->getMessage(),
            ]);
        }

        return back()->with('notice', [
            'type' => 'success',
            'message' => 'La matrícula se retiró correctamente.',
        ]);
    }

    public function schedule(Request $request): View
    {
        $student = $request->user()->student()->firstOrFail();
        $schedulesByDay = SectionSchedule::query()
            ->whereHas('section.enrollments', fn (Builder $query) => $query
                ->where('student_id', $student->id)
                ->where('status', 'enrolled'))
            ->with([
                'section.course',
                'section.term',
                'section.teacher.user',
            ])
            ->orderBy('day_of_week')
            ->orderBy('starts_at')
            ->get()
            ->groupBy('day_of_week');

        $days = [
            1 => 'Lunes',
            2 => 'Martes',
            3 => 'Miércoles',
            4 => 'Jueves',
            5 => 'Viernes',
            6 => 'Sábado',
            7 => 'Domingo',
        ];

        return view('student.schedule', compact('days', 'schedulesByDay'));
    }
}
