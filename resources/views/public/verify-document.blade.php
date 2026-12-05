<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Verificación de documento · Exclie</title>
<style>
    :root { --bg:#080D11; --surface:#0F1519; --ink:#F1F6F6; --ink2:#BEC6C6; --line:#232A2E; --ok:#47C496; --bad:#FF8A80; }
    @media (prefers-color-scheme: light) { :root { --bg:#F1F6F6; --surface:#FFFFFF; --ink:#080D11; --ink2:#464F52; --line:#D3DADA; --ok:#0B7A56; --bad:#B00020; } }
    * { box-sizing: border-box; }
    body { margin:0; background:var(--bg); color:var(--ink); font-family: Inter, system-ui, -apple-system, sans-serif; line-height:1.5; }
    main { max-width: 640px; margin: 0 auto; padding: 24px 16px 48px; }
    .brand { display:flex; gap:10px; align-items:center; color:var(--ink); text-decoration:none; margin-bottom:24px; }
    .brand span:first-child { font-family: "Hiragino Mincho ProN","Noto Serif JP",serif; color:var(--ok); font-size:26px; }
    .card { background:var(--surface); border:1px solid var(--line); border-radius:12px; padding:20px; margin-bottom:16px; }
    .status { font-size:20px; font-weight:600; }
    .ok { color:var(--ok); } .bad { color:var(--bad); }
    dl { display:grid; grid-template-columns: 9rem 1fr; gap:6px 12px; margin:0; }
    dt { color:var(--ink2); } dd { margin:0; overflow-wrap:anywhere; }
    ul { padding-left:18px; margin:6px 0 0; }
    .small { font-size:13px; color:var(--ink2); }
    a { color:var(--ok); }
    @media (max-width: 480px) { dl { grid-template-columns: 1fr; } dt { margin-top:6px; } }
</style>
</head>
<body>
<main>
    <a class="brand" href="https://exclie.com"><span>継</span><span>Exclie · Verificación</span></a>

    <div class="card">
        @if ($doc->isCancelled())
            <div class="status bad">✕ Documento CANCELADO</div>
            <p>Cancelado el {{ $doc->cancelled_at->setTimezone($tz)->format('d/m/Y H:i') }}. Motivo: {{ $doc->cancellation_reason }}</p>
            @if ($doc->replacedBy)<p>Lo sustituye: <a href="{{ $doc->replacedBy->verificationUrl() }}">{{ $doc->replacedBy->folio_display }}</a></p>@endif
            <p class="small">{{ $doc->type === 'prescription' ? 'No debe surtirse ni aceptarse.' : 'No debe aceptarse.' }}</p>
        @elseif ($signatureOk)
            <div class="status ok">✓ Documento auténtico y vigente</div>
            <p class="small">La firma electrónica corresponde al contenido y al certificado del médico. Si el papel no coincide con lo que ves aquí, no lo aceptes.</p>
        @else
            <div class="status bad">✕ La firma no corresponde al contenido</div>
            <p class="small">No acepte este documento.</p>
        @endif
    </div>

    <div class="card">
        <dl>
            <dt>Documento</dt><dd>{{ $typeLabel }} {{ $doc->folio_display }}</dd>
            <dt>Emitido</dt><dd>{{ $doc->issued_at->setTimezone($tz)->format('d/m/Y H:i') }}</dd>
            <dt>Médico</dt><dd>{{ $s['issuer']['nombre'] ?? '' }}</dd>
            <dt>Cédula profesional</dt><dd>{{ $s['issuer']['cedula'] ?? '' }}</dd>
            @isset($s['issuer']['especialidad'])<dt>Especialidad</dt><dd>{{ $s['issuer']['especialidad'] }}@isset($s['issuer']['cedula_especialidad']) · cédula {{ $s['issuer']['cedula_especialidad'] }}@endisset</dd>@endisset
            <dt>Paciente</dt><dd>{{ $initials }}</dd>
            @if (!empty($s['content']['medicamentos']))
                <dt>Medicamentos</dt>
                <dd><ul>@foreach ($s['content']['medicamentos'] as $m)<li>{{ !empty($m['generico']) ? $m['generico'] : $m['medicamento'] }}@isset($m['presentacion']) — {{ $m['presentacion'] }}@endisset @isset($m['dosis'])· {{ $m['dosis'] }}@endisset @isset($m['duracion'])· {{ $m['duracion'] }}@endisset</li>@endforeach</ul></dd>
            @endif
            {{-- Por tipo, solo lo que necesita quien verifica; nunca hallazgos, diagnóstico ni texto clínico. --}}
            @if ($doc->type === 'study_order' && !empty($s['content']['estudios']))
                <dt>Estudios</dt>
                <dd><ul>@foreach ($s['content']['estudios'] as $e)<li>{{ \Illuminate\Support\Str::limit($e['estudio'], 160) }}</li>@endforeach</ul></dd>
            @elseif ($doc->type === 'radiology_report')
                <dt>Estudio</dt><dd>{{ collect([$s['content']['modalidad'] ?? null, $s['content']['region'] ?? null])->filter()->implode(' · ') ?: 'Imagenología' }}</dd>
            @elseif ($doc->type === 'biosignal_report')
                <dt>Estudio</dt><dd>{{ $s['content']['tipo_estudio'] ?? 'Bioseñales' }}</dd>
            @elseif ($doc->type === 'referral')
                <dt>Tipo</dt><dd>{{ ucfirst($s['content']['modalidad'] ?? 'referencia') }}</dd>
            @elseif ($doc->type === 'medical_certificate' && isset($s['content']['reposo_desde']))
                <dt>Reposo</dt><dd>del {{ \Illuminate\Support\Carbon::parse($s['content']['reposo_desde'])->format('d/m/Y') }}@isset($s['content']['reposo_hasta']) al {{ \Illuminate\Support\Carbon::parse($s['content']['reposo_hasta'])->format('d/m/Y') }}@endisset</dd>
            @elseif ($doc->type === 'consultation_note')
                <dt>Contenido</dt><dd>Nota del expediente clínico: su contenido es confidencial y no se muestra aquí.</dd>
            @endif
        </dl>
    </div>

    <div class="card small">
        <p style="margin-top:0">Firma: RSA-SHA256 sobre la cadena canónica del documento con la e.firma del SAT (certificado {{ $doc->certificate_serial }}).</p>
        <p>SHA-256: <span style="font-family: ui-monospace, monospace; overflow-wrap:anywhere">{{ $doc->content_sha256 }}</span></p>
        @if ($nom151Ok)
            @if ($doc->nom151_provider === \App\Domain\Signing\Services\Nom151Stamper::DEMO_PROVIDER)
                <p>Sello de tiempo de <strong>demostración</strong> emitido por Exclie, {{ $doc->nom151_at->setTimezone($tz)->format('d/m/Y H:i') }}. No es una constancia NOM-151 de un prestador de servicios de certificación acreditado.</p>
            @else
                <p>Constancia de conservación NOM-151: {{ $doc->nom151_provider ?: 'PSC acreditado' }}, {{ $doc->nom151_at->setTimezone($tz)->format('d/m/Y H:i') }}.</p>
            @endif
        @endif
        <p style="margin-bottom:0"><a href="{{ $doc->verificationUrl() }}/sello.txt">Descargar sello y huella</a> · <a href="{{ $doc->verificationUrl() }}/certificado.cer">Descargar certificado</a>@if ($nom151Ok) · <a href="{{ $doc->verificationUrl() }}/constancia-nom151.tsr">Descargar sello de tiempo</a>@endif</p>
    </div>
    <p class="small">Esta página no muestra datos clínicos del paciente. Exclie · expediente clínico electrónico.</p>
</main>
</body>
</html>
