<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title ?? 'Enlace no disponible' }} — Exclie</title>
    <link rel="icon" type="image/png" href="/favicon.png">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            background: linear-gradient(135deg, #f0fdf4 0%, #ecfdf5 100%);
            color: #1f2937;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .card {
            background: #ffffff;
            border-radius: 20px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.08);
            max-width: 460px;
            width: 100%;
            padding: 40px 32px;
            text-align: center;
        }
        .icon-wrap {
            width: 72px;
            height: 72px;
            background: #fef3c7;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
        }
        .icon-wrap svg {
            width: 36px;
            height: 36px;
            fill: #d97706;
        }
        h1 {
            font-size: 22px;
            font-weight: 700;
            margin-bottom: 10px;
            color: #111827;
        }
        p {
            font-size: 15px;
            line-height: 1.55;
            color: #4b5563;
        }
        .brand {
            margin-top: 28px;
            padding-top: 20px;
            border-top: 1px solid #f3f4f6;
            font-size: 12px;
            color: #9ca3af;
            letter-spacing: 0.5px;
            text-transform: uppercase;
        }
        .brand-name {
            color: #059669;
            font-weight: 700;
        }
    </style>
</head>
<body>
    <div class="card">
        <div class="icon-wrap">
            <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-1 5h2v6h-2V7zm0 8h2v2h-2v-2z"/>
            </svg>
        </div>
        <h1>{{ $title ?? 'Enlace no disponible' }}</h1>
        <p>{{ $subtitle ?? 'El enlace no se pudo abrir.' }}</p>
        <div class="brand">
            Powered by <span class="brand-name">Exclie</span>
        </div>
    </div>
</body>
</html>
