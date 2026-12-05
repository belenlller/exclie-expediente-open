@extends('clinical.pdf.signed.layout')
@section('title', 'Nota médica')
@section('body')
    @php
        $labels = ['motivo' => 'Motivo de consulta', 'subjetivo' => 'Subjetivo', 'objetivo' => 'Objetivo', 'revision_sistemas' => 'Interrogatorio por aparatos y sistemas',
            'exploracion_fisica' => 'Exploración física', 'analisis' => 'Análisis', 'plan' => 'Plan', 'notas' => 'Notas'];
        $vit = ['ta_sistolica' => 'TA sist.', 'ta_diastolica' => 'TA diast.', 'fc_lpm' => 'FC', 'fr_rpm' => 'FR', 'temperatura_c' => 'Temp. °C',
            'spo2' => 'SpO₂ %', 'glucosa_mg_dl' => 'Glucosa mg/dL', 'peso_kg' => 'Peso kg', 'talla_m' => 'Talla m', 'imc' => 'IMC'];
    @endphp
    @isset($ctx['fecha_consulta'])<div class="muted">Consulta del {{ \Illuminate\Support\Carbon::parse($ctx['fecha_consulta'])->format('d/m/Y H:i') }}</div>@endisset
    @if (!empty($c['signos_vitales']))
        <h2>Signos vitales</h2>
        <div>{{ collect($vit)->filter(fn ($l, $k) => isset($c['signos_vitales'][$k]))->map(fn ($l, $k) => $l.': '.$c['signos_vitales'][$k])->implode(' · ') }}</div>
    @endif
    @foreach ($labels as $k => $label)
        @isset($c[$k])<h2>{{ $label }}</h2><div class="text">{{ $c[$k] }}</div>@endisset
    @endforeach
    @if (!empty($c['diagnosticos']))
        <h2>Diagnósticos</h2>
        <ul class="items">@foreach ($c['diagnosticos'] as $d)<li>{{ $d }}</li>@endforeach</ul>
    @endif
    @if (!empty($c['tratamiento']))
        <h2>Tratamiento</h2>
        <ul class="items">@foreach ($c['tratamiento'] as $t)<li>{{ $t }}</li>@endforeach</ul>
    @endif
    @if (!empty($c['addendums']))
        <h2>Addendums</h2>
        @foreach ($c['addendums'] as $a)
            <h3>{{ $utc($a['fecha_utc'] ?? null) }} @isset($a['autor'])· {{ $a['autor'] }}@endisset</h3>
            <div class="text">{{ $a['texto'] ?? '' }}</div>
        @endforeach
    @endif
    <div class="note">Nota del expediente clínico (NOM-004-SSA3-2012). Documento confidencial.</div>
@endsection
