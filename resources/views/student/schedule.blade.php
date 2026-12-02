@extends('layouts.student')

@section('title', 'Mi horario')

@section('content')
    <h1>Mi horario</h1>
    <p class="muted">Horario semanal de tus secciones matriculadas.</p>

    @php
        $hasSchedules = $schedulesByDay->isNotEmpty();
    @endphp

    @if ($hasSchedules)
        @foreach ($days as $dayNumber => $dayName)
            @if ($schedulesByDay->has($dayNumber))
                <section class="day-card">
                    <h2>{{ $dayName }}</h2>
                    @foreach ($schedulesByDay->get($dayNumber) as $schedule)
                        <article class="schedule-item">
                            <p><strong>{{ substr((string) $schedule->starts_at, 0, 5) }}–{{ substr((string) $schedule->ends_at, 0, 5) }}</strong>
                                · {{ $schedule->section->course->code }} — {{ $schedule->section->course->name }}
                                (sección {{ $schedule->section->code }})</p>
                            <p class="muted">
                                {{ $schedule->section->term->name }}
                                · {{ $schedule->section->teacher?->user?->name ?? 'Sin docente asignado' }}
                                @if ($schedule->room)
                                    · {{ $schedule->room }}
                                @elseif ($schedule->section->classroom)
                                    · {{ $schedule->section->classroom }}
                                @endif
                            </p>
                        </article>
                    @endforeach
                </section>
            @endif
        @endforeach
    @else
        <p class="empty">Aún no tienes horarios de secciones matriculadas.</p>
    @endif
@endsection
