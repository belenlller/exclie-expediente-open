<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Aviso de privacidad simplificado | Exclie</title>
  <meta name="robots" content="index, follow">
  <link rel="canonical" href="{{ route('c26.legal.privacy-simplified') }}">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" />
  <style>
    :root { --bg: #f6f8f7; --surface: #ffffff; --text: #16201c; --muted: #4b5a54; --accent: #0b7a56; --line: #dfe6e3; }
    @media (prefers-color-scheme: dark) {
      :root { --bg: #11161a; --surface: #182026; --text: #e7eeeb; --muted: #a9b8b2; --accent: #5fd3a5; --line: #26323a; }
    }
    body { margin: 0; background: var(--bg); color: var(--text); font-family: Inter, system-ui, sans-serif; line-height: 1.65; }
    main { max-width: 720px; margin: 0 auto; padding: 32px 16px 48px; }
    .card { background: var(--surface); border: 1px solid var(--line); border-radius: 12px; padding: 24px; }
    h1 { font-size: 1.5rem; margin: 0 0 4px; }
    .eyebrow { color: var(--accent); font-size: .8rem; letter-spacing: .08em; text-transform: uppercase; font-weight: 600; }
    .muted { color: var(--muted); font-size: .9rem; margin-bottom: 16px; }
    a { color: var(--accent); }
  </style>
</head>
<body>
  <main>
    <div class="eyebrow">Exclie</div>
    <h1>Aviso de privacidad simplificado</h1>
    <div class="muted">Versión {{ config('privacy.documents.privacy_simplified.version') }}</div>
    <div class="card">
      @include('legal.partials.privacy-simplified')
    </div>
  </main>
</body>
</html>
