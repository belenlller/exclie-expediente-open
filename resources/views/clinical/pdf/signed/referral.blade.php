@extends('clinical.pdf.signed.layout')
@section('title', ($s['content']['modalidad'] ?? 'referencia') === 'contrarreferencia' ? 'Contrarreferencia' : 'Referencia')
@section('body')
    <table class="row" style="margin-bottom: 6px;"><tr>
        <td style="width:50%;"><strong>Envía:</strong> {{ $c['establecimiento_envia'] ?? ($i['domicilio'] ?? $i['nombre']) }}</td>
        <td style="width:50%;"><strong>Recibe:</strong> {{ $c['establecimiento_destino'] }}@isset($c['servicio_destino']) · {{ $c['servicio_destino'] }}@endisset</td>
    </tr></table>
    <h2>Motivo de envío</h2>
    <div class="text">{{ $c['motivo'] }}</div>
    <h2>Resumen clínico</h2>
    <div class="text">{{ $c['resumen_clinico'] }}</div>
    @isset($c['impresion_diagnostica'])<h2>Impresión diagnóstica</h2><div class="text">{{ $c['impresion_diagnostica'] }}</div>@endisset
    @isset($c['terapeutica_empleada'])<h2>Terapéutica empleada</h2><div class="text">{{ $c['terapeutica_empleada'] }}</div>@endisset
@endsection
