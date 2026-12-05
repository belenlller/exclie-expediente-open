@extends('clinical.pdf.signed.layout')
@section('title', 'Informe de bioseñales')
@section('body')
    <div class="box">
        <strong>Estudio:</strong> {{ $c['tipo_estudio'] ?? '' }}@isset($c['especialidad']) · {{ $c['especialidad'] }}@endisset
        @isset($ctx['fecha_estudio_utc']) · <strong>Fecha del estudio:</strong> {{ $utc($ctx['fecha_estudio_utc']) }} @endisset
    </div>
    @isset($c['tecnica'])<h2>Técnica</h2><div class="text">{{ $c['tecnica'] }}</div>@endisset
    <h2>Hallazgos</h2>
    <div class="text">{{ $c['hallazgos'] }}</div>
    <h2>Conclusión</h2>
    <div class="text">{{ $c['conclusion'] }}</div>
    @isset($c['recomendaciones'])<h2>Recomendaciones</h2><div class="text">{{ $c['recomendaciones'] }}</div>@endisset
    <div class="note">{{ $c['elaboracion'] ?? '' }}</div>
@endsection
