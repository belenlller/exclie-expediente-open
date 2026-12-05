{{-- Receta firmada con e.firma. Se pinta SOLO desde el snapshot firmado ($s), nunca desde datos vivos. --}}
@php
    $i = $s['issuer']; $p = $s['patient']; $c = $s['content'];
    $fecha = \Illuminate\Support\Carbon::parse($s['issued_at_utc'])->setTimezone($tz)->format('d/m/Y H:i');
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Receta {{ $doc->folio_display }}</title>
<style>
    @page { margin: 28px 34px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #111; }
    .head { border-bottom: 2px solid #0B7A56; padding-bottom: 6px; margin-bottom: 8px; }
    .dr { font-size: 15px; font-weight: bold; }
    .muted { color: #555; }
    .row { width: 100%; table-layout: fixed; border-collapse: collapse; }
    .row td { vertical-align: top; }
    .box { border: 1px solid #ccc; border-radius: 4px; padding: 6px 8px; margin-bottom: 8px; }
    .legend { font-size: 11px; font-weight: bold; color: #0B7A56; margin: 6px 0; }
    .rx { margin: 0 0 7px 0; padding-left: 0; list-style: none; }
    .rx li { margin-bottom: 7px; }
    .med { font-weight: bold; font-size: 11.5px; }
    .seal { font-family: DejaVu Sans Mono, monospace; font-size: 6.5px; color: #333; }
    .foot { position: fixed; bottom: 0; left: 0; right: 0; border-top: 1px solid #ccc; padding-top: 6px; }
    .cancel { color: #B00020; font-size: 22px; font-weight: bold; text-align: center; border: 3px solid #B00020; padding: 6px; margin-bottom: 8px; }
</style>
</head>
<body>
    @if ($doc->isCancelled())
        <div class="cancel">CANCELADA — {{ $doc->cancellation_reason }}</div>
    @endif

    <div class="head">
        <table class="row"><tr>
            <td style="width: 66%;">
                <div class="dr">{{ $i['nombre'] }}</div>
                @isset($i['especialidad'])<div>{{ $i['especialidad'] }}@isset($i['cedula_especialidad']) · Cédula de especialidad {{ $i['cedula_especialidad'] }}@endisset</div>@endisset
                <div>Cédula profesional {{ $i['cedula'] }} · {{ $i['institucion'] ?? '' }}</div>
                <div class="muted">{{ $i['domicilio'] ?? '' }}@isset($i['clues']) · CLUES {{ $i['clues'] }}@endisset</div>
            </td>
            <td style="text-align:right; width: 34%;">
                <div style="font-size: 13px; font-weight: bold;">Receta {{ $doc->folio_display }}</div>
                <div>{{ $fecha }}</div>
            </td>
        </tr></table>
    </div>

    <div class="box">
        <strong>Paciente:</strong> {{ $p['nombre'] }}
        @isset($p['edad']) · {{ $p['edad'] }} años @endisset
        @isset($p['sexo']) · Sexo: {{ $p['sexo'] }} @endisset
    </div>

    <div class="legend">{{ $c['leyenda'] }}</div>
    <ul class="rx">
        @foreach ($c['medicamentos'] as $m)
            <li>
                <div class="med">{{ !empty($m['generico']) ? $m['generico'] : $m['medicamento'] }}@if (!empty($m['generico']) && $m['generico'] !== $m['medicamento']) <span class="muted">({{ $m['medicamento'] }})</span>@endif @isset($m['presentacion']) — {{ $m['presentacion'] }}@endisset</div>
                <div>{{ collect([$m['dosis'] ?? null, isset($m['via']) ? 'vía '.$m['via'] : null, $m['frecuencia'] ?? null, isset($m['duracion']) ? 'durante '.$m['duracion'] : null])->filter()->implode(' · ') }}</div>
                @isset($m['indicaciones'])<div class="muted">{{ $m['indicaciones'] }}</div>@endisset
            </li>
        @endforeach
    </ul>

    <div class="foot">
        <table class="row"><tr>
            <td style="width: 15%;"><img src="{{ $qr }}" style="width: 86px; height: 86px;"></td>
            <td style="width: 85%;">
                <div><strong>Documento firmado electrónicamente</strong> con la e.firma (Firma Electrónica Avanzada, SAT) de {{ $i['nombre'] }},
                    certificado {{ $doc->certificate_serial }}. Verifique su autenticidad y vigencia escaneando el código o en
                    {{ $doc->verificationUrl() }}</div>
                <div class="muted" style="margin-top:3px;">SHA-256: <span style="font-family: DejaVu Sans Mono, monospace; font-size: 8px;">{{ $doc->content_sha256 }}</span></div>
                {{-- DomPDF no corta palabras largas: el sello se parte en renglones de 96 caracteres. --}}
                <div class="seal" style="margin-top:3px;">Sello: {!! implode('<br>', str_split(e($doc->signature), 96)) !!}</div>
            </td>
        </tr></table>
    </div>
</body>
</html>
