<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Panel de Administración - EduCore</title>
    <style>
        body { font-family: sans-serif; margin: 2rem; background: #f8fafc; color: #1e293b; }
        nav a { margin-right: 1.5rem; text-decoration: none; color: #2563eb; font-weight: bold; }
        nav a:hover { text-decoration: underline; }
        .card { background: white; padding: 2rem; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); }
    </style>
</head>
<body>
    <div class="card">
        <h1>Panel de Administración y Secretaría</h1>
        <p>Bienvenido al sistema de gestión académica EduCore.</p>
        <nav style="margin-top: 1.5rem;">
            <a href="{{ route('admin.programs') }}">Carreras y Planes</a>
            <a href="{{ route('admin.courses') }}">Asignaturas</a>
            <a href="{{ route('admin.sections') }}">Secciones</a>
            <a href="{{ route('admin.students') }}">Estudiantes</a>
            <form action="{{ route('logout') }}" method="POST" style="display:inline; margin-left: 2rem;">
                @csrf
                <button type="submit" style="background: #dc2626; color: white; border: none; padding: 0.5rem 1rem; border-radius: 4px; cursor: pointer;">Cerrar sesión</button>
            </form>
        </nav>
    </div>
</body>
</html>