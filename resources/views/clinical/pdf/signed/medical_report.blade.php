@extends('clinical.pdf.signed.layout')
@section('title', $s['content']['titulo'] ?? 'Informe médico')
@section('body')
    @isset($c['destinatario'])<p><strong>{{ $c['destinatario'] }}</strong></p>@endisset
    <div class="text">{{ $c['cuerpo'] }}</div>
    @isset($c['diagnostico'])
        <h2>Diagnóstico</h2>
        <div class="text">{{ $c['diagnostico'] }}</div>
    @endisset
@endsection
