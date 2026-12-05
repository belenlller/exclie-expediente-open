{{-- "Mi copia" del expediente para el paciente. Solo pinta lo que entrega PatientRecordCopyBuilder (lista blanca, sin SOAP). --}}
@php $p = $copy['patient']; @endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Mi expediente</title>
<style>
    @page { margin: 28px 34px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; }
    h1 { font-size: 16px; margin: 0 0 2px 0; color: #0B7A56; }
    h2 { font-size: 12px; color: #0B7A56; border-bottom: 1px solid #0B7A56; padding-bottom: 2px; margin: 14px 0 6px 0; }
    .muted { color: #555; }
    table { width: 100%; border-collapse: collapse; }
    th, td { text-align: left; vertical-align: top; padding: 3px 4px; border-bottom: 1px solid #ddd; }
    th { font-size: 9px; color: #333; background: #f2f5f4; }
    .c { margin-bottom: 8px; padding: 6px; border: 1px solid #ddd; border-radius: 4px; page-break-inside: avoid; }
    .empty { color: #777; font-style: italic; }
    .foot { position: fixed; bottom: 0; left: 0; right: 0; font-size: 8px; color: #666; border-top: 1px solid #ccc; padding-top: 4px; }
</style>
</head>
<body>
    <div class="foot">Copia para el paciente generada en Exclie el {{ \Illuminate\Support\Carbon::parse($copy['generated_at'])->format('d/m/Y H:i') }} UTC. No incluye las notas clínicas del médico (NOM-004-SSA3-2012). Los documentos firmados se verifican con su código QR.</div>

    <h1>Mi expediente</h1>
    <div><strong>{{ $p['full_name'] }}</strong></div>
    <div class="muted">
        @if ($p['birth_date']) Nacimiento: {{ $p['birth_date'] }} · @endif
        @if ($p['sex']) Sexo: {{ $p['sex'] }} · @endif
        @if ($p['blood_type']) Tipo de sangre: {{ $p['blood_type'] }} · @endif
        @if ($p['curp']) CURP: {{ $p['curp'] }} @endif
    </div>

    <h2>Alergias</h2>
    @forelse ($copy['allergies'] as $a)
        <div>{{ $a['allergen'] }} @if ($a['allergy_type'])({{ mb_strtolower($a['allergy_type']) }})@endif @if ($a['severity']) · {{ $a['severity'] }}@endif @if ($a['reaction_description']) — {{ $a['reaction_description'] }}@endif</div>
    @empty
        <div class="empty">Sin alergias registradas.</div>
    @endforelse

    <h2>Historia clínica (antecedentes)</h2>
    @forelse ($copy['antecedents'] as $a)
        <div><strong>{{ str_replace('_', ' ', ucfirst((string) $a['antecedent_type'])) }}:</strong> {{ $a['is_denied'] ? 'Niega' : $a['description'] }} @if ($a['since_text']) ({{ $a['since_text'] }})@endif</div>
    @empty
        <div class="empty">Sin antecedentes registrados.</div>
    @endforelse

    <h2>Diagnósticos</h2>
    @if (count($copy['diagnoses']))
        <table><tr><th>Fecha</th><th>Código</th><th>Diagnóstico</th></tr>
            @foreach ($copy['diagnoses'] as $d)<tr><td>{{ $d['date'] }}</td><td>{{ $d['code'] }}</td><td>{{ $d['name'] }}</td></tr>@endforeach
        </table>
    @else
        <div class="empty">Sin diagnósticos registrados.</div>
    @endif

    <h2>Consultas, tratamientos y estudios indicados</h2>
    @forelse ($copy['consultations'] as $c)
        <div class="c">
            <strong>{{ $c['date'] }}</strong> @if ($c['doctor']) · {{ $c['doctor'] }}@endif
            @if (count($c['vital_signs']))
                <div class="muted">@foreach ($c['vital_signs'] as $k => $v){{ $k }}: {{ $v }}@if (! $loop->last) · @endif @endforeach</div>
            @endif
            @if (count($c['diagnoses']))<div><strong>Diagnósticos:</strong> {{ implode('; ', $c['diagnoses']) }}</div>@endif
            @foreach ($c['prescriptions'] as $rx)
                <div>℞ <strong>{{ $rx['medication'] }}</strong> {{ $rx['dosage'] }} {{ $rx['frequency'] }} {{ $rx['duration'] }} {{ $rx['route'] }}</div>
            @endforeach
            @foreach ($c['study_orders'] as $o)
                <div>Estudio: {{ $o['study'] }} @if ($o['instructions'])— {{ $o['instructions'] }}@endif</div>
            @endforeach
        </div>
    @empty
        <div class="empty">Sin consultas registradas.</div>
    @endforelse

    <h2>Vacunas</h2>
    @if (count($copy['vaccines']))
        <table><tr><th>Fecha</th><th>Vacuna</th><th>Dosis</th><th>Lote / caducidad</th><th>Fabricante</th><th>Origen</th></tr>
            @foreach ($copy['vaccines'] as $v)<tr><td>{{ $v['date'] }}</td><td>{{ $v['name'] }}</td><td>{{ $v['dose'] }}</td><td>{{ $v['lot'] }} {{ $v['expiry'] }}</td><td>{{ $v['manufacturer'] }}</td><td>{{ $v['source'] }}</td></tr>@endforeach
        </table>
    @else
        <div class="empty">Sin vacunas registradas.</div>
    @endif

    <h2>Resultados</h2>
    @forelse ($copy['results'] as $r)
        <div>{{ $r['date'] }} · <strong>{{ $r['title'] }}</strong> @if ($r['file'])(archivo incluido en la carpeta resultados)@endif @if ($r['text'])<div class="muted">{{ $r['text'] }}</div>@endif</div>
    @empty
        <div class="empty">Sin resultados registrados.</div>
    @endforelse

    @if (count($copy['radiology_reports']))
        <h2>Informes de radiología</h2>
        @foreach ($copy['radiology_reports'] as $r)
            <div class="c"><strong>{{ substr((string) $r['signed_at'], 0, 10) }}</strong> · {{ $r['modality'] }} {{ $r['body_part'] }}
                @if ($r['findings_text'])<div><strong>Hallazgos:</strong> {{ $r['findings_text'] }}</div>@endif
                @if ($r['impression_text'])<div><strong>Impresión:</strong> {{ $r['impression_text'] }}</div>@endif
            </div>
        @endforeach
    @endif

    <h2>Documentos firmados</h2>
    @if (count($copy['signed_documents']))
        <table><tr><th>Fecha</th><th>Documento</th><th>Folio</th><th>Estado</th><th>Verificación</th></tr>
            @foreach ($copy['signed_documents'] as $d)
                <tr><td>{{ substr((string) $d['issued_at'], 0, 10) }}</td><td>{{ $d['type_label'] }}</td><td>{{ $d['folio'] }}</td>
                    <td>{{ $d['status'] === 'cancelled' ? 'Cancelado: '.$d['cancellation_reason'] : 'Vigente' }}</td><td>{{ $d['verify_url'] }}</td></tr>
            @endforeach
        </table>
    @else
        <div class="empty">Sin documentos firmados.</div>
    @endif
</body>
</html>
