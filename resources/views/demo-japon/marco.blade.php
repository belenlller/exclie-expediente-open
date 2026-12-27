{{-- Páginas sueltas del sitio de demostración: sin recursos externos ni scripts, en claro y en oscuro. --}}
<!DOCTYPE html>
<html lang="{{ $idioma }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>@yield('titulo') - Exclie</title>
<style>
    :root { color-scheme: light dark; --fondo: #f7f7f5; --hoja: #fff; --texto: #1c1f23; --suave: #5a6068; --linea: #dcdfe3; --acento: #0b6b57; }
    @media (prefers-color-scheme: dark) { :root { --fondo: #12161a; --hoja: #1a2026; --texto: #e8ebee; --suave: #a5adb6; --linea: #333b43; --acento: #7fd9c0; } }
    * { box-sizing: border-box; }
    body { margin: 0; background: var(--fondo); color: var(--texto); font: 16px/1.75 "Hiragino Sans", "Hiragino Kaku Gothic ProN", "Yu Gothic", Meiryo, "Noto Sans JP", system-ui, sans-serif; }
    main { max-width: 760px; margin: 0 auto; padding: 28px 20px 64px; }
    h1 { font-size: 1.6rem; line-height: 1.4; margin: 12px 0 20px; } h2 { font-size: 1.05rem; margin: 0 0 8px; }
    section { background: var(--hoja); border: 1px solid var(--linea); border-radius: 12px; padding: 18px 20px; margin: 0 0 14px; }
    ul { margin: 0; padding-left: 1.2em; } li { margin: 4px 0; } p { margin: 4px 0; }
    nav { display: flex; gap: 16px; flex-wrap: wrap; font-size: .92rem; } a { color: var(--acento); } nav [aria-current] { color: var(--suave); text-decoration: none; }
</style>
@stack('estilos')
</head>
<body>
@include('demo-japon.franja')
<main>@yield('contenido')</main>
</body>
</html>
