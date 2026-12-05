<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Solicitud de Estudios Auxiliares</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Arial', sans-serif;
            font-size: 12px;
            line-height: 1.6;
            color: #333;
            padding: 20px;
        }

        .header {
            border-bottom: 3px solid #2c3e50;
            padding-bottom: 15px;
            margin-bottom: 20px;
        }

        .doctor-info {
            text-align: center;
        }

        .doctor-name {
            font-size: 18px;
            font-weight: bold;
            color: #2c3e50;
            margin-bottom: 5px;
        }

        .doctor-details {
            font-size: 11px;
            color: #666;
        }

        .patient-section {
            background-color: #f8f9fa;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
        }

        .patient-section h3 {
            font-size: 14px;
            color: #2c3e50;
            margin-bottom: 10px;
            border-bottom: 1px solid #dee2e6;
            padding-bottom: 5px;
        }

        .patient-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 10px;
        }

        .patient-field {
            font-size: 11px;
        }

        .patient-field strong {
            display: block;
            color: #666;
            font-size: 10px;
        }

        .diagnosis-section {
            margin-bottom: 20px;
        }

        .diagnosis-section h3 {
            font-size: 14px;
            color: #2c3e50;
            margin-bottom: 10px;
        }

        .diagnosis-list {
            list-style: none;
            padding-left: 0;
        }

        .diagnosis-list li {
            padding: 5px 0;
            border-bottom: 1px dotted #ddd;
        }

        .studies-section {
            margin-bottom: 30px;
        }

        .studies-section h3 {
            font-size: 16px;
            color: #2c3e50;
            margin-bottom: 15px;
            text-align: center;
            text-transform: uppercase;
            background-color: #f8f9fa;
            padding: 10px;
            border-radius: 5px;
        }

        .studies-content {
            min-height: 200px;
            padding: 15px;
            border: 1px solid #dee2e6;
            border-radius: 5px;
        }

        .study-item {
            padding: 10px;
            margin-bottom: 10px;
            border-left: 3px solid #3498db;
            background-color: #f8f9fa;
        }

        .study-name {
            font-size: 13px;
            font-weight: bold;
            color: #2c3e50;
            margin-bottom: 5px;
        }

        .study-type {
            font-size: 10px;
            color: #666;
            text-transform: uppercase;
            display: inline-block;
            padding: 2px 8px;
            background-color: #e9ecef;
            border-radius: 3px;
            margin-bottom: 5px;
        }

        .study-instructions {
            font-size: 11px;
            color: #555;
            font-style: italic;
            margin-top: 5px;
        }

        .signature-section {
            margin-top: 50px;
            text-align: center;
        }

        .signature-line {
            width: 300px;
            border-top: 1px solid #333;
            margin: 0 auto 5px;
        }

        .footer {
            position: fixed;
            bottom: 20px;
            left: 20px;
            right: 20px;
            text-align: center;
            font-size: 10px;
            color: #666;
            border-top: 1px solid #dee2e6;
            padding-top: 10px;
        }

        .date-stamp {
            text-align: right;
            font-size: 11px;
            color: #666;
            margin-bottom: 20px;
        }

        .no-studies {
            text-align: center;
            color: #999;
            padding: 40px;
            font-style: italic;
        }
    </style>
