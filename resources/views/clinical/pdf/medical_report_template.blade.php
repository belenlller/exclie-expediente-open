<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Informe Médico - {{ $consultation->id }}</title>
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
            width: 612px; /* Letter width at 72 DPI */
            height: 792px; /* Letter height at 72 DPI */
            position: relative;
            overflow: hidden;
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
    </style>
</head>
<body>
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
                    // Campos específicos para informes de aseguradoras
                    case 'diagnosis_list':
                        // Se maneja como bloque especial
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
                    // Campos de datos externos (burocracia)
                    case 'policy_number':
                        $value = $reportData['policy_number'] ?? 'N/A';
                        break;
                    case 'claim_id':
                        $value = $reportData['claim_id'] ?? 'N/A';
                        break;
                    case 'accident_date':
                        $value = $reportData['accident_date']
                            ? \Carbon\Carbon::parse($reportData['accident_date'])->format('d/m/Y')
                            : 'N/A';
                        break;
                    case 'additional_observations':
                        $value = $reportData['additional_observations'] ?? '';
                        break;
                }
            @endphp

            @if($fieldKey === 'diagnosis_list')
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
                        {{ strtoupper(implode(', ', $diagnoses)) }}
                    @else
                        <em>Sin diagnósticos registrados</em>
                    @endif
                </div>
            @elseif($fieldKey === 'subjective')
                <!-- Subjective Block (SOAP) -->
                <div class="field field-block" style="
                    left: {{ $fieldConfig['x'] }}px;
                    top: {{ $fieldConfig['y'] }}px;
                    width: {{ $fieldConfig['width'] ?? 400 }}px;
                    height: {{ $fieldConfig['height'] ?? 200 }}px;
                    font-size: {{ $fieldConfig['fontSize'] ?? 11 }}px;
                    font-weight: {{ $fieldConfig['fontWeight'] ?? 'normal' }};
                    color: {{ $fieldConfig['color'] ?? '#000000' }};
                    text-transform: uppercase;
                    overflow: hidden;
                ">{{ $consultation->subjective ?? '' }}</div>
            @elseif($fieldKey === 'objective')
                <!-- Objective Block (SOAP) -->
                <div class="field field-block" style="
                    left: {{ $fieldConfig['x'] }}px;
                    top: {{ $fieldConfig['y'] }}px;
                    width: {{ $fieldConfig['width'] ?? 400 }}px;
                    height: {{ $fieldConfig['height'] ?? 200 }}px;
                    font-size: {{ $fieldConfig['fontSize'] ?? 11 }}px;
                    font-weight: {{ $fieldConfig['fontWeight'] ?? 'normal' }};
                    color: {{ $fieldConfig['color'] ?? '#000000' }};
                    text-transform: uppercase;
                    overflow: hidden;
                ">{{ $consultation->objective ?? '' }}</div>
            @elseif($fieldKey === 'assessment')
                <!-- Assessment Block (SOAP) -->
                <div class="field field-block" style="
                    left: {{ $fieldConfig['x'] }}px;
                    top: {{ $fieldConfig['y'] }}px;
                    width: {{ $fieldConfig['width'] ?? 400 }}px;
                    height: {{ $fieldConfig['height'] ?? 200 }}px;
                    font-size: {{ $fieldConfig['fontSize'] ?? 11 }}px;
                    font-weight: {{ $fieldConfig['fontWeight'] ?? 'normal' }};
                    color: {{ $fieldConfig['color'] ?? '#000000' }};
                    text-transform: uppercase;
                    overflow: hidden;
                ">{{ $consultation->assessment ?? '' }}</div>
            @elseif($fieldKey === 'plan')
                <!-- Plan Block (SOAP) -->
                <div class="field field-block" style="
                    left: {{ $fieldConfig['x'] }}px;
                    top: {{ $fieldConfig['y'] }}px;
                    width: {{ $fieldConfig['width'] ?? 400 }}px;
                    height: {{ $fieldConfig['height'] ?? 200 }}px;
                    font-size: {{ $fieldConfig['fontSize'] ?? 11 }}px;
                    font-weight: {{ $fieldConfig['fontWeight'] ?? 'normal' }};
                    color: {{ $fieldConfig['color'] ?? '#000000' }};
                    text-transform: uppercase;
                    overflow: hidden;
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
</body>
</html>
