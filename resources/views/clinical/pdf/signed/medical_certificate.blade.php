@extends('clinical.pdf.signed.layout')
@section('title', 'Constancia médica')
@section('body')
    <p><strong>{{ $c['destinatario'] }}</strong></p>
    <div class="text">{{ $c['cuerpo'] }}</div>
    @isset($c['reposo_desde'])
        <p><strong>Periodo de reposo:</strong> del {{ \Illuminate\Support\Carbon::parse($c['reposo_desde'])->format('d/m/Y') }}
            @isset($c['reposo_hasta']) al {{ \Illuminate\Support\Carbon::parse($c['reposo_hasta'])->format('d/m/Y') }}@endisset</p>
    @endisset
    <div class="note">Esta constancia no sustituye el certificado de incapacidad temporal para el trabajo que expiden el IMSS o el ISSSTE.</div>
@endsection
