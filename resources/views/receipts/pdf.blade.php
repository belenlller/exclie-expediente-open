<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Recibo de Honorarios - {{ $receipt->folio }}</title>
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

        /* Cabecera con Logo y Datos del Médico */
        .header {
            display: table;
            width: 100%;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 3px solid #3498db;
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
            max-width: 120px;
            max-height: 80px;
        }

        .company-name {
            font-size: 20px;
            font-weight: bold;
            color: #3498db;
            margin-bottom: 5px;
        }

        .doctor-info {
            font-size: 10px;
            color: #7f8c8d;
            line-height: 1.8;
        }

        .doctor-info strong {
            color: #2c3e50;
        }

        /* Datos del Recibo */
        .receipt-info {
            background-color: #ecf0f1;
            padding: 20px;
            margin-bottom: 25px;
            border-radius: 5px;
            border-left: 4px solid #3498db;
        }

        .receipt-info-grid {
            display: table;
            width: 100%;
        }

        .receipt-info-col {
            display: table-cell;
            width: 50%;
            padding: 5px 10px;
        }

        .info-label {
            font-size: 9px;
            color: #7f8c8d;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-weight: bold;
            display: block;
            margin-bottom: 3px;
        }

        .info-value {
            font-size: 12px;
            color: #2c3e50;
            font-weight: 600;
        }

        .folio-badge {
            background-color: #3498db;
            color: white;
            padding: 5px 15px;
            border-radius: 3px;
            font-weight: bold;
            font-size: 14px;
            display: inline-block;
        }

        /* Sección de Paciente */
        .patient-section {
            margin-bottom: 25px;
        }

        .section-title {
            font-size: 12px;
            font-weight: bold;
            color: #2c3e50;
            margin-bottom: 10px;
            padding-bottom: 5px;
            border-bottom: 2px solid #ecf0f1;
        }

        /* Tabla de Conceptos */
        .concepts-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 25px;
        }

        .concepts-table thead {
            background-color: #34495e;
            color: white;
        }

        .concepts-table th {
            padding: 12px 10px;
            text-align: left;
            font-size: 10px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .concepts-table td {
            padding: 12px 10px;
            border-bottom: 1px solid #ecf0f1;
            font-size: 11px;
        }

        .concepts-table tbody tr:nth-child(even) {
            background-color: #f8f9fa;
        }

        .concepts-table tbody tr:hover {
            background-color: #e8f4f8;
        }

        .text-right {
            text-align: right;
        }

        .text-center {
            text-align: center;
        }

        .qty-badge {
            background-color: #95a5a6;
            color: white;
            padding: 3px 10px;
            border-radius: 3px;
            font-weight: bold;
            display: inline-block;
        }

        /* Sección de Totales */
        .totals-section {
            margin-top: 20px;
            padding-top: 20px;
            border-top: 3px solid #3498db;
        }

        .total-row {
            text-align: right;
            margin-bottom: 10px;
        }

        .total-label {
            font-size: 14px;
            color: #7f8c8d;
            font-weight: 600;
        }

        .total-amount {
            font-size: 24px;
            font-weight: bold;
            color: #27ae60;
            margin-top: 5px;
        }

        /* Notas */
        .notes-section {
            margin-top: 25px;
            padding: 15px;
            background-color: #fff9e6;
            border-left: 4px solid #f39c12;
            border-radius: 3px;
        }

        .notes-title {
            font-weight: bold;
            color: #e67e22;
            margin-bottom: 8px;
            font-size: 11px;
            text-transform: uppercase;
        }

        .notes-content {
            color: #7f8c8d;
            font-size: 10px;
            line-height: 1.6;
        }

        /* Firma */
        .signature-section {
            margin-top: 50px;
            text-align: center;
        }

        .signature-line {
            width: 300px;
            border-top: 2px solid #2c3e50;
            margin: 0 auto 10px;
            padding-top: 5px;
        }

        .signature-label {
            font-size: 10px;
            color: #7f8c8d;
            font-weight: bold;
        }

        /* Pie de Página */
        .footer {
            margin-top: 60px;
            padding-top: 20px;
            border-top: 1px solid #ecf0f1;
            text-align: center;
        }

        .footer-text {
            font-size: 9px;
            color: #95a5a6;
            line-height: 1.8;
        }

        .footer-highlight {
            color: #3498db;
            font-weight: bold;
        }

        /* Marca de Agua */
        .watermark {
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%) rotate(-45deg);
            font-size: 80px;
            color: rgba(52, 152, 219, 0.05);
            font-weight: bold;
            z-index: -1;
        }
    </style>
