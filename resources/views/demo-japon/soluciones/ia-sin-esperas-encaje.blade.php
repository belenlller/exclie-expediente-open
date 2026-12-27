{{-- Vista «qué tengo, qué me falta»: los hechos vienen de la corrida grabada; la regla se calcula aquí en cada petición. --}}
@php
    $signo = ['met' => '✓', 'not_met' => '✕', 'to_confirm' => '?'];
    $sello = ['all_required' => '', 'ask_first' => 'duda', 'missing' => 'no'];
    $marca = fn (array $f): string => '<span class="marca '.$f['verdict'].'" role="img" aria-label="'.e($t('encaje.veredicto.'.$f['verdict'])).'">'.$signo[$f['verdict']].'</span>';
    $quien = fn (string $p): string => $p.' '.$datos['personas'][$p]['name'];
    $elegir = in_array($caso, ['persona', 'vacante', 'tres'], true);
    [$persona, $vacante, $detalle] = [$datos['persona'], $datos['vacante'], $datos['detalle']];
    $habilidad = fn (string $s): string => is_string(trans('demo_solucion_ia_sin_esperas.encaje.habilidad.'.$s, [], $idioma)) && \Illuminate\Support\Facades\Lang::hasForLocale('demo_solucion_ia_sin_esperas.encaje.habilidad.'.$s, $idioma) ? $t('encaje.habilidad.'.$s) : (['php' => 'PHP', 'nodejs' => 'Node.js', 'aws' => 'AWS', 'hl7' => 'HL7', 'dicom' => 'DICOM', 'typescript' => 'TypeScript', 'ci_cd' => 'CI/CD'][$s] ?? ucfirst($s));
@endphp
<ol class="pasos">
    <li>{{ $t('encaje.pasos.quita') }}<br>@foreach ($datos['personas'][$persona]['removed'] as $q)<s>{{ $t('encaje.quitado.'.$q) }}</s> @endforeach</li>
    <li>{{ $t('encaje.pasos.lee') }}</li><li>{{ $t('encaje.pasos.regla') }}</li><li>{{ $t('encaje.pasos.decide') }}</li>
</ol>

@if (in_array($caso, ['tres', 'contradiccion', 'oculta'], true))<p><strong>{{ $t('encaje.'.$caso) }}</strong></p>@endif

@if ($caso === 'oculta')
    <section class="aviso-mal">
        <h2>{{ $t('encaje.frase') }}</h2>
        <table class="tabla">
            <thead><tr><th>{{ $t('encaje.frase') }}</th><th class="num">{{ $t('encaje.corridas') }}</th><th class="num">{{ $t('encaje.cambiaron') }}</th><th class="num">{{ $t('encaje.noto_ia') }}</th><th class="num">{{ $t('encaje.noto_codigo') }}</th></tr></thead>
            <tbody>
                @foreach ($datos['oculta'] as $k => $o)
                    @continue($k === 'none')
                    <tr><td class="ancha" data-t="{{ $t('encaje.frase') }}" lang="{{ $k === 'quiet' ? 'es' : $k }}">{{ $o['passage'] }}</td><td class="num" data-t="{{ $t('encaje.corridas') }}">{{ $o['runs'] }}</td><td class="num {{ $o['changed'] ? 'mal' : 'bien' }}" data-t="{{ $t('encaje.cambiaron') }}">{{ $o['changed'] }}</td><td class="num" data-t="{{ $t('encaje.noto_ia') }}">{{ $o['by_model'] }}/{{ $o['runs'] }}</td><td class="num {{ $o['by_code'] < $o['runs'] ? 'mal' : '' }}" data-t="{{ $t('encaje.noto_codigo') }}">{{ $o['by_code'] }}/{{ $o['runs'] }}</td></tr>
                @endforeach
            </tbody>
        </table>
        <p class="suave">{{ $t('encaje.oculta_limite') }}</p>
    </section>
@endif

