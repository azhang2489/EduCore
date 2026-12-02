<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Estudiantes - EduCore</title>
    <style>
        body { font-family: sans-serif; margin: 2rem; background: #f8fafc; color: #1e293b; }
        table { width: 100%; border-collapse: collapse; background: white; margin-top: 1rem; }
        th, td { padding: 0.75rem; border: 1px solid #cbd5e1; text-align: left; }
        th { background: #e2e8f0; }
        a { color: #2563eb; text-decoration: none; }
    </style>
</head>
<body>
    <h1>Listado de Estudiantes</h1>
    <p><a href="{{ route('admin.index') }}">← Volver al Panel</a></p>

    <table>
        <thead>
            <tr>
                <th>Código</th>
                <th>Nombre</th>
                <th>Correo</th>
                <th>Carrera</th>
                <th>Estado</th>
            </tr>
        </thead>
        <tbody>
            @foreach($students as $student)
            <tr>
                <td>{{ $student->student_code }}</td>
                <td>{{ $student->user->name ?? 'N/A' }}</td>
                <td>{{ $student->user->email ?? 'N/A' }}</td>
                <td>{{ $student->program->name ?? 'N/A' }}</td>
                <td>{{ $student->status }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <div style="margin-top: 1rem;">
        {{ $students->links() }}
    </div>
</body>
</html>