</head>
<body>
    <!-- Marca de Agua -->
    <div class="watermark">EXCLIE</div>

    <!-- Cabecera -->
    <div class="header">
        <div class="header-left">
            @if($doctor->logo_path && file_exists(storage_path('app/public/' . $doctor->logo_path)))
                <img src="{{ storage_path('app/public/' . $doctor->logo_path) }}" class="logo" alt="Logo">
            @elseif(file_exists(public_path('images/logo.png')))
                <img src="{{ public_path('images/logo.png') }}" class="logo" alt="Logo">
            @else
                <div class="company-name">EXCLIE</div>
                <div style="font-size: 10px; color: #7f8c8d;">Sistema Médico Profesional</div>
            @endif
        </div>
        <div class="header-right">
            <div class="doctor-info">
                <strong style="font-size: 14px; color: #2c3e50;">{{ $doctor->name }}</strong><br>
                @if(isset($doctor->professional_license))
                    <strong>Cédula Profesional:</strong> {{ $doctor->professional_license }}<br>
                @endif
                @if(isset($doctor->specialty))
                    <strong>Especialidad:</strong> {{ $doctor->specialty }}<br>
                @endif
                @if(isset($doctor->phone))
                    <strong>Tel:</strong> {{ $doctor->phone }}<br>
                @endif
                @if(isset($doctor->email))
                    <strong>Email:</strong> {{ $doctor->email }}
                @endif
            </div>
        </div>
    </div>

    <!-- Datos del Recibo -->
    <div class="receipt-info">
        <div class="receipt-info-grid">
            <div class="receipt-info-col">
                <span class="info-label">Folio</span>
                <span class="folio-badge">{{ $receipt->folio }}</span>
            </div>
            <div class="receipt-info-col" style="text-align: right;">
                <span class="info-label">Fecha de Emisión</span>
                <div class="info-value">{{ $receipt->issued_at->format('d/m/Y') }}</div>
                <span class="info-label" style="margin-top: 8px;">Forma de Pago</span>
                <div class="info-value">{{ $receipt->payment_method ?? 'No especificado' }}</div>
            </div>
        </div>
    </div>

    <!-- Datos del Paciente -->
    <div class="patient-section">
        <div class="section-title">DATOS DEL PACIENTE</div>
        <div style="padding: 10px 0;">
            <strong style="font-size: 13px; color: #2c3e50;">
                {{ $receipt->patient->first_name }}
                {{ $receipt->patient->paternal_last_name }}
                {{ $receipt->patient->maternal_last_name ?? '' }}
            </strong>
        </div>
    </div>

    <!-- Tabla de Conceptos -->
    <div class="section-title">DETALLE DE SERVICIOS</div>
    <table class="concepts-table">
        <thead>
            <tr>
                <th style="width: 50%;">Descripción</th>
                <th class="text-center" style="width: 12%;">Cant.</th>
                <th class="text-right" style="width: 19%;">Precio Unit.</th>
                <th class="text-right" style="width: 19%;">Importe</th>
            </tr>
        </thead>
        <tbody>
            @foreach($receipt->items as $item)
            <tr>
                <td>{{ $item->description }}</td>
                <td class="text-center">
                    <span class="qty-badge">{{ $item->quantity }}</span>
                </td>
                <td class="text-right">${{ number_format($item->unit_price, 2) }}</td>
                <td class="text-right" style="font-weight: 600; color: #27ae60;">
                    ${{ number_format($item->subtotal, 2) }}
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <!-- Totales -->
    <div class="totals-section">
        <div class="total-row">
            <span class="total-label">TOTAL A PAGAR:</span>
        </div>
        <div class="total-row">
            <span class="total-amount">${{ number_format($receipt->total_amount, 2) }} MXN</span>
        </div>
    </div>

    <!-- Notas -->
    @if($receipt->notes)
    <div class="notes-section">
        <div class="notes-title">Notas Adicionales</div>
        <div class="notes-content">{{ $receipt->notes }}</div>
    </div>
    @endif

    <!-- Firma -->
    <div class="signature-section">
        @if($doctor->signature_path && file_exists(storage_path('app/public/' . $doctor->signature_path)))
            <img src="{{ storage_path('app/public/' . $doctor->signature_path) }}" style="max-width: 200px; max-height: 80px; margin: 0 auto 10px;" alt="Firma">
        @else
            <div class="signature-line"></div>
        @endif
        <div class="signature-label">Firma del Médico</div>
    </div>

    <!-- Pie de Página -->
    <div class="footer">
        <div class="footer-text">
            <strong>Documento generado el {{ now()->format('d/m/Y H:i') }}</strong><br>
            Este documento es un <span class="footer-highlight">comprobante válido</span> de servicios médicos profesionales.<br>
            Para cualquier aclaración, favor de contactar al médico emisor.<br>
            <br>
            <span style="font-size: 8px;">Powered by <strong>EXCLIE</strong> - Sistema de Gestión Médica</span>
        </div>
    </div>
</body>
</html>
