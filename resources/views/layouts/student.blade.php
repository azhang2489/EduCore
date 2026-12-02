<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'EduCore') · EduCore</title>
    <style>
        :root { color-scheme: light; font-family: system-ui, sans-serif; color: #172033; background: #f3f5f9; }
        * { box-sizing: border-box; }
        body { margin: 0; }
        a { color: #1d4ed8; }
        .topbar { background: #17345c; color: #fff; padding: 1rem max(1.25rem, calc((100% - 1100px) / 2)); }
        .topbar-inner, .identity, .nav, .actions { display: flex; align-items: center; gap: 1rem; }
        .topbar-inner { justify-content: space-between; flex-wrap: wrap; }
        .brand { color: #fff; font-size: 1.15rem; font-weight: 700; text-decoration: none; }
        .identity { font-size: .9rem; }
        .identity p { margin: 0; }
        .role { color: #dbeafe; }
        .nav { gap: .75rem; background: #fff; padding: .8rem max(1.25rem, calc((100% - 1100px) / 2)); border-bottom: 1px solid #dbe1ea; }
        .nav a { font-weight: 600; text-decoration: none; }
        .logout button, .button { border: 0; border-radius: 6px; padding: .55rem .85rem; font: inherit; font-weight: 600; cursor: pointer; }
        .logout button { background: #fff; color: #17345c; }
        .button { background: #1d4ed8; color: #fff; }
        .button-danger { background: #b91c1c; }
        .button:disabled { background: #9ca3af; cursor: not-allowed; }
        main { width: min(1100px, calc(100% - 2rem)); margin: 2rem auto; }
        h1 { margin-top: 0; }
        .muted { color: #5b6578; }
        .notice { margin: 1rem 0; padding: .9rem 1rem; border-radius: 7px; }
        .notice-success { color: #14532d; background: #dcfce7; }
        .notice-error { color: #7f1d1d; background: #fee2e2; }
        .semester, .day-card { margin: 1.25rem 0; background: #fff; border: 1px solid #dbe1ea; border-radius: 9px; overflow: hidden; }
        .semester h2, .day-card h2 { margin: 0; padding: .85rem 1rem; font-size: 1.05rem; background: #eef2f8; }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: .75rem; border-bottom: 1px solid #e6eaf0; text-align: left; vertical-align: top; }
        th { font-size: .85rem; color: #475569; }
        tbody tr:last-child td { border-bottom: 0; }
        .status { display: inline-block; padding: .2rem .55rem; border-radius: 999px; font-size: .82rem; font-weight: 600; }
        .status-available { color: #1e3a8a; background: #dbeafe; }
        .status-enrolled { color: #14532d; background: #dcfce7; }
        .status-passed { color: #5b21b6; background: #ede9fe; }
        .schedule-item { padding: .85rem 1rem; border-top: 1px solid #e6eaf0; }
        .schedule-item p { margin: .2rem 0; }
        .empty { padding: 1rem; background: #fff; border: 1px solid #dbe1ea; border-radius: 9px; }
        @media (max-width: 650px) {
            .topbar-inner, .identity { align-items: flex-start; }
            .topbar-inner { flex-direction: column; }
            .identity { width: 100%; justify-content: space-between; }
            main { margin: 1.25rem auto; }
        }
    </style>
</head>
<body>
    @php
        $roleLabels = [
            'admin' => 'Administrador',
            'secretary' => 'Secretaría',
            'teacher' => 'Docente',
            'student' => 'Estudiante',
        ];
    @endphp
    <header class="topbar">
        <div class="topbar-inner">
            <a class="brand" href="{{ route('student.enrollment.index') }}">EduCore</a>
            <div class="identity">
                <p>{{ auth()->user()->name }} <span class="role">· {{ $roleLabels[auth()->user()->role] ?? auth()->user()->role }}</span></p>
                <form class="logout" method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit">Cerrar sesión</button>
                </form>
            </div>
        </div>
    </header>
    <nav class="nav" aria-label="Navegación de estudiante">
        <a href="{{ route('student.enrollment.index') }}">Matrícula</a>
        <a href="{{ route('student.schedule') }}">Mi horario</a>
    </nav>
    <main>
        @yield('content')
    </main>
</body>
</html>
