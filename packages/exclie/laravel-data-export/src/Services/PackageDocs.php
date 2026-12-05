<?php

declare(strict_types=1);

namespace Exclie\DataExport\Services;

use Exclie\DataExport\Models\DataExport;

/**
 * Emite los tres documentos que convierten una carpeta con archivos en un respaldo:
 * MANIFIESTO.json (verificable), LEEME.html (custodia y cómo abrirlo) e indice.html
 * (visor local mínimo: navegable sin conexión, sin un solo recurso externo).
 */
class PackageDocs
{
    /** @param array<int, array{key:string,count:int,sha256:string,bytes:int}> $sections */
    public function manifest(DataExport $export, string $ownerLabel, array $sections, int $filesCount): string
    {
        return json_encode([
            'formato' => 'exclie-data-export',
            'format_version' => (string) config('data-export.format_version'),
            'generado' => now()->toIso8601String(),
            'titular' => $ownerLabel,
            'exportacion_uuid' => $export->uuid,
            'perfil' => $export->label,
            'secciones' => array_map(fn ($s) => [
                'archivo' => "datos/{$s['key']}.jsonl",
                'registros' => $s['count'],
                'sha256' => $s['sha256'],
                'bytes' => $s['bytes'],
            ], $sections),
            'archivos_adjuntos' => $filesCount,
            'verificacion' => 'sha256 por sección; en Windows: certutil -hashfile datos\\<seccion>.jsonl SHA256 · en macOS: shasum -a 256 datos/<seccion>.jsonl',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @param array<int, array{key:string,count:int,sha256:string,bytes:int}> $sections */
    public function leeme(DataExport $export, string $ownerLabel, array $sections, int $filesCount): string
    {
        $fecha = now()->locale('es')->isoFormat('D [de] MMMM [de] YYYY, HH:mm');
        $rows = '';
        foreach ($sections as $s) {
            $rows .= '<tr><td>'.e($s['key']).'</td><td style="text-align:right">'.number_format($s['count']).'</td></tr>';
        }

        return <<<HTML
<!DOCTYPE html>
<html lang="es"><head><meta charset="utf-8"><title>LÉEME — Respaldo de expediente</title>
<style>body{font-family:system-ui,sans-serif;max-width:720px;margin:2rem auto;padding:0 1rem;line-height:1.5;color:#1a1a1a}
.alerta{background:#fff3cd;border:1px solid #ffc107;border-radius:8px;padding:1rem;margin:1rem 0}
table{border-collapse:collapse;width:100%}td,th{border:1px solid #ddd;padding:.4rem .6rem}
code{background:#f4f4f4;padding:.1rem .3rem;border-radius:3px}</style></head><body>
<h1>Respaldo del expediente clínico</h1>
<div class="alerta"><strong>Este archivo contiene expedientes clínicos completos.</strong><br>
Desde su descarga, la custodia de esta información es responsabilidad de su titular
({$ownerLabel}). Guárdelo en un equipo con disco cifrado — BitLocker en Windows o FileVault
en Mac, ambos ya incluidos en su sistema — y no lo comparta por correo ni mensajería.</div>
<p><strong>Generado:</strong> {$fecha} · <strong>Titular:</strong> {$ownerLabel}</p>
<h2>Qué contiene</h2>
<table><tr><th>Sección</th><th>Registros</th></tr>{$rows}
<tr><td>archivos adjuntos</td><td style="text-align:right">{$filesCount}</td></tr></table>
<h2>Cómo usarlo</h2>
<ul>
<li><strong>indice.html</strong> — ábralo con doble clic: es el visor. Funciona sin internet.</li>
<li><strong>datos/</strong> — sus datos en formato abierto (JSON Lines, un registro por
renglón). Legibles con cualquier editor de texto, hoy y en veinte años.</li>
<li><strong>archivos/</strong> — imágenes y documentos adjuntos, tal cual se subieron.</li>
<li><strong>MANIFIESTO.json</strong> — conteos y huellas sha256 para comprobar que el
respaldo está completo e íntegro.</li>
</ul>
<h2>Sus datos son suyos</h2>
<p>Puede usar este respaldo a su discreción: conservarlo, migrarlo a otro sistema o
compartirlo con otro médico tratante. No tiene candados ni formato propietario.</p>
</body></html>
HTML;
    }

    /**
     * Visor local mínimo. Restricción dura: abierto con file:// el navegador NO puede leer
     * otros archivos del disco por su cuenta — por eso el visor pide el .jsonl con un
     * <input type="file"> (eso sí está permitido) y lo renderiza como tabla filtrable.
     * Cero recursos externos: la CSP de file:// los bloquearía de todos modos.
     */
    public function indice(): string
    {
        return <<<'HTML'
<!DOCTYPE html>
<html lang="es"><head><meta charset="utf-8"><title>Visor del respaldo</title>
<style>body{font-family:system-ui,sans-serif;max-width:1100px;margin:1.5rem auto;padding:0 1rem;color:#1a1a1a}
input[type=search]{width:100%;padding:.5rem;margin:.5rem 0;font-size:1rem}
table{border-collapse:collapse;width:100%;font-size:.85rem}td,th{border:1px solid #ddd;padding:.3rem .5rem;text-align:left;vertical-align:top}
th{background:#f4f4f4;position:sticky;top:0}#drop{border:2px dashed #999;border-radius:8px;padding:2rem;text-align:center;margin:1rem 0}
.muted{color:#666;font-size:.9rem}</style></head><body>
<h1>Visor del respaldo</h1>
<p class="muted">Funciona sin internet. Nada sale de esta computadora.</p>
<div id="drop">
  <p><strong>Abra una sección:</strong> seleccione un archivo <code>.jsonl</code> de la carpeta <code>datos/</code></p>
  <input type="file" id="file" accept=".jsonl,.json">
</div>
<input type="search" id="q" placeholder="Buscar en los registros cargados…" hidden>
<div id="meta" class="muted"></div>
<div id="out"></div>
<script>
"use strict";
var ROWS=[], COLS=[];
document.getElementById('file').addEventListener('change', function(ev){
  var f=ev.target.files[0]; if(!f) return;
  var reader=new FileReader();
  reader.onload=function(){ parse(reader.result, f.name); };
  reader.readAsText(f);
});
function parse(text, name){
  ROWS=[]; var cols={};
  var lines=text.split('\n');
  for(var i=0;i<lines.length;i++){
    var l=lines[i].trim(); if(!l) continue;
    try{ var o=JSON.parse(l); ROWS.push(o); for(var k in o){ cols[k]=1; } }catch(e){}
  }
  COLS=Object.keys(cols);
  document.getElementById('meta').textContent=name+' — '+ROWS.length+' registros';
  document.getElementById('q').hidden=false;
  render(ROWS.slice(0,500));
}
document.getElementById('q').addEventListener('input', function(ev){
  var q=ev.target.value.toLowerCase();
  if(!q){ render(ROWS.slice(0,500)); return; }
  var hits=[];
  for(var i=0;i<ROWS.length && hits.length<500;i++){
    if(JSON.stringify(ROWS[i]).toLowerCase().indexOf(q)!==-1) hits.push(ROWS[i]);
  }
  render(hits);
});
function render(rows){
  var h='<table><tr>';
  for(var c=0;c<COLS.length;c++) h+='<th>'+esc(COLS[c])+'</th>';
  h+='</tr>';
  for(var r=0;r<rows.length;r++){
    h+='<tr>';
    for(var c=0;c<COLS.length;c++){
      var v=rows[r][COLS[c]];
      if(v===null||v===undefined) v='';
      if(typeof v==='object') v=JSON.stringify(v);
      h+='<td>'+esc(String(v).slice(0,300))+'</td>';
    }
    h+='</tr>';
  }
  h+='</table>';
  document.getElementById('out').innerHTML=h;
}
function esc(s){ return s.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }
</script></body></html>
HTML;
    }
}
