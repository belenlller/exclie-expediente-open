@extends('clinical.pdf.signed.layout')
@section('title', 'Solicitud de estudios')
@section('body')
    @if (!empty($c['diagnostico_presuntivo']))
        <h2>Diagnóstico presuntivo / motivo del estudio</h2>
        @if (is_array($c['diagnostico_presuntivo']))
            <ul class="items">@foreach ($c['diagnostico_presuntivo'] as $d)<li>{{ $d }}</li>@endforeach</ul>
        @else
            <div class="text">{{ $c['diagnostico_presuntivo'] }}</div>
        @endif
    @endif
    <h2>Estudios solicitados</h2>
    <ul class="items">
        @foreach ($c['estudios'] as $e)
            <li>
                @isset($e['tipo'])<span class="muted">[{{ $e['tipo'] }}]</span> @endisset<span class="text" style="font-weight:bold;">{{ $e['estudio'] }}</span>
                @isset($e['indicaciones'])<div class="muted">Indicaciones: {{ $e['indicaciones'] }}</div>@endisset
            </li>
        @endforeach
    </ul>
    @isset($ctx['fecha_consulta'])<div class="note">Consulta del {{ \Illuminate\Support\Carbon::parse($ctx['fecha_consulta'])->format('d/m/Y H:i') }}.</div>@endisset
@endsection
