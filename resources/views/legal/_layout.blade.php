{{-- Plantilla mínima de las páginas legales públicas (sin dependencias externas). --}}
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>@yield('title') | {{ config('app.name', 'Exclie') }}</title>
  <meta name="robots" content="index, follow">
  <link rel="canonical" href="@yield('canonical')">
  <style>
    :root { --bg: #f6f8f7; --surface: #ffffff; --text: #16201c; --muted: #4b5a54; --accent: #0b7a56; --line: #dfe6e3; --warn: #8a5a00; --warn-bg: #fff6e0; }
    @media (prefers-color-scheme: dark) {
      :root { --bg: #11161a; --surface: #182026; --text: #e7eeeb; --muted: #a9b8b2; --accent: #5fd3a5; --line: #26323a; --warn: #ffd27a; --warn-bg: #2b2410; }
    }
    body { margin: 0; background: var(--bg); color: var(--text); font-family: system-ui, -apple-system, "Segoe UI", sans-serif; line-height: 1.65; }
    header, main, footer { max-width: 860px; margin: 0 auto; padding: 0 16px; }
    header { padding-top: 24px; display: flex; justify-content: space-between; align-items: baseline; gap: 16px; flex-wrap: wrap; }
    header nav a { margin-left: 16px; }
    main { padding-top: 8px; padding-bottom: 32px; }
    .card { background: var(--surface); border: 1px solid var(--line); border-radius: 12px; padding: 24px; }
    .aviso-ejemplo { background: var(--warn-bg); color: var(--warn); border: 1px solid var(--line); border-radius: 12px; padding: 12px 16px; margin: 16px 0; font-size: .95rem; }
    h1 { font-size: 1.6rem; margin: 16px 0 4px; }
    h2 { font-size: 1.2rem; margin-top: 28px; }
    table { border-collapse: collapse; width: 100%; }
    th, td { border: 1px solid var(--line); padding: 8px; vertical-align: top; text-align: left; }
    .table-responsive { overflow-x: auto; }
    .eyebrow { color: var(--accent); font-size: .8rem; letter-spacing: .08em; text-transform: uppercase; font-weight: 600; }
    a { color: var(--accent); }
    footer { color: var(--muted); font-size: .9rem; padding-bottom: 32px; }
  </style>
</head>
<body>
  <header>
    <div class="eyebrow">{{ config('app.name', 'Exclie') }}</div>
    <nav>
      <a href="{{ route('privacy.policy') }}">Aviso de privacidad</a>
      <a href="{{ route('terms.service') }}">Condiciones del servicio</a>
      <a href="{{ route('login') }}">Iniciar sesión</a>
    </nav>
  </header>
  <main>
    <h1>@yield('title')</h1>
    <div class="aviso-ejemplo">
      <strong>Texto de ejemplo.</strong> Cada instalación debe sustituirlo por el suyo, con la identidad y los datos de
      contacto de su responsable, revisado por su asesor legal. Lo que va entre corchetes se llena al instalar.
    </div>
    <div class="card">
      @yield('content')
    </div>
  </main>
  <footer>
    <p>&copy; {{ date('Y') }} {{ config('app.name', 'Exclie') }}</p>
  </footer>
</body>
</html>
