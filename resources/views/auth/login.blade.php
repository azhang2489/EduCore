<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>EduCore · Iniciar sesión</title>
    <style>
        body { font-family: system-ui, sans-serif; background: #f3f4f6; display: grid; place-items: center; min-height: 100vh; margin: 0; }
        form { background: #fff; padding: 2rem; border-radius: 12px; width: 320px; box-shadow: 0 4px 16px rgba(0,0,0,.08); }
        h1 { margin: 0 0 1rem; font-size: 1.4rem; }
        label { display: block; margin-top: .8rem; font-size: .9rem; }
        input[type=email], input[type=password] { width: 100%; padding: .5rem; margin-top: .25rem; box-sizing: border-box; }
        button { margin-top: 1.2rem; width: 100%; padding: .6rem; background: #1d4ed8; color: #fff; border: 0; border-radius: 6px; cursor: pointer; }
        .error { color: #b91c1c; font-size: .85rem; margin-top: .5rem; }
    </style>
</head>
<body>
    <form method="POST" action="{{ url('/login') }}">
        @csrf
        <h1>EduCore</h1>
        <label>Correo
            <input type="email" name="email" value="{{ old('email') }}" required autofocus>
        </label>
        <label>Contraseña
            <input type="password" name="password" required>
        </label>
        <label><input type="checkbox" name="remember"> Recordarme</label>
        @error('email') <div class="error">{{ $message }}</div> @enderror
        <button type="submit">Entrar</button>
    </form>
</body>
</html>