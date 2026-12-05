<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Receta Médica - {{ $consultation->id }}</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Helvetica', 'Arial', sans-serif;
            font-size: 11px;
            color: #2c3e50;
            line-height: 1.6;
            padding: 30px;
            background-color: #ffffff;
        }

        /* Cabecera con Logo y Datos del Médico - Estilo Recibo */
        .header {
            display: table;
            width: 100%;
            margin-bottom: 25px;
            padding-bottom: 20px;
            border-bottom: 3px solid #0f172a;
        }

        .header-left {
            display: table-cell;
            width: 40%;
            vertical-align: middle;
        }

        .header-right {
            display: table-cell;
            width: 60%;
            vertical-align: middle;
            text-align: right;
        }

        .logo {
            max-width: 150px;
            max-height: 80px;
        }

        .company-name {
            font-size: 24px;
            font-weight: bold;
            color: #0f172a;
            margin-bottom: 5px;
        }

        .doctor-info {
            font-size: 11px;
            color: #7f8c8d;
            line-height: 1.8;
        }

        .doctor-info strong {
            color: #2c3e50;
        }

        .doctor-name {
            font-size: 18px;
            font-weight: bold;
            color: #0f172a;
            display: block;
            margin-bottom: 5px;
        }

        /* Caja de Meta Información */
        .meta-box {
            background-color: #f1f5f9;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 25px;
            font-size: 12px;
            border-left: 4px solid #0f172a;
        }

        .meta-row {
            margin-bottom: 8px;
        }

        .meta-row:last-child {
            margin-bottom: 0;
        }

        .meta-label {
            font-weight: bold;
            color: #0f172a;
        }

        /* Título de Sección */
        .section-title {
            font-size: 14px;
            font-weight: bold;
            color: #0f172a;
            margin-bottom: 15px;
            padding-bottom: 8px;
            border-bottom: 2px solid #e2e8f0;
        }

        /* Tabla de Medicamentos */
        .med-list {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
            margin-bottom: 30px;
        }

        .med-list thead {
            background-color: #0f172a;
            color: white;
        }

        .med-list th {
            padding: 12px 10px;
            text-align: left;
            font-size: 10px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .med-list td {
            padding: 12px 10px;
            border-bottom: 1px solid #e2e8f0;
            font-size: 11px;
            vertical-align: top;
        }

        .med-list tbody tr:nth-child(even) {
            background-color: #f8fafc;
        }

        .med-name {
            font-weight: bold;
            color: #0f172a;
            display: block;
            margin-bottom: 4px;
        }

        .med-note {
            color: #64748b;
            font-size: 10px;
            font-style: italic;
        }

        /* Sección de Diagnóstico */
        .diagnosis-section {
            margin-bottom: 25px;
            padding: 15px;
            background-color: #fef3c7;
            border-left: 4px solid #f59e0b;
            border-radius: 3px;
        }

        .diagnosis-title {
            font-weight: bold;
            color: #b45309;
            margin-bottom: 8px;
            font-size: 11px;
            text-transform: uppercase;
        }

        .diagnosis-content {
            color: #78350f;
            font-size: 12px;
            line-height: 1.6;
        }

        /* Sección de Firma */
        .signature-section {
            margin-top: 60px;
            text-align: center;
            page-break-inside: avoid;
        }

        .signature-img {
            max-width: 200px;
            max-height: 80px;
            margin: 0 auto 10px;
            display: block;
        }

        .signature-line {
            width: 300px;
            border-top: 2px solid #2c3e50;
            margin: 0 auto 10px;
            padding-top: 5px;
        }

        .signature-label {
            font-size: 11px;
            color: #7f8c8d;
            font-weight: bold;
        }

        .signature-doctor {
            font-size: 13px;
            color: #2c3e50;
            font-weight: 600;
            margin-bottom: 3px;
        }

        .signature-credentials {
            font-size: 10px;
            color: #95a5a6;
        }

        /* Pie de Página */
        .footer {
            margin-top: 60px;
            padding-top: 20px;
            border-top: 1px solid #e2e8f0;
            text-align: center;
        }

        .footer-text {
            font-size: 9px;
            color: #94a3b8;
            line-height: 1.8;
        }

        .footer-highlight {
            color: #0f172a;
            font-weight: bold;
        }

        /* Mensaje cuando no hay medicamentos */
        .no-meds {
            text-align: center;
            color: #94a3b8;
            padding: 30px;
            font-style: italic;
            background-color: #f8fafc;
            border-radius: 5px;
            margin-bottom: 30px;
        }

        /* Marca de Agua */
        .watermark {
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%) rotate(-45deg);
            font-size: 80px;
            color: rgba(15, 23, 42, 0.03);
            font-weight: bold;
            z-index: -1;
        }

        /* Marca de agua "VENCIDA" — visible, advierte que no es válida en farmacia */
        .watermark-expired {
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%) rotate(-25deg);
            font-size: 38px;
            color: rgba(185, 28, 28, 0.18);
            font-weight: 900;
            text-align: center;
            line-height: 1.2;
            letter-spacing: 1px;
            white-space: nowrap;
            z-index: 100;
            pointer-events: none;
        }

        /* COFEPRIS controlled-prescription banner */
        .cofepris-banner {
            margin-bottom: 18px;
            padding: 10px 14px;
            background-color: #fee2e2;
            border-left: 5px solid #b91c1c;
            border-radius: 3px;
            color: #7f1d1d;
            font-size: 11px;
        }

        .cofepris-banner strong {
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .page-break {
            page-break-after: always;
        }
    </style>
</head>
<body>
    @php
        $allGroups = (isset($prescriptionGroups) && count($prescriptionGroups) > 0)
            ? $prescriptionGroups
            : [[
                'group' => null,
                'label' => 'Receta médica',
                'is_controlled' => false,
                'items' => ($consultation->prescriptions ?? collect()),
            ]];
    @endphp

    @foreach($allGroups as $g)
    <!-- Marca de Agua -->
    @if(! empty($watermark ?? null))
        <div class="watermark-expired">{{ $watermark }}</div>
    @else
        <div class="watermark">EXCLIE</div>
    @endif

    <!-- Cabecera con Logo y Datos del Médico -->
    <div class="header">
        <div class="header-left">
            @if($doctor && $doctor->logo_path && file_exists(storage_path('app/public/' . $doctor->logo_path)))
                <img src="{{ storage_path('app/public/' . $doctor->logo_path) }}" class="logo" alt="Logo">
            @elseif(file_exists(public_path('images/logo.png')))
                <img src="{{ public_path('images/logo.png') }}" class="logo" alt="Logo">
            @else
                <div class="company-name">EXCLIE</div>
                <div style="font-size: 10px; color: #64748b;">Sistema Médico Profesional</div>
            @endif
        </div>
        <div class="header-right">
            <div class="doctor-info">
                <span class="doctor-name">
                    @if($doctor)
                        {{ $doctor->professional_title ?? 'Dr.' }} {{ $doctor->name }}
                    @else
                        Médico no disponible
                    @endif
                </span>
                @if($doctor)
                    @if($doctor->specialty)
                        <span>{{ $doctor->specialty }}</span><br>
                    @endif
                    @if($doctor->professional_license)
                        <span>Céd. Prof: {{ $doctor->professional_license }}</span><br>
                    @endif
                    @if($doctor->institution)
                        <span>{{ $doctor->institution }}</span>
                    @endif
                @endif
            </div>
        </div>
    </div>

    <!-- Caja de Meta Información -->
    <div class="meta-box">
        <div class="meta-row">
            <span class="meta-label">Paciente:</span>
            @if($patient)
                {{ $patient->first_name }} {{ $patient->paternal_last_name }} {{ $patient->maternal_last_name }}
            @else
                N/A
            @endif
            &nbsp;|&nbsp;
            <span class="meta-label">Edad:</span> {{ $age ?? 'N/A' }} años
            &nbsp;|&nbsp;
            <span class="meta-label">Fecha:</span> {{ $consultation->consulted_at ? \Carbon\Carbon::parse($consultation->consulted_at)->timezone(config('app.timezone'))->format('d/m/Y') : $consultation->created_at->timezone(config('app.timezone'))->format('d/m/Y') }}
            &nbsp;|&nbsp;
            <span class="meta-label">Folio:</span> #{{ $consultation->id }}
        </div>
        @if($consultation->diagnosis)
        <div class="meta-row" style="margin-top: 8px;">
            <span class="meta-label">Diagnóstico:</span> {{ $consultation->diagnosis }}
        </div>
        @endif
    </div>

    <!-- Diagnósticos -->
    @if($consultation->diagnoses && $consultation->diagnoses->count() > 0)
    <div class="diagnosis-section">
        <div class="diagnosis-title">Diagnósticos</div>
        <div class="diagnosis-content">
            @foreach($consultation->diagnoses as $diagnosis)
                <div style="margin-bottom: 5px;">
                    @if($diagnosis->code_system !== 'custom')
                        <strong>{{ $diagnosis->code }}</strong> - {{ $diagnosis->description }}
                    @else
                        {{ $diagnosis->description }}
                    @endif
                    @if($diagnosis->is_primary)
                        <span style="color: #dc2626; font-weight: bold;"> (Principal)</span>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
    @endif

    <!-- Prescripción Médica -->
    <div class="section-title">Prescripción Médica</div>

    @if($g['items']->count() > 0)
    <table class="med-list">
        <thead>
            <tr>
                <th style="width: 35%;">Medicamento</th>
                <th style="width: 20%;">Dosis</th>
                <th style="width: 20%;">Frecuencia</th>
                <th style="width: 25%;">Duración</th>
            </tr>
        </thead>
        <tbody>
            @foreach($g['items'] as $item)
            <tr>
                <td>
                    <span class="med-name">{{ $item->medication_name ?? $item->medication }}</span>
                    @if($item->route || $item->presentation)
                        <span class="med-note">{{ implode(' · ', array_filter([$item->route, $item->presentation])) }}</span>
                    @endif
                    @if($item->instructions ?? $item->notes)
                        <span class="med-note">{{ $item->instructions ?? $item->notes }}</span>
                    @endif
                </td>
                <td>{{ $item->dosage ?? 'N/A' }}</td>
                <td>{{ $item->frequency ?? 'N/A' }}</td>
                <td>{{ $item->duration ?? 'N/A' }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>
    @else
    <div class="no-meds">
        No se prescribieron medicamentos en esta consulta.
    </div>
    @endif
    @include('clinical.pdf.partials.control-notice', ['aviso' => $g['aviso_control'] ?? null])

    <!-- Sección de Firma -->
    <div class="signature-section">
        @if($doctor && $doctor->signature_path && file_exists(storage_path('app/public/' . $doctor->signature_path)))
            <img src="{{ storage_path('app/public/' . $doctor->signature_path) }}" class="signature-img" alt="Firma">
        @else
            <div class="signature-line"></div>
        @endif
        <div class="signature-label">Firma del Médico</div>
        @if($doctor)
            <div class="signature-doctor">{{ $doctor->professional_title ?? 'Dr.' }} {{ $doctor->name }}</div>
            @if($doctor->professional_license)
                <div class="signature-credentials">Céd. Prof: {{ $doctor->professional_license }}</div>
            @endif
        @endif
    </div>

    <!-- Pie de Página -->
    <div class="footer">
        <div class="footer-text">
            <strong>Documento generado el {{ now()->format('d/m/Y H:i') }}</strong><br>
            Esta receta médica es un <span class="footer-highlight">documento válido</span> para la dispensación de medicamentos.<br>
            Para cualquier aclaración, favor de contactar al médico emisor.<br>
            @include('clinical.pdf.partials.ai-legend')
            <br>
            <span style="font-size: 8px;">Powered by <strong>EXCLIE</strong> - Sistema de Gestión Médica</span>
        </div>
    </div>

    @if(! $loop->last)
    <div class="page-break"></div>
    @endif
    @endforeach
</body>
</html>
