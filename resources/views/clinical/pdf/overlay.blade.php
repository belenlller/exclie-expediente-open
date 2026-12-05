{{-- Plantilla "solo texto" para hoja pre-impresa: tamaño exacto y coordenadas en puntos.
     $pages: OverlayPrintLayout::pages() · $template: PrescriptionTemplate · $calibration: bool --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>{{ $title ?? 'Impresión' }}</title>
    <style>
        @php [, , $pageW, $pageH] = $template->paperBox(); @endphp
        @page { size: {{ $pageW }}pt {{ $pageH }}pt; margin: 0; }
        * { margin: 0; padding: 0; }
        body { font-family: Helvetica, Arial, sans-serif; color: #000; }
        .page {
            position: relative;
            width: {{ $pageW }}pt;
            height: {{ $pageH }}pt;
            overflow: hidden;
            page-break-after: always;
        }
        .page.last { page-break-after: auto; }
        {{-- Giro para la impresora: la hoja va de pie y el texto se gira adentro con origen en la esquina. --}}
        .sheet { position: absolute; left: 0; top: 0; width: {{ $template->paper_width_pt }}pt; height: {{ $template->paper_height_pt }}pt; transform-origin: 0 0; }
        .ln { position: absolute; white-space: nowrap; overflow: hidden; }
        .grid-v { position: absolute; top: 0; width: 0; border-left: 0.4pt solid #b0b0b0; }
        .grid-h { position: absolute; left: 0; height: 0; border-top: 0.4pt solid #b0b0b0; }
        .grid-lbl { position: absolute; font-size: 5pt; color: #808080; }
        .box { position: absolute; border: 0.6pt dashed #d00; }
        .box-lbl { position: absolute; font-size: 5pt; color: #d00; }
    </style>
</head>
<body>
@php
    $ox = (float) $template->offset_x_pt;
    $oy = (float) $template->offset_y_pt;
    $W = (float) $template->paper_width_pt;
    $H = (float) $template->paper_height_pt;
    // 90 = a la derecha: la parte de arriba del texto queda en el lado derecho de la hoja de pie.
    $sheetTransform = match ($template->printRotation()) {
        90 => "translate({$H}pt, 0pt) rotate(90deg)",
        270 => "translate(0pt, {$W}pt) rotate(-90deg)",
        default => null,
    };
@endphp
@foreach($pages as $i => $lines)
    <div class="page {{ $loop->last ? 'last' : '' }}">
        @if($sheetTransform)<div class="sheet" style="transform: {{ $sheetTransform }};">@endif
        @if(! empty($calibration))
            @for($gx = 36; $gx < $W; $gx += 36)
                <div class="grid-v" style="left: {{ $gx }}pt; height: {{ $H }}pt;"></div>
                <div class="grid-lbl" style="left: {{ $gx + 1 }}pt; top: 1pt;">{{ $gx }}</div>
            @endfor
            @for($gy = 36; $gy < $H; $gy += 36)
                <div class="grid-h" style="top: {{ $gy }}pt; width: {{ $W }}pt;"></div>
                <div class="grid-lbl" style="left: 1pt; top: {{ $gy + 1 }}pt;">{{ $gy }}</div>
            @endfor
            @foreach(($template->layout_data ?? []) as $key => $cfg)
                @php
                    $fs = (float) ($cfg['fontSize'] ?? 10);
                    $bh = isset($cfg['rows']) && $cfg['rows']
                        ? (max($cfg['rows']) - min($cfg['rows'])) + $fs * (float) ($cfg['lineHeight'] ?? 1.2)
                        : (float) ($cfg['height'] ?? $fs * (float) ($cfg['lineHeight'] ?? 1.2));
                    $by = isset($cfg['rows']) && $cfg['rows'] ? min($cfg['rows']) : (float) $cfg['y'];
                @endphp
                <div class="box" style="left: {{ $cfg['x'] + $ox }}pt; top: {{ $by + $oy }}pt; width: {{ $cfg['width'] }}pt; height: {{ $bh }}pt;"></div>
                <div class="box-lbl" style="left: {{ $cfg['x'] + $ox }}pt; top: {{ $by + $oy - 6 }}pt;">{{ $key }}</div>
            @endforeach
        @endif

        @foreach($lines as $ln)
            <div class="ln" style="left: {{ $ln['x'] + $ox }}pt; top: {{ $ln['y'] + $oy }}pt; width: {{ $ln['width'] }}pt; height: {{ $ln['height'] }}pt; line-height: {{ $ln['height'] }}pt; font-size: {{ $ln['fontSize'] }}pt; font-weight: {{ $ln['bold'] ? 'bold' : 'normal' }}; text-align: {{ $ln['align'] }};">{{ $ln['text'] }}</div>
        @endforeach
        @if($sheetTransform)</div>@endif
    </div>
@endforeach
</body>
</html>
