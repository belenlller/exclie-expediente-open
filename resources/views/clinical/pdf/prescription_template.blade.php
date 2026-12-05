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
            font-size: 12px;
            color: #000;
            line-height: 1.4;
            margin: 0;
            padding: 0;
        }

        .page {
            width: 612px;
            height: 792px;
            position: relative;
            overflow: hidden;
            page-break-after: always;
        }

        .page:last-child {
            page-break-after: auto;
        }

        /* COFEPRIS controlled-prescription banner — small floating tag */
        .cofepris-tag {
            position: absolute;
            top: 6px;
            left: 50%;
            transform: translateX(-50%);
            padding: 4px 10px;
            background: #fee2e2;
            border: 1px solid #b91c1c;
            color: #7f1d1d;
            font-size: 10px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            z-index: 100;
        }

        /* Background image */
        .background {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: -1;
        }

        .background img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        /* Dynamic elements container */
        .content {
            position: relative;
            width: 100%;
            height: 100%;
        }

        /* Dynamic field styling */
        .field {
            position: absolute;
            white-space: pre-wrap;
            word-wrap: break-word;
        }

        .field-text {
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .field-block {
            white-space: pre-wrap;
        }

        /* Prescriptions table styling */
        .prescriptions-list {
            width: 100%;
        }

        .prescription-item {
            margin-bottom: 8px;
            padding-bottom: 8px;
            border-bottom: 1px dotted #ccc;
        }

        .prescription-item:last-child {
            border-bottom: none;
        }

        .medication-name {
            font-weight: bold;
        }

        .medication-details {
            font-size: 10px;
            color: #333;
            margin-top: 2px;
        }

        /* Signature image */
        .signature-img {
            max-width: 100%;
            max-height: 60px;
        }

        /* Logo image */
        .logo-img {
            max-width: 100%;
            max-height: 80px;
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

    @if(! empty($watermark ?? null))
        <div class="watermark-expired">{{ $watermark }}</div>
    @endif

    @foreach($allGroups as $g)
    <div class="page">
        <!-- Background Image (if enabled) -->
        @if($withBackground && $template->background_image_path)
        <div class="background">
            <img src="{{ storage_path('app/public/' . $template->background_image_path) }}" alt="Background">
        </div>
        @endif

    <!-- Dynamic Content -->
    <div class="content">
        @foreach($template->layout_data as $fieldKey => $fieldConfig)
            @php
                $value = '';
                $isImage = false;

                switch($fieldKey) {
                    case 'patient_name':
                        $value = $patient ? $patient->first_name . ' ' . $patient->paternal_last_name . ' ' . $patient->maternal_last_name : 'N/A';
                        break;
                    case 'patient_age':
                        $value = $age ?? 'N/A';
                        break;
                    case 'patient_sex':
                        $value = $patient ? ($patient->sex === 'M' ? 'Masculino' : 'Femenino') : 'N/A';
                        break;
                    case 'current_date':
                        $value = $consultation->consulted_at
                            ? \Carbon\Carbon::parse($consultation->consulted_at)->timezone(config('app.timezone'))->format('d/m/Y')
                            : $consultation->created_at->timezone(config('app.timezone'))->format('d/m/Y');
                        break;
                    case 'consultation_folio':
                        $value = '#' . $consultation->id;
                        break;
                    case 'diagnosis':
                        if ($consultation->diagnoses && $consultation->diagnoses->count() > 0) {
                            $diagParts = [];
                            foreach ($consultation->diagnoses as $diag) {
                                $diagParts[] = $diag->code_system === 'custom'
                                    ? $diag->description
                                    : $diag->code . ' - ' . $diag->description;
                            }
                            $value = implode(', ', $diagParts);
                        } else {
                            $value = 'Sin diagnóstico registrado';
                        }
                        break;
                    case 'prescriptions':
                        // Special handling for prescriptions list
                        break;
                    case 'doctor_name':
                        $value = $doctor ? ($doctor->professional_title ?? 'Dr.') . ' ' . $doctor->name : 'N/A';
                        break;
                    case 'doctor_license':
                        $value = $doctor->professional_license ?? 'N/A';
                        break;
                    case 'doctor_specialty':
                        $value = $doctor->specialty ?? 'Medicina General';
                        break;
                    case 'doctor_university':
                        $value = $doctor->institution ?? '';
                        break;
                    case 'doctor_signature':
                        $isImage = true;
                        break;
                    case 'doctor_logo':
                        $isImage = true;
                        break;
                    // Campos para informes de aseguradoras (basados en legacy)
                    case 'diagnosis_list':
                        // Lista de diagnósticos CIE-10 - se maneja como bloque especial
                        break;
                    case 'subjective':
                        $value = $consultation->subjective ?? '';
                        break;
                    case 'objective':
                        $value = $consultation->objective ?? '';
                        break;
                    case 'assessment':
                        $value = $consultation->assessment ?? '';
                        break;
                    case 'plan':
                        $value = $consultation->plan ?? '';
                        break;
                    case 'age_full':
                        $value = ($age ?? 'N/A') . ' AÑOS';
                        break;
                    case 'sex_full':
                        $value = $patient ? ($patient->sex === 'M' ? 'MASCULINO' : 'FEMENINO') : 'N/A';
                        break;
                    case 'date_long':
                        $date = $consultation->consulted_at
                            ? \Carbon\Carbon::parse($consultation->consulted_at)->timezone(config('app.timezone'))
                            : $consultation->created_at->timezone(config('app.timezone'));
                        $value = strtoupper($date->locale('es')->isoFormat('D [de] MMMM [de] YYYY'));
                        break;
                    case 'patient_full_info':
                        $sexFull = $patient ? ($patient->sex === 'M' ? 'MASCULINO' : 'FEMENINO') : 'N/A';
                        $ageFull = ($age ?? 'N/A') . ' AÑOS';
                        $value = $sexFull . ' de ' . $ageFull;
                        break;
                }
            @endphp

            @if($fieldKey === 'prescriptions')
                <!-- Prescriptions Block -->
                <div class="field field-block" style="
                    left: {{ $fieldConfig['x'] }}px;
                    top: {{ $fieldConfig['y'] }}px;
                    width: {{ $fieldConfig['width'] ?? 400 }}px;
                    font-size: {{ $fieldConfig['fontSize'] ?? 11 }}px;
                    font-weight: {{ $fieldConfig['fontWeight'] ?? 'normal' }};
                    color: {{ $fieldConfig['color'] ?? '#000000' }};
                ">
                    @if($g['items']->count() > 0)
                        <div class="prescriptions-list">
                            @foreach($g['items'] as $prescription)
                                <div class="prescription-item">
                                    <div class="medication-name">{{ $prescription->medication_name ?? $prescription->medication }}</div>
                                    <div class="medication-details">
                                        @if($prescription->route || $prescription->presentation)
                                            <span>{{ implode(' · ', array_filter([$prescription->route, $prescription->presentation])) }}</span> |
                                        @endif
                                        @if($prescription->dosage)
                                            <span>Dosis: {{ $prescription->dosage }}</span>
                                        @endif
                                        @if($prescription->frequency)
                                            <span> | Frecuencia: {{ $prescription->frequency }}</span>
                                        @endif
                                        @if($prescription->duration)
                                            <span> | Duración: {{ $prescription->duration }}</span>
                                        @endif
                                        @if($prescription->instructions ?? $prescription->notes)
                                            <br><span>{{ $prescription->instructions ?? $prescription->notes }}</span>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <em>No se prescribieron medicamentos</em>
                    @endif
                    @include('clinical.pdf.partials.control-notice', ['aviso' => $g['aviso_control'] ?? null])
                </div>
            @elseif($fieldKey === 'diagnosis_list')
                <!-- Diagnosis List Block (for insurance reports) -->
                <div class="field field-block" style="
                    left: {{ $fieldConfig['x'] }}px;
                    top: {{ $fieldConfig['y'] }}px;
                    width: {{ $fieldConfig['width'] ?? 400 }}px;
                    font-size: {{ $fieldConfig['fontSize'] ?? 11 }}px;
                    font-weight: {{ $fieldConfig['fontWeight'] ?? 'normal' }};
                    color: {{ $fieldConfig['color'] ?? '#000000' }};
                ">
                    @php
                        $diagnoses = [];
                        if ($consultation->diagnoses && $consultation->diagnoses->count() > 0) {
                            foreach ($consultation->diagnoses as $diag) {
                                $diagnoses[] = $diag->code_system === 'custom'
                                    ? $diag->description
                                    : $diag->code . ' - ' . $diag->description;
                            }
                        }
                    @endphp
                    @if(count($diagnoses) > 0)
                        {{ implode(', ', $diagnoses) }}
                    @else
                        <em>Sin diagnósticos registrados</em>
                    @endif
                </div>
            @elseif($fieldKey === 'studies_list')
                <!-- Studies/Orders Block -->
                <div class="field field-block" style="
                    left: {{ $fieldConfig['x'] }}px;
                    top: {{ $fieldConfig['y'] }}px;
                    width: {{ $fieldConfig['width'] ?? 400 }}px;
                    font-size: {{ $fieldConfig['fontSize'] ?? 11 }}px;
                    font-weight: {{ $fieldConfig['fontWeight'] ?? 'normal' }};
                    color: {{ $fieldConfig['color'] ?? '#000000' }};
                ">
                    @php
                        $hasOrders = $consultation->orders && $consultation->orders->count() > 0;
                        $hasStudyOrders = $consultation->studyOrders && $consultation->studyOrders->count() > 0;
                    @endphp
                    @if($hasOrders)
                        @foreach($consultation->orders as $order)
                            <div style="margin-bottom: 8px; padding-bottom: 8px; border-bottom: 1px dotted #ccc;">
                                <div style="font-weight: bold;">{{ $order->type }}</div>
                                {{-- Mismo formato que antes (párrafos y saltos), sin atributos que lean archivos locales (OrderHtmlForPdf). --}}
                                <div style="margin-top: 2px;">{!! \App\Domain\Clinical\Services\Printing\OrderHtmlForPdf::clean($order->content, ['p', 'br']) !!}</div>
                                @if($order->notes)
                                    <div style="font-size: 10px; color: #555; margin-top: 2px; font-style: italic;">{{ $order->notes }}</div>
                                @endif
                            </div>
                        @endforeach
                    @elseif($hasStudyOrders)
                        @foreach($consultation->studyOrders as $study)
                            <div style="margin-bottom: 8px; padding-bottom: 8px; border-bottom: 1px dotted #ccc;">
                                @if($study->type)
                                    <div style="font-size: 10px; text-transform: uppercase; color: #666;">{{ $study->type }}</div>
                                @endif
                                <div style="font-weight: bold;">{{ $study->study_name ?? $study->test_name ?? '' }}</div>
                                @if($study->instructions)
                                    <div style="font-size: 10px; color: #555; font-style: italic;">{{ $study->instructions }}</div>
                                @endif
                            </div>
                        @endforeach
                    @else
                        <em>No se generaron ordenes en esta consulta</em>
                    @endif
                </div>
            @elseif($fieldKey === 'subjective')
                <!-- Subjective Block (SOAP) -->
                <div class="field field-block" style="
                    left: {{ $fieldConfig['x'] }}px;
                    top: {{ $fieldConfig['y'] }}px;
                    width: {{ $fieldConfig['width'] ?? 400 }}px;
                    font-size: {{ $fieldConfig['fontSize'] ?? 11 }}px;
                    font-weight: {{ $fieldConfig['fontWeight'] ?? 'normal' }};
                    color: {{ $fieldConfig['color'] ?? '#000000' }};
                    text-transform: uppercase;
                ">{{ $consultation->subjective ?? '' }}</div>
            @elseif($fieldKey === 'objective')
                <!-- Objective Block (SOAP) -->
                <div class="field field-block" style="
                    left: {{ $fieldConfig['x'] }}px;
                    top: {{ $fieldConfig['y'] }}px;
                    width: {{ $fieldConfig['width'] ?? 400 }}px;
                    font-size: {{ $fieldConfig['fontSize'] ?? 11 }}px;
                    font-weight: {{ $fieldConfig['fontWeight'] ?? 'normal' }};
                    color: {{ $fieldConfig['color'] ?? '#000000' }};
                    text-transform: uppercase;
                ">{{ $consultation->objective ?? '' }}</div>
            @elseif($fieldKey === 'assessment')
                <!-- Assessment Block (SOAP) -->
                <div class="field field-block" style="
                    left: {{ $fieldConfig['x'] }}px;
                    top: {{ $fieldConfig['y'] }}px;
                    width: {{ $fieldConfig['width'] ?? 400 }}px;
                    font-size: {{ $fieldConfig['fontSize'] ?? 11 }}px;
                    font-weight: {{ $fieldConfig['fontWeight'] ?? 'normal' }};
                    color: {{ $fieldConfig['color'] ?? '#000000' }};
                    text-transform: uppercase;
                ">{{ $consultation->assessment ?? '' }}</div>
            @elseif($fieldKey === 'plan')
                <!-- Plan Block (SOAP) -->
                <div class="field field-block" style="
                    left: {{ $fieldConfig['x'] }}px;
                    top: {{ $fieldConfig['y'] }}px;
                    width: {{ $fieldConfig['width'] ?? 400 }}px;
                    font-size: {{ $fieldConfig['fontSize'] ?? 11 }}px;
                    font-weight: {{ $fieldConfig['fontWeight'] ?? 'normal' }};
                    color: {{ $fieldConfig['color'] ?? '#000000' }};
                    text-transform: uppercase;
                ">{{ $consultation->plan ?? '' }}</div>
            @elseif($isImage && $fieldKey === 'doctor_signature')
                <!-- Signature Image -->
                @if($doctor && $doctor->signature_path && file_exists(storage_path('app/public/' . $doctor->signature_path)))
                    <div class="field" style="
                        left: {{ $fieldConfig['x'] }}px;
                        top: {{ $fieldConfig['y'] }}px;
                        width: {{ $fieldConfig['width'] ?? 150 }}px;
                    ">
                        <img src="{{ storage_path('app/public/' . $doctor->signature_path) }}" class="signature-img" alt="Firma">
                    </div>
                @endif
            @elseif($isImage && $fieldKey === 'doctor_logo')
                <!-- Logo Image -->
                @if($doctor && $doctor->logo_path && file_exists(storage_path('app/public/' . $doctor->logo_path)))
                    <div class="field" style="
                        left: {{ $fieldConfig['x'] }}px;
                        top: {{ $fieldConfig['y'] }}px;
                        width: {{ $fieldConfig['width'] ?? 150 }}px;
                    ">
                        <img src="{{ storage_path('app/public/' . $doctor->logo_path) }}" class="logo-img" alt="Logo">
                    </div>
                @endif
            @else
                <!-- Regular Text Field -->
                <div class="field field-text" style="
                    left: {{ $fieldConfig['x'] }}px;
                    top: {{ $fieldConfig['y'] }}px;
                    width: {{ $fieldConfig['width'] ?? 200 }}px;
                    font-size: {{ $fieldConfig['fontSize'] ?? 12 }}px;
                    font-weight: {{ $fieldConfig['fontWeight'] ?? 'normal' }};
                    color: {{ $fieldConfig['color'] ?? '#000000' }};
                ">
                    {{ $value }}
                </div>
            @endif
        @endforeach
    </div>
    @include('clinical.pdf.partials.ai-legend', ['style' => 'position: absolute; left: 12px; bottom: 4px; font-size: 7px; color: #777;'])
    </div>
    @endforeach
</body>
</html>
