{{-- Marco común de los documentos firmados con e.firma (excepto la receta, que tiene el suyo). Se pinta SOLO desde el
     snapshot firmado ($s), nunca desde datos vivos. Cada tipo define @section('title') y @section('body'); $i, $p, $c, $ctx y $utc los pasa IssuedDocumentRenderer. --}}
@php($fecha = $utc($s['issued_at_utc']))
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>@yield('title') {{ $doc->folio_display }}</title>
<style>
    @page { margin: 28px 34px 150px 34px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #111; }
    .head { border-bottom: 2px solid #0B7A56; padding-bottom: 6px; margin-bottom: 8px; }
    .dr { font-size: 15px; font-weight: bold; }
    .muted { color: #555; }
    .row { width: 100%; table-layout: fixed; border-collapse: collapse; }
    .row td { vertical-align: top; }
    .box { border: 1px solid #ccc; border-radius: 4px; padding: 6px 8px; margin-bottom: 8px; }
    h2 { font-size: 13px; color: #0B7A56; margin: 10px 0 4px; }
    h3 { font-size: 11px; margin: 8px 0 2px; }
    .text { white-space: pre-wrap; line-height: 1.45; }
    ul.items { margin: 2px 0 6px 0; padding-left: 16px; }
    ul.items li { margin-bottom: 4px; }
    .seal { font-family: DejaVu Sans Mono, monospace; font-size: 6.5px; color: #333; }
    .foot { position: fixed; bottom: -120px; left: 0; right: 0; border-top: 1px solid #ccc; padding-top: 6px; }
    .cancel { color: #B00020; font-size: 20px; font-weight: bold; text-align: center; border: 3px solid #B00020; padding: 6px; margin-bottom: 8px; }
    .note { font-size: 9px; color: #555; margin-top: 8px; }
</style>
</head>
<body>
    @if ($doc->isCancelled())
        <div class="cancel">CANCELADO — {{ $doc->cancellation_reason }}</div>
    @endif

    <div class="head">
        <table class="row"><tr>
            <td style="width: 64%;">
                <div class="dr">{{ $i['nombre'] }}</div>
                @isset($i['especialidad'])<div>{{ $i['especialidad'] }}@isset($i['cedula_especialidad']) · Cédula de especialidad {{ $i['cedula_especialidad'] }}@endisset</div>@endisset
                <div>Cédula profesional {{ $i['cedula'] }} · {{ $i['institucion'] ?? '' }}</div>
                <div class="muted">{{ $i['domicilio'] ?? '' }}@isset($i['telefono']) · Tel. {{ $i['telefono'] }}@endisset @isset($i['clues']) · CLUES {{ $i['clues'] }}@endisset</div>
            </td>
            <td style="text-align:right; width: 36%;">
                <div style="font-size: 13px; font-weight: bold;">@yield('title')</div>
                <div style="font-weight: bold;">{{ $doc->folio_display }}</div>
                <div>{{ $fecha }}</div>
            </td>
        </tr></table>
    </div>

    <div class="box">
        <strong>Paciente:</strong> {{ $p['nombre'] }}
        @isset($p['edad']) · {{ $p['edad'] }} años @endisset
        @isset($p['sexo']) · Sexo: {{ $p['sexo'] }} @endisset
        @isset($p['fecha_nacimiento']) · Nacimiento: {{ \Illuminate\Support\Carbon::parse($p['fecha_nacimiento'])->format('d/m/Y') }} @endisset
    </div>

    @yield('body')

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
