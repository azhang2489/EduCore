@extends('layouts.student')

@section('title', 'Matrícula')

@section('content')
    <h1>Matrícula</h1>
    @if ($currentTerm)
        <p class="muted">Período actual: {{ $currentTerm->name }}</p>
    @else
        <p class="muted">No hay un período académico actual.</p>
    @endif

    @if (session('notice'))
        <div class="notice {{ session('notice.type') === 'error' ? 'notice-error' : 'notice-success' }}" role="status">
            {{ session('notice.message') }}
        </div>
    @endif

    @forelse ($sectionsBySemester as $semester => $sections)
        <section class="semester">
            <h2>Semestre {{ $semester }}</h2>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Asignatura</th>
                            <th>Sección</th>
                            <th>Docente</th>
                            <th>Horario</th>
                            <th>Cupos disponibles</th>
                            <th>Estado</th>
                            <th>Acción</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($sections as $section)
                            @php
                                $courseState = $enrollmentStatesByCourse->get($section->course_id);
                                $status = $courseState['status'] ?? 'disponible';
                                $enrollment = $courseState['enrollment'] ?? null;
                            @endphp
                            <tr>
                                <td><strong>{{ $section->course->code }}</strong><br>{{ $section->course->name }}</td>
                                <td>{{ $section->code }}</td>
                                <td>{{ $section->teacher?->user?->name ?? 'Sin docente asignado' }}</td>
                                <td>
                                    @forelse ($section->schedules as $schedule)
                                        <div>{{ ['—', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'][$schedule->day_of_week] ?? 'Día' }}
                                            {{ substr((string) $schedule->starts_at, 0, 5) }}–{{ substr((string) $schedule->ends_at, 0, 5) }}
                                            @if ($schedule->room)
                                                · {{ $schedule->room }}
                                            @endif
                                        </div>
                                    @empty
                                        <span class="muted">Sin horario asignado</span>
                                    @endforelse
                                </td>
                                <td>{{ max(0, $section->capacity - $section->enrolled_count) }}</td>
                                <td>
                                    <span class="status status-{{ $status === 'disponible' ? 'available' : ($status === 'matriculado' ? 'enrolled' : 'passed') }}">
                                        {{ ucfirst($status) }}
                                    </span>
                                    @if ($status === 'matriculado' && $enrollment && $enrollment->section_id !== $section->id)
                                        <div class="muted">En sección {{ $enrollment->section->code }}</div>
                                    @endif
                                </td>
                                <td>
                                    @if ($status === 'disponible')
                                        <form method="POST" action="{{ route('student.enrollment.store', $section) }}">
                                            @csrf
                                            <button class="button" type="submit" @disabled(! $section->hasAvailableSeats())>
                                                {{ $section->hasAvailableSeats() ? 'Matricularme' : 'Sin cupos' }}
                                            </button>
                                        </form>
                                    @elseif ($status === 'matriculado' && $enrollment && $enrollment->section_id === $section->id)
                                        <form method="POST" action="{{ route('student.enrollment.destroy', $enrollment) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button class="button button-danger" type="submit">Retirar matrícula</button>
                                        </form>
                                    @else
                                        <span class="muted">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @empty
        <p class="empty">No hay secciones disponibles para las asignaturas de tu plan en el período actual.</p>
    @endforelse
@endsection