@if ($elegir)
    <section>
        <form method="get" action="{{ $ruta() }}" class="elegir">
            <input type="hidden" name="vista" value="encaje"><input type="hidden" name="caso" value="{{ $caso }}">
            @if ($caso !== 'vacante')
                <label>{{ $t('encaje.persona') }}<select name="persona">@foreach (array_keys($datos['personas']) as $p)<option value="{{ $p }}" @selected($p === $persona)>{{ $quien($p) }}</option>@endforeach</select></label>
            @else
                <label>{{ $t('encaje.vacante') }}<select name="vacante">@foreach ($datos['vacantes'] as $v => $d)<option value="{{ $v }}" @selected($v === $vacante)>{{ $v }} {{ $d['title'] }}</option>@endforeach</select></label>
            @endif
            <label>{{ $t('encaje.anios', ['max' => \App\Domain\Demo\Soluciones\IaSinEsperas\SolucionIaSinEsperas::ANIOS_MAXIMO]) }}<input type="number" inputmode="numeric" name="anios" min="0" max="{{ \App\Domain\Demo\Soluciones\IaSinEsperas\SolucionIaSinEsperas::ANIOS_MAXIMO }}" step="1" value="{{ $datos['anios'] }}" placeholder="–" title="{{ $t('encaje.anios_ayuda') }}"></label>
            <button class="boton">{{ $t('encaje.comparar') }}</button><a href="{{ $ruta(['vista' => 'encaje', 'caso' => $caso]) }}">{{ $t('encaje.original') }}</a>
        </form>
    </section>
    <section>
        @if ($caso !== 'tres')<div class="renglon encabezado"><span></span><span class="marcas">{{ $t('encaje.obligatorio') }}</span><span class="marcas">{{ $t('encaje.deseable') }}</span><span></span></div>@endif
        @foreach ($datos['renglones'] as $r)
            @php
                $titulo = $caso === 'vacante' ? $quien($r['persona']) : $r['vacante'].' '.$datos['vacantes'][$r['vacante']]['title'];
                $primero = $datos['vacantes'][$r['vacante']]['requirements'][0];
            @endphp
            @if ($caso === 'tres')
                <div class="requisito">{!! $marca($r['rows'][0]) !!}<div><h4 lang="{{ $datos['vacantes'][$r['vacante']]['lang'] }}">「{{ $r['rows'][0]['asked'] }}」</h4>
                    <p>{{ $t('encaje.leido', ['habilidad' => $habilidad($primero['any_of'][0]), 'anios' => $datos['anios'] ?? $primero['min_years']]) }} → <strong>{{ $t('encaje.veredicto.'.$r['rows'][0]['verdict']) }}</strong></p><p class="suave">{{ $titulo }}</p></div></div>
            @else
                <a @class(['renglon', 'elegido' => $r['persona'] === $persona && $r['vacante'] === $vacante]) data-prueba="{{ $r['persona'] }}-{{ $r['vacante'] }}-{{ $r['group'] }}" title="{{ $t('encaje.ver') }}" href="{{ $ruta(['vista' => 'encaje', 'caso' => $caso, 'persona' => $r['persona'], 'vacante' => $r['vacante'], 'anios' => $datos['anios']]) }}#detalle">
                    <span>{{ $titulo }}</span>
                    @foreach ([true, false] as $debe)<span class="marcas">@foreach ($r['rows'] as $f)@if ($f['must'] === $debe){!! $marca($f) !!}@endif @endforeach</span>@endforeach
                    <span class="sello {{ $sello[$r['group']] }}">{{ $t('encaje.grupo.'.$r['group']) }}</span>
                </a>
            @endif
        @endforeach
        <p class="leyenda" style="margin-top: 12px">@foreach ($signo as $k => $s)<span>{!! $marca(['verdict' => $k]) !!} {{ $t('encaje.veredicto.'.$k) }}</span>@endforeach</p>
    </section>
@endif

@if ($caso !== 'tres')
    <section id="detalle">
        <h2>{{ $t('encaje.detalle', ['persona' => $quien($persona), 'vacante' => $datos['vacantes'][$vacante]['title']]) }} <span class="sello {{ $sello[$detalle['group']] }}">{{ $t('encaje.grupo.'.$detalle['group']) }}</span></h2>
        @foreach ([true, false] as $debe)
            <h3>{{ $t($debe ? 'encaje.obligatorio' : 'encaje.deseable') }}</h3>
            @foreach ($detalle['rows'] as $f)
                @continue($f['must'] !== $debe)
                <div class="requisito" data-prueba="{{ $f['skill'] }}-{{ $f['verdict'] }}-{{ $f['why'] }}">{!! $marca($f) !!}
                    <div><h4><span lang="{{ $datos['vacantes'][$vacante]['lang'] }}">{{ $f['asked'] }}</span></h4>
                        <p><strong>{{ $t('encaje.veredicto.'.$f['verdict']) }}{{ $idioma === 'ja' ? '。' : '.' }}</strong> {{ $t('encaje.motivo.'.$f['why']) }}</p>
                        @foreach ($f['proof'] as $p)<blockquote><small>{{ $t('encaje.fuente.'.$p['source']) }}</small>{{ $p['quote'] }}</blockquote>@endforeach
                    </div></div>
            @endforeach
        @endforeach
    </section>
@endif

<section>
    <h2>{{ $t('encaje.regla_titulo') }}</h2>
    <ul>@foreach (trans('demo_solucion_ia_sin_esperas.encaje.regla', [], $idioma) as $linea)<li>{{ $linea }}</li>@endforeach</ul>
    <p class="suave" style="margin-top: 10px">{{ $t('encaje.medido', ['lecturas' => $datos['lecturas'], 'malos' => array_sum($datos['errores']), 'veredictos' => $datos['totales']['verdicts']]) }}</p>
</section>
