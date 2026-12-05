<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Receta médica</title>
    <style>
        @page { size: letter portrait; margin: 0; }
        html, body { margin: 0; padding: 0; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #000; }
        .page { position: relative; width: 816px; height: 1056px; overflow: hidden; }
        .tile-icon, .fa, .ui-draggable-handle, i.fa { display: none !important; }
        ul.list, ul { list-style: none; margin: 0; padding: 0; }
        ul.list li, ul li { list-style: none; }
        ul.list li p { margin: 0; padding: 0; }
        ul.list li > div.tile-icon { display: none !important; }
    </style>
</head>
<body>
    <div class="page">
        <div style="height:1px; width:100%;">&nbsp;</div>
        {!! $html !!}
        <div style="position:absolute; top:1050px; left:0; height:1px; width:1px;">&nbsp;</div>
    </div>
</body>
</html>
