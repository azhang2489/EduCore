<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>EduCore · Inicio</title>
</head>
<body style="font-family: system-ui, sans-serif; max-width: 640px; margin: 3rem auto;">
    @php
        $labels = ['admin' => 'Administrador', 'secretary' => 'Secretaría (solo lectura)', 'teacher' => 'Docente', 'student' => 'Estudiante'];
    @endphp
    <h1>Hola, {{ auth()->user()->name }}</h1>
    <p>Rol: <strong>{{ $labels[auth()->user()->role] ?? auth()->user()->role }}</strong></p>

    <form method="POST" action="{{ url('/logout') }}">
        @csrf
        <button type="submit">Cerrar sesión</button>
    </form>
</body>
</html>