</head>
<body>
    <!-- Header with Doctor Info -->
    <div class="header">
        <div class="doctor-info">
            <div class="doctor-name">
                @if($doctor)
                    {{ $doctor->professional_title ?? 'Dr.' }} {{ $doctor->first_name }} {{ $doctor->paternal_last_name }} {{ $doctor->maternal_last_name }}
                @else
                    Médico no disponible
                @endif
            </div>
            <div class="doctor-details">
                @if($doctor)
                    @if($doctor->specialty)
                        <strong>{{ $doctor->specialty }}</strong><br>
                    @endif
                    @if($doctor->professional_license)
                        Cédula Profesional: {{ $doctor->professional_license }}
                    @endif
                @endif
            </div>
        </div>
    </div>

    <!-- Date Stamp -->
    <div class="date-stamp">
        Fecha: {{ \Carbon\Carbon::parse($consultation->consulted_at)->timezone(config('app.timezone'))->format('d/m/Y H:i') }}
    </div>

    <!-- Patient Information -->
    <div class="patient-section">
        <h3>Datos del Paciente</h3>
        <div class="patient-grid">
            <div class="patient-field">
                <strong>Nombre:</strong>
                @if($patient)
                    {{ $patient->first_name }} {{ $patient->paternal_last_name }} {{ $patient->maternal_last_name }}
                @else
                    N/A
                @endif
            </div>
            <div class="patient-field">
                <strong>Edad:</strong>
                {{ $age ?? 'N/A' }} años
            </div>
            <div class="patient-field">
                <strong>Sexo:</strong>
                @if($patient)
                    {{ $patient->sex === 'M' ? 'Masculino' : 'Femenino' }}
                @else
                    N/A
                @endif
            </div>
            <div class="patient-field">
                <strong>Peso:</strong>
                {{ $consultation->weight_kg ? $consultation->weight_kg . ' kg' : 'N/A' }}
            </div>
        </div>
    </div>

    <!-- Diagnoses -->
    @if($consultation->diagnoses->count() > 0)
    <div class="diagnosis-section">
        <h3>Diagnóstico Presuntivo</h3>
        <ul class="diagnosis-list">
            @foreach($consultation->diagnoses as $diagnosis)
                <li>
                    <strong>{{ $diagnosis->code }}</strong> - {{ $diagnosis->description }}
                    @if($diagnosis->is_primary)
                        <em>(Principal)</em>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
    @endif

    <!-- Medical Orders -->
    <div class="studies-section">
        <h3>📋 Orden Médica</h3>
        <div class="studies-content">
            @if($consultation->orders && $consultation->orders->count() > 0)
                @foreach($consultation->orders as $order)
                    <div style="margin-bottom: 20px;">
                        <div style="background-color: #f8f9fa; padding: 5px 10px; border-radius: 3px; margin-bottom: 10px;">
                            <strong>Tipo:</strong> {{ $order->type }}
                        </div>
                        <div style="padding: 10px; border: 1px solid #dee2e6; border-radius: 5px;">
                            {{-- Solo formato: sin atributos que lean archivos locales ni scripts (OrderHtmlForPdf). --}}
                            {!! \App\Domain\Clinical\Services\Printing\OrderHtmlForPdf::clean($order->content) !!}
                        </div>
                        @if($order->notes)
                            <div style="margin-top: 10px; font-size: 11px; color: #666; font-style: italic;">
                                <strong>Notas:</strong> {{ $order->notes }}
                            </div>
                        @endif
                    </div>
                @endforeach
            @elseif($consultation->studyOrders && $consultation->studyOrders->count() > 0)
                <!-- Legacy study orders support -->
                @foreach($consultation->studyOrders as $study)
                    <div class="study-item">
                        <div class="study-type">{{ $study->type }}</div>
                        <div class="study-name">{{ $study->study_name }}</div>
                        @if($study->instructions)
                            <div class="study-instructions">
                                Indicaciones: {{ $study->instructions }}
                            </div>
                        @endif
                    </div>
                @endforeach
            @else
                <div class="no-studies">
                    No se generaron órdenes médicas en esta consulta.
                </div>
            @endif
        </div>
    </div>

    <!-- Signature -->
    <div class="signature-section">
        <div class="signature-line"></div>
        <div>
            @if($doctor)
                {{ $doctor->professional_title ?? 'Dr.' }} {{ $doctor->first_name }} {{ $doctor->paternal_last_name }}
            @endif
        </div>
        @if($doctor && $doctor->professional_license)
            <div style="font-size: 10px; color: #666;">
                Cédula: {{ $doctor->professional_license }}
            </div>
        @endif
    </div>

    <!-- Footer -->
    <div class="footer">
        {{-- Domicilio real del consultorio del médico que emite (Ajustes → Perfil); antes era un texto fijo de .env. --}}
        @php($issuer = $issuer ?? auth()->user())
        @if ($issuer?->consultory_address || $issuer?->consultory_phone)
        <div>
            <strong>Consultorio médico</strong><br>
            @if ($issuer->consultory_address)Dirección: {{ $issuer->consultory_address }}<br>@endif
            @if ($issuer->consultory_phone)Teléfono: {{ $issuer->consultory_phone }}@endif
        </div>
        @endif
        @include('clinical.pdf.partials.ai-legend')
    </div>
</body>
</html>
